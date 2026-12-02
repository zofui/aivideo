<?php

declare(strict_types = 1);

namespace App\Server\Site;

use Hyperf\Di\Annotation\Inject;

use App\Server\Site\AdminServer;
use App\Common\StatusCode;

use App\Annotation\Avalidate;
use App\Model\Site\Runlog;

use Hyperf\Redis\Redis;
use Hyperf\Crontab\CrontabManager;
use Hyperf\Crontab\Strategy\Executor;

class RunlogServer
{

    #[Inject]
    protected AdminServer $adminServer;

    #[Inject]
    protected Redis $redis;

    #[Inject]
    protected CrontabManager $crontabManager;

    #[Inject]
    protected Executor $executor;
    
    /**
     * 列表
     * @param $data[pagenum,pagesize,name]
     */
    public function list(array $data) : array
    {
        $query = Runlog::select();
        if(empty($data['ordby'])){
            $query->orderBy('id', 'desc');
        }

        if(!empty($data['type'])){
            $query->where('type', $data['type']);
        }
        if(!empty($data['id'])){
            $query->where('id', $data['id']);
        }
        if(!empty($data['status'])){
            if($data['status'] == 1){
                $query->where('status', 0);
            }
            if($data['status'] == 2){
                $query->where('status', 1);
            }
        }
        if (!empty($data['name'])){
            $query->where('name','like', '%'.$data['name'].'%');
        }
        $pagenum = isset($data['pagenum']) ? intval($data['pagenum']) : 1;
        $pagesize = isset($data['pagesize']) ? intval($data['pagesize']) : 10;
        $rs = $query->paginate($pagesize,['*'],'page',$pagenum)->toArray();
        
        $list = [];
        if(!empty($rs['data'])){
            foreach ($rs['data'] as $v) {

                $tyestr = $this->gettype($v['type']);

                $list[] = [
                    'id' => $v['id'],
                    'name' => $v['name'],
                    'msg' => $v['msg'],
                    'content' => $v['content'],
                    'created_at' => $v['created_at'],
                    'typestr' => $tyestr,
                ];
            }
        }
        return [
            'list' => $list,
            'total' => $rs['total'],
        ];
    }

    public function gettype($type)
    {
        $typestr = '';
        if($type == 1){
            $typestr = '异步日志';
        }elseif($type == 2){
            $typestr = '任务日志';
        }elseif($type == 3){
            $typestr = '支付日志';
        }elseif($type == 4){
            $typestr = '小程序自动使用模板';
        }elseif($type == 5){
            $typestr = '小程序自动提交审核';
        }elseif($type == 6){
            $typestr = '异步任务日志';
        }
        return $typestr;
    }

    /**
     * 增加日志
     */
    public function addLog($type,$data)
    {
        if(empty($data)){
            return false;
        }
        if(!empty($data['content'])){
            $content = is_array($data['content']) ? json_encode($data['content'],JSON_UNESCAPED_UNICODE) : $data['content'];
        }else{
            $content = '';
        }
        $appid = !empty($data['appid']) ? substr($data['appid'],0,64) : '';
        $name = !empty($data['name']) ? substr($data['name'],0,32) : '';
        $msg = !empty($data['msg']) ? substr($data['msg'],0,240) : '';
        
        $indata = [
            'uniacid' => $data['uniacid'] ?? 0,
            'appid' => $appid,
            'name' => $name,
            'msg' => $msg,
            'content' => $content,
            'type' => $type ?? 0,
        ];
        Runlog::insert($indata);
    }

    /**
     * 清零所有日志
     */
    public function clear() : int
    {
        return Runlog::query()->delete();
    }

    /**
     * 批量处理
     * @param $type 类型
     * @param $data 数据
     */
    #[Avalidate(rules:[
        ['name'=>'type','key' =>1,'rule'=>'in:delete,down,up,reset','message'=>'处理类型不正确'],
    ])]
    public function deal($adminid,$type,$data)
    {
        $data = json_decode($data,true);
        if(empty($data) || !is_array($data)){
            statusCode::ERR('无数据处理');
        }
        $list = Runlog::whereIn('id',$data)->get();
        $list = $list->toArray();
        if(empty($list)){
            statusCode::ERR('无数据处理');
        }

        if($type == 'delete'){
            Runlog::whereIn('id',$data)->delete();
        }
        return [
            'message' => '已处理',
            'data' => [],
        ];
    }


    /**
     * 批量处理
     * @param $type 类型
     * @param $data 数据
     */
    #[Avalidate(rules:[
        ['name'=>'type','key' =>0,'rule'=>'in:run','message'=>'处理类型不正确'],
    ])]
    public function dealCranbtab($type,$data)
    {
        $data = json_decode($data,true);
        if(empty($data) || !is_array($data)){
            statusCode::ERR('无数据处理');
        }

        if($type == 'run'){

            $arr = $this->crontabManager->getCrontabs();
            
            foreach($data as $v){
                if(empty($v)){
                    continue;
                }
                if(!empty($arr)){
                    foreach($arr as $vv){
                        if($vv->getName() == $v){
                            $this->executor->execute($vv);
                            break;
                        }
                    }
                }
            }
        }
        return [
            'message' => '已处理',
            'data' => [],
        ];
    }
    


    /**
     * 标记定时任务执行状态
     */
    public function setCranbtabLog($key)
    {
        if(empty($key)){
            StatusCode::ERR('任务名称不能为空');
        }
        $data = [
            'key' => $key,
            'time' => date('Y-m-d H:i:s'),
        ];
        $this->redis->set('crontab_log_'.$key,json_encode($data));
    }


    public function getCranbtabLog()
    {

        $list = [];
        $arr = $this->crontabManager->getCrontabs();
        if(!empty($arr)){
            foreach($arr as $v){
                $item = [
                    'id' => $v->getName(),
                    'rule' => $v->getRule(),
                    'type' => $v->getType(),
                    'name' => $v->getMemo(),
                ];

                $lasttime = $this->redis->get('crontab_log_'.$item['id']);
                if(!empty($lasttime)){
                    $data = json_decode($lasttime,true);
                    $item['lasttime'] = $data['time'] ?? '';
                }else{
                    $item['lasttime'] = '';
                }

                $list[] = $item;
            }
        }
        return $list;
    }

}
