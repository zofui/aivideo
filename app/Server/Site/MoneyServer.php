<?php
declare(strict_types = 1);

namespace App\Server\Site;

use Hyperf\Di\Annotation\Inject;
use App\Annotation\Avalidate;
use Hyperf\Cache\Annotation\Cacheable;
use Hyperf\Cache\Annotation\CacheEvict;

use App\Server\Settings\SettingServer;
use App\Server\Site\AppsServer;
use App\Server\Order\PayServer;
use App\Server\Com\WsServer;
use App\Server\Site\JifenServer;

use Psr\Container\ContainerInterface;
use App\Model\Site\MoneyLog;
use App\Model\Site\JifenLog;
use App\Model\Site\App;
use Hyperf\DbConnection\Db;

use App\Common\StatusCode;
use App\Common\Util;

class MoneyServer {


    #[Inject()]
    protected Util $util;

    #[Inject()]
    protected JifenServer $jifenServer;

    #[Inject()]
    protected SettingServer $settingServer;

    #[Inject()]
    protected AppsServer $appsServer;

    #[Inject()]
    protected WsServer $wsServer;

    #[Inject]
    protected ContainerInterface $container;

    public function getPayServer(){
        return $this->container->get(PayServer::class);
    }

    
    /**
     * 余额记录
     */
    public function getLog(int|string $uniacid,array $data) : array
    {
        $query = MoneyLog::where('uniacid',$uniacid)->orderBy('id','desc');
        if(!empty($data['orderid'])){
            $query->where('orderid', $data['orderid']);
        }
        if(!empty($data['type'])){
            $query->where('type', $data['type']);
        }

        $pagenum = isset($data['pagenum']) ? intval($data['pagenum']) : 1;
        $pagesize = isset($data['pagesize']) ? intval($data['pagesize']) : 10;

        $rs = $query->paginate($pagesize,['*'],'page',$pagenum)->toArray();
        $list = [];
        if(!empty($rs['data'])){
            foreach ($rs['data'] as $v) {

                $type = $this->moneyType($v['type']);
                $appname = '';
                $appinfo = $this->appsServer->get($v['uniacid']);
                if(!empty($appinfo)){
                    $appname = $appinfo['name'].'('.$v['uniacid'].')';
                }

                $list[] = [
                    'id' => $v['id'],
                    'fee' => $v['fee']*100/100,
                    'type' => $v['type'],
                    'mark' => $v['mark'],
                    'name' => $appname,
                    'lastfee' => $v['lastfee'],
                    'typestr' => $type['value']['name'],
                    'showtime' => $v['created_at'],
                ];
            }
        }
        
        return [
            'list' => $list,
            'total' => $rs['total'],
        ];
    }

    /**
     * 用户余额
     */
    public function getMoney(string|int $uniacid): float
    {
        $appinfo = $this->appsServer->get($uniacid);
        if(empty($appinfo)){
            return 0;
        }else{
            return floatval($appinfo['money']);
        }
    }


    
    /**
     * 增减余额
     */
    public function addMoney(string|int $uniacid,array $data)
    {
        if(empty($data['type'])){
            StatusCode::ERR('类型不正确');
        }
        if(empty($data['fee'])){
            StatusCode::ERR('金额不正确');
        }
        $type = $data['type'];
        $fee = $data['fee'];

        $appinfo = $this->appsServer->get($uniacid);
        if(empty($appinfo)){
            StatusCode::ERR('应用不存在');
        }
        $fee = floatval($fee);
        if(empty($fee) || $fee == 0 || !$this->is_number($fee)){
            StatusCode::ERR('金额不正确');
        }
        try{
            Db::transaction(function() use ($uniacid,$type,$fee,$data) {
                $now = App::where('id',$uniacid)->lockForUpdate()->first();
                if($now['money'] + $fee >= 99999999 || $now['money'] + $fee <= -99999999){
                    StatusCode::ERR('金额超出范围');
                }
                if($fee < 0){
                    App::where('id',$uniacid)->decrement('money', abs($fee));
                }else{
                    App::where('id',$uniacid)->increment('money', $fee);
                }

                $login = [
                    'uniacid' => $uniacid,
                    'fee' => $fee,
                    'type' => $type,
                    'lastfee' => $now['money'] + $fee,
                ];
                if(!empty($data['mark'])){
                    $login['mark'] = $data['mark'];
                }
                if(!empty($data['tarid'])){
                    $login['tarid'] = $data['tarid'];
                }
                if(!empty($data['orderid'])){
                    $login['orderid'] = $data['orderid'];
                }
                $this->addMoneyLog($uniacid,$login);

                $this->appsServer->deleteCache($uniacid);

            });
            return ['status'=>true,'res'=>''];

        }catch(\Exception $e){
            StatusCode::ERR($e->getMessage());
        }
    }


    /**
     * AI 消费扣款：优先扣积分，不足部分扣余额。
     */
    public function deductAiworkCost(
        string|int $uniacid,
        float $fee,
        string $mark,
        string|int $tarid = 0
    ): array {
        $fee = round($fee, 6);
        if (!is_finite($fee) || $fee < 0) {
            StatusCode::ERR('消费金额不正确');
        }
        if ($fee === 0.0) {
            return ['fee'=>0.0,'money'=>0.0,'jifen'=>0.0];
        }

        try {
            $result = Db::transaction(function() use ($uniacid,$fee,$mark,$tarid) {
                $app = App::where('id',$uniacid)->lockForUpdate()->first();
                if(empty($app['id'])){
                    StatusCode::ERR('应用不存在');
                }
                $jifen = min(max((float)$app['jifen'],0),$fee);
                $money = round($fee - $jifen,6);
                $lastMoney = round((float)$app['money'] - $money,6);
                $lastJifen = round((float)$app['jifen'] - $jifen,6);
                if(abs($lastMoney) >= 99999999 || abs($lastJifen) >= 99999999){
                    StatusCode::ERR('金额超出范围');
                }

                App::where('id',$uniacid)->update([
                    'money' => $lastMoney,
                    'jifen' => $lastJifen,
                ]);
                if($jifen > 0){
                    $this->addJifenLog($uniacid,[
                        'fee' => -$jifen,
                        'type' => 2,
                        'mark' => $mark,
                        'lastfee' => $lastJifen,
                        'tarid' => $tarid,
                    ]);
                }
                if($money > 0){
                    $this->addMoneyLog($uniacid,[
                        'fee' => -$money,
                        'type' => 2,
                        'mark' => $mark,
                        'lastfee' => $lastMoney,
                        'tarid' => $tarid,
                    ]);
                }
                return [
                    'fee' => $fee,
                    'money' => $money,
                    'jifen' => $jifen,
                ];
            });
            $this->appsServer->deleteCache($uniacid);
            return $result;
        }catch(\Throwable $e){
            StatusCode::ERR($e->getMessage());
        }
    }


    #[Cacheable(prefix: CACHE_PREFIX_KEY, value: "fundcards:#{uniacid}", ttl: 600)]
    public function getFundCards(string|int $uniacid)
    {
        $money = $this->getMoney($uniacid);
        $jifen = $this->jifenServer->getJifen($uniacid);
        $todayStart = date('Y-m-d 00:00:00');
        $monthStart = date('Y-m-01 00:00:00');

        $todayMoney = abs((float) MoneyLog::where('uniacid', $uniacid)
            ->where('type', 2)
            ->where('fee', '<', 0)
            ->where('created_at', '>=', $todayStart)
            ->sum('fee'));
        $todayJifen = abs((float) JifenLog::where('uniacid', $uniacid)
            ->where('type', 2)
            ->where('fee', '<', 0)
            ->where('created_at', '>=', $todayStart)
            ->sum('fee'));
        $monthRecharge = (float) MoneyLog::where('uniacid', $uniacid)
            ->where('type', 1)
            ->where('fee', '>', 0)
            ->where('created_at', '>=', $monthStart)
            ->sum('fee');
        $monthExpense = abs((float) MoneyLog::where('uniacid', $uniacid)
            ->where('type', 2)
            ->where('fee', '<', 0)
            ->where('created_at', '>=', $monthStart)
            ->sum('fee'));
        $monthExpenseCount = MoneyLog::where('uniacid', $uniacid)
            ->where('type', 2)
            ->where('fee', '<', 0)
            ->where('created_at', '>=', $monthStart)
            ->count();
        $cacheText = '10分钟缓存';

        $data = [
            [
                'label' => '余额',
                'icon' => 'ep:wallet',
                'iconTone' => 'primary',
                'value' => '¥ ' .$money,
                'desc' => '总计余额',
                'footer' => [
                    'text' => '可用积分：'.$jifen,
                    'extra' => '可用于抵扣',
                    'icon' => 'ep:lock',
                    'tone' => 'muted',
                ],
            ],
            [
                'label' => '今日消费',
                'icon' => 'ep:lightning',
                'iconTone' => 'secondary',
                'value' => '¥ ' . number_format($todayMoney, 2, '.', ','),
                'desc' => $cacheText,
                'footer' => [
                    'text' => '消费积分：' . number_format($todayJifen, 2, '.', ','),
                    'extra' => '今日任务扣减',
                    'tone' => 'outline',
                ],
            ],
            [
                'label' => '本月累计充值',
                'icon' => 'ep:money',
                'iconTone' => 'tertiary',
                'value' => '¥ ' . number_format($monthRecharge, 2, '.', ','),
                'desc' => $cacheText,
            ],
            [
                'label' => '本月累计支出',
                'icon' => 'ep:data-analysis',
                'iconTone' => 'outline',
                'value' => '¥ ' . number_format($monthExpense, 2, '.', ','),
                'desc' => $cacheText,
                'footer' => [
                    'text' => '本月共 ' . $monthExpenseCount . ' 笔扣款',
                    'extra' => '余额任务消费',
                    'tone' => 'muted',
                ],
            ],
        ];
        return $data;
    }


    public function getAddTiers()
    {
        $data = [
            [
                'fee'=>500,
                'desc'=>'',
                'bonus' => '标准小额充值',
                'channel'=>'个人用户',
                'channelTone'=>'primary'
            ],
            [
                'fee'=>2000,
                'bonus'=>'团队进阶创作者',
                'channel'=>'团队用户',
                'channelTone'=>'primary',
                'recommended' => 1,
            ],
            [
                'fee'=>5000,
                'bonus'=>'高通量生产级包',
                'channel'=>'企业用户',
                'channelTone'=>'primary'
            ],
            [
                'fee'=>10000,
                'bonus'=>'机构级大额直充',
                'channel'=>'机构用户',
                'channelTone'=>'primary'
            ],
        ];
        return $data;
    }


    /**
     * 充值余额
     */
    public function getaddUmrequest(string|int $uniacid, float $fee, string $paytype)
    {
        $siteset = $this->settingServer->getSettings(0,'siteset');
        if($siteset['paystatus'] == 1){
            StatusCode::ERR('充值功能暂时关闭中');
        }
        $fee = round($fee,2);
        
        if($fee > 1000000){
            StatusCode::ERR('最多充值1000000');
        }
        if($fee <= 0){
            StatusCode::ERR('金额不正确');
        }
        if(!empty($siteset['ummin']) && $siteset['ummin'] > 0 && $fee < $siteset['ummin']){
            StatusCode::ERR('最低充值'.$siteset['ummin']);
        }
        
        $appinfo = $this->appsServer->get($uniacid);
        if(empty($appinfo)){
            StatusCode::ERR('用户不存在');
        }
        $addjifen = 0;
        if(!empty($siteset['umfee'])){
            foreach($siteset['umfee'] as $v){
                if($v['fee'] == $fee){
                    $addjifen = $v['add'] > 0 ? $v['add'] : 0;
                }
            }
        }

        $orderparams = [
            'fee' => $fee,
            'addjifen' => $addjifen,
        ];

        $data = [
            'fee' => $fee,
            'title' => '充值余额',
            'ordertype' => 1,
            'paytype' => $paytype,
            'platform' => 'pc',
            //'redirect_url' => $this->util->appH5Url($uniacid,'/pages/user/umadd'),
            'orderparams' => $orderparams,
        ];
        
        $rs = $this->getPayServer()->getPayrequest($uniacid,$data);
        $rs['message'] = '充值成功';
        return $rs;
    }

    
    public function addMoneyLog(string|int $uniacid,array $data)
    {
        $indata = [
            'uniacid' => $uniacid,
            'fee' => $data['fee'],
            'type' => $data['type'],
            'mark' => $data['mark'] ?? '',
            'lastfee' => $data['lastfee'] ?? 0
        ];
        if(!empty($data['orderid'])){
            $indata['orderid'] = $data['orderid'];
        }
        if(!empty($data['tarid'])){
            $indata['tarid'] = $data['tarid'];
        }

        MoneyLog::insert($indata);
    }


    /**
     * 余额类型
     */
    public function moneyType($type=0)
    {
        $list = [
            ['id'=>1,'name'=>'充值收入','isfil'=>1],
            ['id'=>2,'name'=>'任务消费扣除','isfil'=>1],
            ['id'=>3,'name'=>'管理员处理','isfil'=>1],
            ['id'=>4,'name'=>'任务失败退款','isfil'=>1],
        ];

        $value = ['id'=>'','name'=>'无'];
        if($type > 0){
            foreach ($list as $v) {
                if($v['id'] == $type){
                    $value = $v;
                    break;
                }
            }
        }
        return [
            'list' => $list,
            'value' => $value,
        ];
    }

    public function getFilType(){
        $rs = $this->moneyType();
        $list = [];
        foreach($rs['list'] as $v){
            if($v['isfil'] != 1){
                continue;
            }
            $list[] = $v;
        }
        return $list;
    }


    /**
     * 删除记录
     */
    function deleteLog(string|int $uniacid,string $list)
    {
        $datalist = explode(',',$list);
        if(empty($datalist) || !is_array($datalist)){
            StatusCode::ERR('无数据处理');
        }
        MoneyLog::where('uniacid',$uniacid)->whereIn('id',$datalist)->delete();
    }



    function is_number(mixed $value): bool
    {
        return is_int($value) || is_float($value);
    }

}
