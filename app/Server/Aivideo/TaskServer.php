<?php

declare(strict_types=1);

namespace App\Server\Aivideo;

use Hyperf\Di\Annotation\Inject;
use Hyperf\Cache\Annotation\Cacheable;
use Hyperf\Cache\Annotation\CacheEvict;

use App\Model\Aivideo\AiworkAsset;
use App\Model\Aivideo\AiworkChatResult;
use App\Model\Aivideo\AiworkImageStyle;
use App\Model\Aivideo\AiworkImageStyleCategory;
use App\Model\Aivideo\AiworkTask;

use App\Server\Aivideo\TaskDeletionServer;
use App\Common\Util;
use App\Common\StatusCode;

/**
 * AI 任务数据读取与格式化
 */
class TaskServer
{
    #[Inject]
    protected TaskDeletionServer $taskDeletionServer;


    #[Inject()]
    protected Util $util;

    /**
     * 查询当前应用的 AI 任务列表
     */
    public function getTasks(int|string $uniacid,array $data=[]): array
    {
        $query = $this->taskQuery($uniacid,$data)->orderBy('id','desc');

        $pagesize = min(max(intval($data['pagesize'] ?? 50),1),100);
        $pagenum = max(intval($data['pagenum'] ?? 1),1);
        $rs = $query->paginate($pagesize,['*'],'page',$pagenum)->toArray();

        $list = [];
        foreach($rs['data'] ?? [] as $task){
            $list[] = $this->serializeTask($task);
        }

        return [
            'list' => $list,
            'total' => $rs['total'] ?? count($list),
        ];
    }

    /**
     * 查询当前筛选条件下的全部任务状态统计
     */
    public function getTaskSummary(
        int|string $uniacid,
        string $product_id,
        string $start_date = '',
        string $end_date = ''
    ): array
    {
        $rows = $this->taskQuery($uniacid,[
            'product_id' => $product_id,
            'start_date' => $start_date,
            'end_date' => $end_date,
        ])
            ->selectRaw('status, COUNT(*) AS aggregate')
            ->groupBy('status')
            ->get()
            ->toArray();
        $summary = [
            'total' => 0,
            'running' => 0,
            'queued' => 0,
            'done' => 0,
            'failed' => 0,
        ];
        foreach($rows as $row){
            $status = (string)($row['status'] ?? '');
            $count = intval($row['aggregate'] ?? 0);
            if(array_key_exists($status,$summary)){
                $summary[$status] = $count;
            }
            $summary['total'] += $count;
        }
        return $summary;
    }

    /**
     * 构建任务查询条件
     */
    private function taskQuery(int|string $uniacid,array $data=[])
    {
        $unset = intval($data['unset'] ?? 0) === 1 ? 1 : 0;
        $query = AiworkTask::where('uniacid',intval($uniacid))->where('unset',$unset);

        if(!empty($data['workspace_id'])){
            $query->where('workspace_id',intval($data['workspace_id']));
        }
        if(!empty($data['id'])){
            $query->where('id',intval($data['id']));
        }
        $productId = trim((string)($data['product_id'] ?? ''));
        if($productId !== ''){
            $query->where('product_id',$productId);
        }
        $keyword = trim((string)($data['keyword'] ?? ''));
        if($keyword !== ''){
            $query->where(function($subQuery) use ($keyword){
                $subQuery->where('params','like','%'.$keyword.'%');
                if(ctype_digit($keyword)){
                    $subQuery->orWhere('id',intval($keyword));
                }
            });
        }
        $startDate = trim((string)($data['start_date'] ?? ''));
        if($startDate !== ''){
            $query->where(
                'created_at',
                '>=',
                strlen($startDate) === 10 ? $startDate.' 00:00:00' : $startDate
            );
        }
        $endDate = trim((string)($data['end_date'] ?? ''));
        if($endDate !== ''){
            $query->where(
                'created_at',
                '<=',
                strlen($endDate) === 10 ? $endDate.' 23:59:59' : $endDate
            );
        }
        
        if(!empty($data['chatid'])){
            $query->where('chatid',intval($data['chatid']));
        }
        if(!empty($data['canvas_id'])){
            $query->where('canvas_id',intval($data['canvas_id']));
        }
        if(!empty($data['canvas_node_id'])){
            $query->where('canvas_node_id',intval($data['canvas_node_id']));
        }
        $status = (string)($data['status'] ?? '');
        if($status === 'processing'){
            $query->whereIn('status',['queued','running']);
        }elseif($status === 'success'){
            $query->where('status','done');
        }elseif($status === 'failed'){
            $query->where('status','failed');
        }
        return $query;
    }


    #[cacheable(prefix: CACHE_PREFIX_KEY,value: '#task:#{taskid}',ttl: 86400)]
    public function getTaskRow(int|string $uniacid,int|string $taskid): array
    {
        $task = AiworkTask::where('id',intval($taskid))
            ->where('uniacid',intval($uniacid))
            ->first();
        if(empty($task['id'])){
            StatusCode::ERR('AI任务不存在');
        }
        return $task->toArray();
    }


    #[CacheEvict(prefix: CACHE_PREFIX_KEY,value: '#task:#{taskid}')]
    public function deleteCache(int|string $uniacid,int|string $taskid): void
    {
    }


    public function deleteTask(int|string $uniacid,int|string $taskid): array
    {
        $task = $this->getTaskRow($uniacid,$taskid);
        if((int)($task['is_abnormal'] ?? 0) === 1){
            StatusCode::ERR('异常任务不能删除');
        }
        if(($task['status'] ?? '') !== 'failed'){
            StatusCode::ERR('只有失败的任务可以删除');
        }

        $deleted = AiworkTask::where('id',intval($taskid))
            ->where('uniacid',intval($uniacid))
            ->where('status','failed')
            ->where('is_abnormal',0)
            ->where('unset',0)
            ->update(['unset'=>1]);
        if(empty($deleted)){
            StatusCode::ERR('任务状态已变化，无法删除');
        }

        $this->deleteCache($uniacid,$taskid);

        return [
            'id' => intval($taskid),
        ];
    }

    /**
     * 将任务移入回收站
     */
    public function moveTasksToRecycle(int|string $uniacid,array|string $payload): int
    {
        $ids = $this->taskIds($payload);
        if($ids === []){
            StatusCode::ERR('请选择要删除的任务');
        }

        $count = AiworkTask::where('uniacid',intval($uniacid))
            ->whereIn('id',$ids)
            ->where('unset',0)
            ->update(['unset'=>1]);
        
        foreach($ids as $id){
            $this->deleteCache($uniacid,$id);
        }

        return $count;
    }


    /**
     * 恢复任务
     */
    public function restoreTasks(int|string $uniacid,array|string $payload): int
    {
        $ids = $this->taskIds($payload);
        if($ids === []){
            StatusCode::ERR('请选择要恢复的任务');
        }

        $count = AiworkTask::where('uniacid',intval($uniacid))
            ->whereIn('id',$ids)
            ->where('unset',1)
            ->update(['unset'=>0]);
        
        foreach($ids as $id){
            $this->deleteCache($uniacid,$id);
        }
        return $count;
    }

    /**
     * 彻底删除任务
     */
    public function purgeTasks(int|string $uniacid,array|string $payload): array
    {
        return $this->taskDeletionServer->purgeTasks($uniacid,$payload);
    }

    /**
     * 清理回收站中的过期任务
     */
    public function cleanupRecycle(int $days=30,int $limit=500): int
    {
        return $this->taskDeletionServer->cleanupExpired($days,$limit);
    }

    /**
     * 将任务ID列表转换为数组
     */
    private function taskIds(array|string $payload): array
    {
        if(is_string($payload)){
            $payload = json_decode($payload,true);
        }
        if(!is_array($payload)){
            return [];
        }
        return array_values(array_unique(array_filter(array_map(
            'intval',
            $payload
        ))));
    }


    public function serializeTask(array $task): array
    {
        $params = $this->decodeJson($task['params'] ?? '');
        $result = $this->decodeJson($task['result'] ?? '');
        $productId = (string)($task['product_id'] ?? $params['product_id'] ?? '');
        $chatResult = null;
        if(
            $productId === VideoParams::PRODUCT_TYPE_CHAT
        ){
            $chatResult = AiworkChatResult::where('uniacid',intval($task['uniacid'] ?? 0))
                ->where('taskid',intval($task['id'] ?? 0))
                ->first();
            if(!empty($chatResult['id'])){
                $chatResult = $chatResult->toArray();
                $storedResponse = $this->decodeJson($chatResult['result_json'] ?? '');
                if($storedResponse !== []){
                    $result = $storedResponse;
                }else{
                    $message = ['role' => 'assistant','content' => (string)($chatResult['content'] ?? '')];
                    if((string)($chatResult['reasoning_content'] ?? '') !== ''){
                        $message['reasoning_content'] = (string)$chatResult['reasoning_content'];
                    }
                    $result = [
                        'object' => 'chat.completion',
                        'choices' => [[
                            'index' => 0,
                            'message' => $message,
                            'finish_reason' => (string)($chatResult['finish_reason'] ?? ''),
                        ]],
                    ];
                }
            }else{
                $chatResult = null;
            }
        }
        $assets = [];
        foreach($params['assets'] ?? [] as $asset){
            $assets[] = [
                'url' => !empty($asset['path']) ? $this->util->tomedia($task['uniacid'],$asset['path']) : '',
                'name' => (string)($asset['name'] ?? ''),
                'path' => (string)($asset['path'] ?? ''),
                'format' => (string)($asset['format'] ?? ''),
                'kind' => (string)($asset['kind'] ?? ''),
            ];
        }

        $outputs = $this->buildOutputs($task,$result);
        $answer = (string)(
            $chatResult['content']
            ?? $result['choices'][0]['message']['content']
            ?? ''
        );
        $reasoning = (string)(
            $chatResult['reasoning_content']
            ?? $result['choices'][0]['message']['reasoning_content']
            ?? ''
        );

        return [
            'id' => intval($task['id']),
            'chatid' => intval($task['chatid'] ?? $params['chatid'] ?? 0),
            'workspace_id' => intval($task['workspace_id'] ?? 0),
            'canvas_id' => intval($task['canvas_id'] ?? $params['canvas_id'] ?? 0),
            'canvas_node_id' => intval(
                $task['canvas_node_id'] ?? $params['canvas_node_record_id'] ?? 0
            ),
            'project_id' => intval($task['project_id'] ?? $params['project_id'] ?? 0),
            'project_dispatch_task_id' => intval(
                $task['project_dispatch_task_id'] ?? $params['project_dispatch_task_id'] ?? 0
            ),
            'product_id' => $productId,
            'mode' => (string)($task['mode'] ?? $params['mode'] ?? ''),
            'model_label' => trim(
                (string)($params['model_label'] ?? '').' '.(string)($params['version_label'] ?? '')
            ),
            'title' => mb_substr(trim((string)($task['prompt'] ?? $params['prompt'] ?? '')),0,30) ?: 'AI 生成任务',
            'prompt' => (string)($task['prompt'] ?? $params['prompt'] ?? ''),
            'status' => (string)($task['status'] ?? 'queued'),
            'progress' => intval($task['progress'] ?? 0),
            'deduct_status' => intval($task['deduct_status'] ?? 0),
            'consume_money' => (float)($task['consume_money'] ?? 0),
            'consume_jifen' => (float)($task['consume_jifen'] ?? 0),
            'params' => $params,
            'params_display' => $this->displayParams($params,$productId),
            'result' => $result,
            'answer' => $answer,
            'reasoning_content' => $reasoning,
            'outputs' => $outputs,
            'assets' => $assets,
            'result_url' => (string)($task['result_url'] ?? ''),
            'result_image' => (string)($task['result_image'] ?? ''),
            'error' => (string)($task['error'] ?? ''),
            'is_abnormal' => intval($task['is_abnormal'] ?? 0),
            'unset' => intval($task['unset'] ?? 0),
            'created_at' => $this->formatDateValue($task['created_at'] ?? ''),
            'updated_at' => $this->formatDateValue($task['updated_at'] ?? ''),
        ];
    }


    private function buildOutputs(array $task,array $result): array
    {
        $taskid = intval($task['id'] ?? 0);
        $uniacid = intval($task['uniacid'] ?? 0);
        $assets = $taskid > 0
            ? AiworkAsset::where('uniacid',$uniacid)
                ->where('taskid',$taskid)
                ->where('status',1)
                ->orderBy('id','asc')
                ->get()
                ->toArray()
            : [];
        if(!empty($assets)){
            $typeMap = [0 => 'image',1 => 'video',2 => 'audio',3 => 'other'];
            return array_map(fn(array $asset): array => [
                'asset_id' => intval($asset['id'] ?? 0),
                'kind' => $typeMap[intval($asset['type'] ?? 3)] ?? 'other',
                'url' => (string)($asset['url'] ?? ''),
                'path' => (string)($asset['path'] ?? ''),
                'source_url' => (string)($asset['source_url'] ?? ''),
                'is_transferred' => intval($asset['is_transferred'] ?? 0),
                'format' => (string)($asset['format'] ?? ''),
                'size' => (string)($asset['resolution'] ?? ''),
                'file_size' => intval($asset['size'] ?? 0),
                'duration' => $typeMap[intval($asset['type'] ?? 3)] === 'audio'
                    ? (float)($asset['resolution'] ?? 0)
                    : null,
            ],$assets);
        }

        $productId = (string)($task['product_id'] ?? '');
        $outputs = [];
        if($productId === VideoParams::PRODUCT_TYPE_IMAGE){
            foreach(($result['data'] ?? []) as $image){
                if(empty($image['url'])){
                    continue;
                }
                $outputs[] = [
                    'kind' => 'image',
                    'url' => (string)$image['url'],
                    'format' => (string)($image['output_format'] ?? ''),
                    'size' => (string)($image['size'] ?? ''),
                ];
            }
        }elseif($productId === VideoParams::PRODUCT_TYPE_VIDEO){
            $url = (string)(
                $result['content']['video_url']
                ?? $result['video_url']
                ?? $result['output']['video_url']
                ?? ''
            );
            if($url !== ''){
                $outputs[] = [
                    'kind' => 'video',
                    'url' => $url,
                    'format' => (string)($result['output_format'] ?? 'mp4'),
                ];
            }
        }elseif(in_array($productId,[
            VideoParams::PRODUCT_TYPE_AUDIO,
            VideoParams::PRODUCT_TYPE_SPEECH,
        ],true)){
            $url = (string)($result['url'] ?? $result['audio_url'] ?? '');
            if($url !== ''){
                $outputs[] = [
                    'kind' => 'audio',
                    'url' => $url,
                    'format' => (string)($result['audio_config']['format'] ?? ''),
                    'duration' => (float)($result['duration'] ?? $result['original_duration'] ?? 0),
                ];
            }
        }
        return $outputs;
    }

    /**
     * 将任务参数中的值转换为界面可读名称
     */
    private function displayParams(array $params,string $productId): array
    {
        $items = [];
        $add = function(
            string $key,
            string $label,
            array $options = [],
            string $name = ''
        ) use (&$items,$params): void {
            if(!array_key_exists($key,$params)){
                return;
            }
            $value = $params[$key];
            if($value === '' || $value === null || $value === []){
                return;
            }
            $displayValue = is_scalar($value)
                ? (string)$value
                : (string)json_encode($value,JSON_UNESCAPED_UNICODE);
            if($name === '' && $options !== []){
                $name = $this->optionName($options,$value);
            }
            $items[] = [
                'key' => $key,
                'label' => $label,
                'value' => $displayValue,
                'name' => $name !== '' ? $name : $displayValue,
            ];
        };
        $addBool = function(string $key,string $label) use (&$items,$params): void {
            if(!array_key_exists($key,$params) || !$params[$key]){
                return;
            }
            $items[] = [
                'key' => $key,
                'label' => $label,
                'value' => '1',
                'name' => '开启',
            ];
        };

        $modeOptions = $productId === VideoParams::PRODUCT_TYPE_IMAGE
            ? VideoParams::IMAGE_MODE
            : ($productId === VideoParams::PRODUCT_TYPE_VIDEO ? VideoParams::MODE : []);
        $resolutionOptions = $productId === VideoParams::PRODUCT_TYPE_IMAGE
            ? VideoParams::IMAGE_RESOLUTION
            : ($productId === VideoParams::PRODUCT_TYPE_VIDEO ? VideoParams::RESOLUTION : []);
        $ratioOptions = $productId === VideoParams::PRODUCT_TYPE_IMAGE
            ? VideoParams::IMAGE_RATIO
            : ($productId === VideoParams::PRODUCT_TYPE_VIDEO ? VideoParams::RATIO : []);
        $formatOptions = match($productId){
            VideoParams::PRODUCT_TYPE_AUDIO => VideoParams::AUDIO_FORMAT,
            VideoParams::PRODUCT_TYPE_SPEECH => VideoParams::SPEECH_FORMAT,
            VideoParams::PRODUCT_TYPE_IMAGE,
            VideoParams::PRODUCT_TYPE_VIDEO => VideoParams::FORMAT,
            default => [],
        };
        $sampleRateOptions = match($productId){
            VideoParams::PRODUCT_TYPE_AUDIO => VideoParams::AUDIO_SAMPLE_RATE,
            VideoParams::PRODUCT_TYPE_SPEECH => VideoParams::SPEECH_SAMPLE_RATE,
            default => [],
        };

        $styleIds = array_values(array_filter([
            intval($params['style_id'] ?? 0),
            intval($params['image_style_id'] ?? 0),
        ]));
        $styleMap = [];
        if($styleIds !== []){
            $styles = AiworkImageStyle::whereIn('id',array_unique($styleIds))
                ->get()
                ->toArray();
            $styleMap = array_column($styles,'name','id');
        }
        $categoryMap = [];
        $categoryId = intval($params['image_style_category_id'] ?? 0);
        if($categoryId > 0){
            $category = AiworkImageStyleCategory::where('id',$categoryId)->first();
            if(!empty($category['name'])){
                $categoryMap[$categoryId] = (string)$category['name'];
            }
        }

        $add('product_id','产品类型',VideoParams::PRODUCT);
        $add('modal_id','模型',[],trim((string)($params['model_label'] ?? '')));
        $add('version_id','模型版本',[],trim((string)($params['version_label'] ?? '')));
        $add('mode','生成模式',$modeOptions);
        $add('resolution','分辨率',$resolutionOptions);
        $add('ratio','画面比例',$ratioOptions);
        $add('duration','生成时长',VideoParams::DURATION);
        $add('count','生成数量',VideoParams::COUNT);
        $add('format','输出格式',$formatOptions);
        $add('language','语言',VideoParams::LANGUAGE);
        $add('voice','声音',VideoParams::VOICE);
        $add('sample_rate','采样率',$sampleRateOptions);
        $add('speaker','音色',VideoParams::SPEECH_SPEAKER);
        $add('speech_tone','语气',VideoParams::SPEECH_TONE);
        $add(
            'speech_tone_custom',
            '自定义语气',
            [],
            trim((string)($params['speech_tone_custom'] ?? ''))
        );
        $add(
            'style_id',
            '图片风格',
            [],
            (string)($styleMap[intval($params['style_id'] ?? 0)] ?? '')
        );
        $add('image_width','图片宽度');
        $add('image_height','图片高度');
        $add('pagetype','任务类型',[
            ['name'=>'单任务','value'=>'single'],
            ['name'=>'批量任务','value'=>'batch'],
            ['name'=>'画布任务','value'=>'canvas'],
            ['name'=>'项目组任务','value'=>'project'],
        ]);
        $addBool('thinking','思考模式');
        $addBool('enable_subtitle','字幕');

        return $items;
    }

    private function optionName(array $options,mixed $value): string
    {
        foreach($options as $option){
            if((string)($option['value'] ?? '') === (string)$value){
                return (string)($option['name'] ?? $value);
            }
        }
        return is_scalar($value) ? (string)$value : '';
    }


    private function decodeJson(mixed $json): array
    {
        if(is_array($json)){
            return $json;
        }
        if(!is_string($json) || $json === ''){
            return [];
        }
        $data = json_decode($json,true);
        return is_array($data) ? $data : [];
    }


    private function formatDateValue(mixed $value): string
    {
        if($value instanceof \DateTimeInterface){
            return $value->format('Y-m-d H:i:s');
        }
        return (string)($value ?? '');
    }
}
