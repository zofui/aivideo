<?php

declare(strict_types = 1);

namespace App\Server\Data;

use Hyperf\Di\Annotation\Inject;
use Hyperf\Cache\Annotation\Cacheable;
use Hyperf\Cache\Annotation\CacheEvict;
use App\Annotation\Avalidate;

use App\Server\Settings\SettingServer;
use App\Server\Site\VersionServer;
use App\Server\Data\NoticeServer;
use App\Server\Data\MsgAdminServer;
use App\Server\Com\StorageUsageServer;
use App\Server\Mpapp\WxappServer;
use App\Server\Site\AppsServer;
use App\Server\Site\MoneyServer;
use App\Server\Aivideo\ModalServer;
use App\Server\Order\OrderParamsServer;

use App\Common\StatusCode;
use App\Common\Util;
use App\Model\Aivideo\AiworkProjectAgentLog;
use App\Model\Aivideo\AiworkTask;
use App\Model\App\Dev;
use App\Model\Site\App;
use App\Model\Site\MoneyLog;
use App\Model\Site\Runlog;
use App\Model\Order\Order;

use Psr\Container\ContainerInterface;

class PanelServer
{

    #[Inject()]
    protected Util $util;

    #[Inject()]
    protected SettingServer $settingServer;
    
    #[Inject]
    protected ContainerInterface $container;

    //#[Inject()]
    //protected UserServer $userServer;

    //#[Inject()]
    //protected JifenServer $jifenServer;

    #[Inject()]
    protected VersionServer $versionServer;

    #[Inject()]
    protected NoticeServer $noticeServer;

    #[Inject()]
    protected MsgAdminServer $msgAdminServer;

    #[Inject()]
    protected StorageUsageServer $storageUsageServer;

    #[Inject()]
    protected WxappServer $wxappServer;

    #[Inject()]
    protected AppsServer $appsServer;

    #[Inject()]
    protected MoneyServer $moneyServer;

    #[Inject()]
    protected ModalServer $modalServer;

    #[Inject()]
    protected OrderParamsServer $orderParamsServer;


    public $siteOrderlist = [5,6,7];


    /**
     * 运营首页：余额、任务、消费、存储和产品分布。
     */
    #[Cacheable(prefix: CACHE_PREFIX_KEY,value: "#{uniacid}:adminpanel:#{range}",ttl:300)]
    public function dashboardData(int|string $uniacid,string $range='7d'): array
    {
        $uniacid = intval($uniacid);
        $range = $this->normalizeDashboardRange($range);
        $rangeData = $this->dashboardRange($range);
        $start = $rangeData['start'];
        $end = $rangeData['end'];

        $app = $uniacid > 0 ? App::find($uniacid) : null;
        $balance = round((float)($app['money'] ?? 0), 2);
        $points = round((float)($app['jifen'] ?? 0), 2);

        $taskStatusRows = AiworkTask::where('uniacid',$uniacid)
            ->where('unset',0)
            ->selectRaw('status, COUNT(*) AS aggregate')
            ->groupBy('status')
            ->get()
            ->toArray();
        $taskStatus = [
            'total' => 0,
            'queued' => 0,
            'running' => 0,
            'done' => 0,
            'failed' => 0,
        ];
        foreach($taskStatusRows as $row){
            $status = (string)($row['status'] ?? '');
            $count = intval($row['aggregate'] ?? 0);
            if(array_key_exists($status,$taskStatus)){
                $taskStatus[$status] = $count;
            }
            $taskStatus['total'] += $count;
        }

        $totalCost = abs((float)MoneyLog::where('uniacid',$uniacid)
            ->where('type',2)
            ->sum('fee'));
        $rangeCost = abs((float)MoneyLog::where('uniacid',$uniacid)
            ->where('type',2)
            ->whereBetween('created_at',[$start,$end])
            ->sum('fee'));

        $storageUsage = $this->storageUsageServer->usage($uniacid);
        $usesPlatformStorage = $this->storageUsageServer->usesPlatformStorage($uniacid);
        $storageUsed = intval(
            $usesPlatformStorage
                ? ($storageUsage['platform_used_bytes'] ?? 0)
                : ($storageUsage['own_used_bytes'] ?? 0)
        );
        $storageLimit = $usesPlatformStorage
            ? intval($storageUsage['storage_limit_bytes'] ?? 0)
            : 0;
        $storagePercent = $storageLimit > 0
            ? round(min(100,$storageUsed / $storageLimit * 100),2)
            : 0;

        $balanceLogs = MoneyLog::where('uniacid',$uniacid)
            ->orderBy('id','desc')
            ->limit(6)
            ->get()
            ->toArray();
        $balanceLogs = array_map(function(array $row): array {
            $fee = round((float)($row['fee'] ?? 0),6);
            return [
                'id' => intval($row['id'] ?? 0),
                'type' => intval($row['type'] ?? 0),
                'title' => $this->moneyLogTitle(intval($row['type'] ?? 0)),
                'mark' => (string)($row['mark'] ?? ''),
                'fee' => $fee,
                'lastfee' => round((float)($row['lastfee'] ?? 0),2),
                'showtime' => (string)($row['created_at'] ?? ''),
            ];
        },$balanceLogs);

        return [
            'range' => [
                'key' => $range,
                'label' => $rangeData['label'],
                'start' => $start,
                'end' => $end,
                'granularity' => $rangeData['hourly'] ? 'hour' : 'day',
            ],
            'summary' => [
                'balance' => [
                    'value' => $balance,
                    'points' => $points,
                ],
                'tasks' => $taskStatus,
                'cost' => [
                    'total' => round($totalCost,2),
                    'range' => round($rangeCost,2),
                ],
                'storage' => [
                    'used_bytes' => $storageUsed,
                    'limit_bytes' => $storageLimit,
                    'percent' => $storagePercent,
                    'uses_platform_storage' => $usesPlatformStorage,
                ],
            ],
            'trend' => $this->dashboardTrend($uniacid,$rangeData),
            'product_tasks' => $this->dashboardProductTasks($uniacid,$start,$end),
            'product_costs' => $this->dashboardProductCosts($uniacid,$start,$end),
            'balance_logs' => $balanceLogs,
            'timestamp' => time(),
        ];
    }


    private function normalizeDashboardRange(string $range): string
    {
        return in_array($range,['today','yesterday','7d','30d'],true) ? $range : '7d';
    }

    /**
     * @return array{start:string,end:string,label:string,hourly:bool,keys:string[],labels:string[]}
     */
    private function dashboardRange(string $range): array
    {
        $today = strtotime(date('Y-m-d 00:00:00'));
        if($range === 'today' || $range === 'yesterday'){
            $hourly = true;
            $base = $range === 'today' ? $today : strtotime('-1 day',$today);
            $keys = [];
            $labels = [];
            for($i = 0; $i < 24; $i++){
                $timestamp = $base + $i * 3600;
                $keys[] = date('Y-m-d H:00:00',$timestamp);
                $labels[] = date('H:00',$timestamp);
            }
            return [
                'start' => $keys[0],
                'end' => date('Y-m-d 23:59:59',$base),
                'label' => $range === 'today' ? '今日' : '昨日',
                'hourly' => $hourly,
                'keys' => $keys,
                'labels' => $labels,
            ];
        }

        $days = $range === '30d' ? 30 : 7;
        $startTimestamp = strtotime('-'.($days - 1).' days',$today);
        $keys = [];
        $labels = [];
        for($i = 0; $i < $days; $i++){
            $timestamp = strtotime('+'.$i.' days',$startTimestamp);
            $keys[] = date('Y-m-d',$timestamp);
            $labels[] = date('m-d',$timestamp);
        }
        return [
            'start' => $keys[0].' 00:00:00',
            'end' => date('Y-m-d 23:59:59',$today),
            'label' => $range === '30d' ? '近30天' : '近7天',
            'hourly' => false,
            'keys' => $keys,
            'labels' => $labels,
        ];
    }

    /**
     * @param array{start:string,end:string,hourly:bool,keys:string[],labels:string[]} $rangeData
     */
    private function dashboardTrend(int $uniacid,array $rangeData): array
    {
        $start = $rangeData['start'];
        $end = $rangeData['end'];
        $keys = $rangeData['keys'];
        $keyIndex = array_flip($keys);
        $tokenValues = array_fill(0,count($keys),0);
        $costValues = array_fill(0,count($keys),0);
        $bucketExpr = $rangeData['hourly']
            ? "DATE_FORMAT(created_at, '%Y-%m-%d %H:00:00')"
            : "DATE_FORMAT(created_at, '%Y-%m-%d')";

        $taskRows = AiworkTask::where('uniacid',$uniacid)
            ->whereBetween('created_at',[$start,$end])
            ->selectRaw(
                $bucketExpr.' AS bucket, '
                .'COALESCE(SUM(COALESCE(token_in,0) + COALESCE(token_out,0)),0) AS token_total'
            )
            ->groupBy('bucket')
            ->get()
            ->toArray();
        foreach($taskRows as $row){
            $bucket = (string)($row['bucket'] ?? '');
            if(isset($keyIndex[$bucket])){
                $tokenValues[$keyIndex[$bucket]] += intval($row['token_total'] ?? 0);
            }
        }

        $agentRows = AiworkProjectAgentLog::where('uniacid',$uniacid)
            ->whereBetween('created_at',[$start,$end])
            ->selectRaw($bucketExpr.' AS bucket, COALESCE(SUM(total_tokens),0) AS token_total')
            ->groupBy('bucket')
            ->get()
            ->toArray();
        foreach($agentRows as $row){
            $bucket = (string)($row['bucket'] ?? '');
            if(isset($keyIndex[$bucket])){
                $tokenValues[$keyIndex[$bucket]] += intval($row['token_total'] ?? 0);
            }
        }

        $costRows = MoneyLog::where('uniacid',$uniacid)
            ->where('type',2)
            ->whereBetween('created_at',[$start,$end])
            ->selectRaw($bucketExpr.' AS bucket, COALESCE(SUM(ABS(fee)),0) AS money_total')
            ->groupBy('bucket')
            ->get()
            ->toArray();
        foreach($costRows as $row){
            $bucket = (string)($row['bucket'] ?? '');
            if(isset($keyIndex[$bucket])){
                $costValues[$keyIndex[$bucket]] += round((float)($row['money_total'] ?? 0),2);
            }
        }

        return [
            'labels' => $rangeData['labels'],
            'token' => array_map('intval',$tokenValues),
            'cost' => array_map(static fn($value): float => round((float)$value,2),$costValues),
        ];
    }

    private function dashboardProductTasks(int $uniacid,string $start,string $end): array
    {
        $rows = AiworkTask::where('uniacid',$uniacid)
            ->where('unset',0)
            ->whereBetween('created_at',[$start,$end])
            ->selectRaw('product_id, COUNT(*) AS aggregate')
            ->groupBy('product_id')
            ->get()
            ->toArray();
        $total = 0;
        foreach($rows as $row){
            $total += intval($row['aggregate'] ?? 0);
        }

        $list = [];
        foreach($rows as $row){
            $productId = (string)($row['product_id'] ?? '');
            $value = intval($row['aggregate'] ?? 0);
            if($value <= 0){
                continue;
            }
            $list[] = [
                'product_id' => $productId,
                'name' => $this->productName($productId),
                'value' => $value,
                'percent' => $total > 0 ? round($value / $total * 100,2) : 0,
            ];
        }
        usort($list,static fn(array $a,array $b): int => $b['value'] <=> $a['value']);
        return $list;
    }

    private function dashboardProductCosts(int $uniacid,string $start,string $end): array
    {
        $costMap = [];
        $taskRows = AiworkTask::where('uniacid',$uniacid)
            ->whereBetween('created_at',[$start,$end])
            ->selectRaw('product_id, COALESCE(SUM(consume_money),0) AS aggregate')
            ->groupBy('product_id')
            ->get()
            ->toArray();
        foreach($taskRows as $row){
            $productId = (string)($row['product_id'] ?? '');
            $costMap[$productId] = ($costMap[$productId] ?? 0) + (float)($row['aggregate'] ?? 0);
        }

        $projectCost = (float)AiworkProjectAgentLog::where('uniacid',$uniacid)
            ->whereBetween('created_at',[$start,$end])
            ->sum('consume_money');
        if($projectCost > 0){
            $costMap['project'] = ($costMap['project'] ?? 0) + $projectCost;
        }

        $total = array_sum($costMap);
        $list = [];
        foreach($costMap as $productId => $cost){
            $cost = round((float)$cost,2);
            if($cost <= 0){
                continue;
            }
            $list[] = [
                'product_id' => (string)$productId,
                'name' => $this->productName((string)$productId),
                'value' => $cost,
                'percent' => $total > 0 ? round($cost / $total * 100,2) : 0,
            ];
        }
        usort($list,static fn(array $a,array $b): int => $b['value'] <=> $a['value']);
        return $list;
    }

    private function productName(string $productId): string
    {
        foreach($this->modalServer->productOptions() as $option){
            if((string)($option['id'] ?? '') === $productId){
                return (string)($option['name'] ?? $productId);
            }
        }
        return $productId !== '' ? $productId : '其他任务';
    }

    private function moneyLogTitle(int $type): string
    {
        if($type <= 0){
            return '余额变动';
        }
        $moneyType = $this->moneyServer->moneyType($type);
        $name = (string)($moneyType['value']['name'] ?? '');
        return $name !== '' && $name !== '无' ? $name : '余额变动';
    }

    /**
     * 站点运营看板：今日概览、系统概况和近 7/30 天运营趋势。
     */
    #[Cacheable(prefix: CACHE_PREFIX_KEY,value: "adminpanel:sitedashboard:#{range}",ttl:60)]
    public function siteDashboardData(string $range='7d'): array
    {
        $range = in_array($range,['7d','30d'],true) ? $range : '7d';
        $rangeData = $this->dashboardRange($range);
        $today = date('Y-m-d 00:00:00');
        $charts = $this->siteTrendData($rangeData);

        return [
            'timestamp' => time(),
            'range' => [
                'key' => $range,
                'label' => $rangeData['label'],
                'start' => $rangeData['start'],
                'end' => $rangeData['end'],
            ],
            'summary' => [
                'today_recharge' => round((float)Order::where('unset',0)
                    ->whereIn('status', $this->orderParamsServer->payedstatus)
                    ->where('created_at','>=',$today)
                    ->sum('fee'),2),
                'today_tasks' => AiworkTask::where('unset',0)
                    ->where('created_at','>=',$today)
                    ->count(),
                'today_apps' => App::where('unset',0)
                    ->where('created_at','>=',$today)
                    ->count(),
            ],
            'system' => $this->siteSystemOverview(),
            'charts' => $charts,
        ];
    }

    private function siteTrendData(array $rangeData): array
    {
        $keys = $rangeData['keys'];
        $keyIndex = array_flip($keys);
        $bucketExpr = "DATE_FORMAT(created_at, '%Y-%m-%d')";
        $empty = static fn(): array => array_fill(0,count($keys),0);
        $recharge = $empty();
        $consume = $empty();
        $tasks = $empty();
        $apps = $empty();

        $rechargeRows = Order::where('unset',0)
            ->whereIn('status', $this->orderParamsServer->payedstatus)
            ->whereBetween('created_at',[$rangeData['start'],$rangeData['end']])
            ->selectRaw($bucketExpr.' AS bucket, COALESCE(SUM(fee),0) AS aggregate')
            ->groupBy('bucket')
            ->get()
            ->toArray();
        foreach($rechargeRows as $row){
            $bucket = (string)($row['bucket'] ?? '');
            if(isset($keyIndex[$bucket])){
                $recharge[$keyIndex[$bucket]] += round((float)($row['aggregate'] ?? 0),2);
            }
        }

        $consumeRows = MoneyLog::where('type',2)
            ->whereBetween('created_at',[$rangeData['start'],$rangeData['end']])
            ->selectRaw($bucketExpr.' AS bucket, COALESCE(SUM(ABS(fee)),0) AS aggregate')
            ->groupBy('bucket')
            ->get()
            ->toArray();
        foreach($consumeRows as $row){
            $bucket = (string)($row['bucket'] ?? '');
            if(isset($keyIndex[$bucket])){
                $consume[$keyIndex[$bucket]] += round((float)($row['aggregate'] ?? 0),2);
            }
        }

        $taskTypeMap = [];
        foreach($this->modalServer->productOptions() as $product){
            $productId = (string)($product['id'] ?? '');
            if($productId === ''){
                continue;
            }
            $name = (string)($product['name'] ?? $productId);
            $taskTypeMap[$productId] = [
                'id' => $productId,
                'name' => $name,
                'values' => $empty(),
                'total' => 0,
            ];
        }
        $taskRows = AiworkTask::where('unset',0)
            ->whereBetween('created_at',[$rangeData['start'],$rangeData['end']])
            ->selectRaw($bucketExpr.' AS bucket, product_id, COUNT(*) AS aggregate')
            ->groupBy('bucket','product_id')
            ->get()
            ->toArray();
        foreach($taskRows as $row){
            $bucket = (string)($row['bucket'] ?? '');
            if(!isset($keyIndex[$bucket])){
                continue;
            }
            $productId = (string)($row['product_id'] ?? '');
            $typeId = $productId !== '' ? $productId : 'other';
            $count = intval($row['aggregate'] ?? 0);
            if(!isset($taskTypeMap[$typeId])){
                $taskTypeMap[$typeId] = [
                    'id' => $typeId,
                    'name' => $this->productName($productId),
                    'values' => $empty(),
                    'total' => 0,
                ];
            }
            $index = $keyIndex[$bucket];
            $taskTypeMap[$typeId]['values'][$index] += $count;
            $taskTypeMap[$typeId]['total'] += $count;
            $tasks[$index] += $count;
        }
        uasort($taskTypeMap,static fn(array $a,array $b): int => $b['total'] <=> $a['total']);

        $appRows = App::where('unset',0)
            ->whereBetween('created_at',[$rangeData['start'],$rangeData['end']])
            ->selectRaw($bucketExpr.' AS bucket, COUNT(*) AS aggregate')
            ->groupBy('bucket')
            ->get()
            ->toArray();
        foreach($appRows as $row){
            $bucket = (string)($row['bucket'] ?? '');
            if(isset($keyIndex[$bucket])){
                $apps[$keyIndex[$bucket]] += intval($row['aggregate'] ?? 0);
            }
        }

        return [
            'labels' => $rangeData['labels'],
            'recharge' => [
                'values' => array_map(static fn($value): float => round((float)$value,2),$recharge),
                'total' => round(array_sum($recharge),2),
            ],
            'tasks' => [
                'total' => array_map('intval',$tasks),
                'total_count' => array_sum($tasks),
                'types' => array_values($taskTypeMap),
            ],
            'consume' => [
                'values' => array_map(static fn($value): float => round((float)$value,2),$consume),
                'total' => round(array_sum($consume),2),
            ],
            'apps' => [
                'values' => array_map('intval',$apps),
                'total' => array_sum($apps),
            ],
        ];
    }

    private function siteSystemOverview(): array
    {
        $versionFile = BASE_PATH.'/app/Version/Version.php';
        $version = is_file($versionFile) ? include $versionFile : [];
        $updatedAt = (string)($version['update_at'] ?? $version['update'] ?? '');
        if($updatedAt === '' && is_file($versionFile)){
            $versionMtime = filemtime($versionFile);
            $updatedAt = $versionMtime ? date('Y-m-d H:i:s', $versionMtime) : '';
        }
        $latestLog = Runlog::query()->orderByDesc('id')->first();
        $error = $latestLog ? $latestLog->toArray() : null;

        $exception = null;
        if(!empty($error['id'])){
            $message = trim((string)($error['msg'] ?? ''));
            if($message === ''){
                $message = trim((string)($error['content'] ?? ''));
            }
            $exception = [
                'id' => intval($error['id']),
                'name' => (string)($error['name'] ?? '运行异常'),
                'message' => mb_substr($message,0,120,'UTF-8'),
                'created_at' => (string)($error['created_at'] ?? ''),
            ];
        }

        return [
            'version' => [
                'current' => (string)($version['version'] ?? '0.0.1'),
                'family' => (string)($version['family'] ?? ''),
                'updated_at' => $updatedAt,
            ],
            'latest_exception' => $exception,
            'server' => [
                'php' => PHP_VERSION,
                'os' => PHP_OS_FAMILY.' '.php_uname('m'),
                'swoole' => defined('SWOOLE_VERSION') ? SWOOLE_VERSION : '未启用',
                'memory_limit' => (string)(ini_get('memory_limit') ?: '-'),
                'hostname' => gethostname() ?: '-',
                'timezone' => date_default_timezone_get(),
            ],
        ];
    }




    #[Cacheable(prefix: CACHE_PREFIX_KEY,value: "#{uniacid}:adminpanel:notice",ttl:300)]
    public function noticeData(){
        $vdata = [
            'pagesize' => 4,
            'pagenum' => 1,
            'status' => 1,
        ];
        $notice = $this->noticeServer->list(0,$vdata);
        return $notice['list'];
    }

}
