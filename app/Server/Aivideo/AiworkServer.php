<?php

declare(strict_types=1);

namespace App\Server\Aivideo;

use App\Common\StatusCode;
use App\Job\AiworkJob;
use App\Job\AssetJob;
use App\Job\AiworkProjectMediaSyncJob;
use App\Annotation\Avalidate;
use Hyperf\Di\Annotation\Inject;
use Hyperf\DbConnection\Db;

use App\Server\Aivideo\VideoParams;
use App\Model\Aivideo\AiworkTask;
use App\Model\Aivideo\AiworkChatResult;
use App\Model\Aivideo\AiworkPreference;
use App\Model\Aivideo\ModalVersion;
use App\Model\Aivideo\AiworkProjectDispatchTask;

use App\Server\Com\WsServer;
use App\Server\Com\StorageUsageServer;
use App\Server\Settings\SettingServer;
use App\Server\Aivideo\ModalServer;
use App\Server\Aivideo\ChatServer;
use App\Server\Aivideo\TaskServer;
use App\Server\Site\RunlogServer;
use App\Server\Third\VolcAudioApi;
use App\Server\Third\VolcChatApi;
use App\Server\Third\VolcImageApi;
use App\Server\Third\VolcVideoApi;
use App\Server\Third\DeepSeekChatApi;
use App\Server\Third\VolcSpeechApi;
use App\Common\Util;
use App\Server\Com\LogServer;

/**
 * AI 工作台
 */
class AiworkServer
{
    #[Inject()]
    protected WorkspaceServer $workspaceServer;

    #[Inject()]
    protected ModalServer $modalServer;

    #[Inject()]
    protected VideoParams $videoParams;

    #[Inject()]
    protected ImageStyleServer $imageStyleServer;

    #[Inject()]
    protected SettingServer $settingServer;

    #[Inject()]
    protected VolcImageApi $volcImageApi;

    #[Inject()]
    protected VolcChatApi $volcChatApi;

    #[Inject()]
    protected DeepSeekChatApi $deepSeekChatApi;

    #[Inject()]
    protected VolcAudioApi $volcAudioApi;

    #[Inject()]
    protected VolcSpeechApi $volcSpeechApi;

    #[Inject()]
    protected VolcVideoApi $volcVideoApi;

    #[Inject()]
    protected AiworkJob $aiworkJob;

    #[Inject()]
    protected AssetJob $assetJob;

    #[Inject()]
    protected AiworkProjectMediaSyncJob $projectMediaSyncJob;

    #[Inject()]
    protected TaskServer $taskServer;

    #[Inject()]
    protected ChatServer $chatServer;

    #[Inject()]
    protected WsServer $wsServer;

    #[Inject()]
    protected RunlogServer $runlogServer;

    #[Inject()]
    protected Util $util;

    #[Inject()]
    protected AssetServer $assetServer;

    #[Inject()]
    protected StorageUsageServer $storageUsageServer;

    #[Inject()]
    protected VoiceServer $voiceServer;

    #[Inject()]
    protected BillingServer $billingServer;

    /**
     * 工作台页面初始化数据
     */
    public function index(int|string $uniacid,array $data=array()): array
    {

        $workspace = $this->getWorkspace($uniacid, $data['workspace_id'] ?? 0);

        $product = $this->getProduct($uniacid, $workspace, $data['product_id'] ?? '');

        $product_type = $product['default_product']['value'];
        
        $modal = $this->getModal($uniacid,$product_type,$data['modal_id'] ?? 0, $data['version_id'] ?? 0);

        $use_modal_id = '';
        if(!empty($modal['default_version'])){
            $version = ModalVersion::where('id', $modal['default_version']['value'])->first();
            if(!empty($version['modalid'])){
                $use_modal_id = $version['modalid'];
            }
        }

        $Params = $this->videoParams::getAvailableOptions($use_modal_id,$product_type);
        $styleConfig = $product_type === $this->videoParams::PRODUCT_TYPE_IMAGE
            ? $this->imageStyleServer->publicConfig()
            : ['style_groups' => [], 'default_style' => []];
        

        $default_sample_rate = '';
        if(!empty($Params['sample_rate'])){
            $default_sample_rate = array_find($Params['sample_rate'],function(array $item): bool {
                return (bool)($item['isdefault'] ?? false);
            });
        }

        return [
            'workspace' => $workspace['workspace'],
            'default_workspace' => $workspace['default_workspace'],

            'product' => $product['product'],
            'default_product' => $product['default_product'],
            
            'modals' => $modal['modal'],
            'default_modal' => $modal['default_modal'],
            'default_version' => $modal['default_version'],

            'mode' => $Params['mode'],
            'default_mode' => !empty($Params['mode']) ? $Params['mode'][0] : '',

            'style_groups' => $styleConfig['style_groups'],
            'default_style' => $styleConfig['default_style'],

            'ratio' => $Params['ratio'],
            'default_ratio' => !empty($Params['ratio']) ? $Params['ratio'][0] : '',

            'duration' => $Params['duration'],
            'default_duration' => !empty($Params['duration']) ? $Params['duration'][0] : '',

            'resolution' => $Params['resolution'],
            'default_resolution' => !empty($Params['resolution']) ? $Params['resolution'][0] : '',

            'format' => $Params['format'],
            'language' => $Params['language'],
            'voice' => $Params['voice'],
            
            'speaker' => $Params['speaker'],
            'default_speaker' => !empty($Params['speaker']) ? $Params['speaker'][0] : '',

            'speech_tone' => $Params['speech_tone'] ?? [],
            'default_speech_tone' => !empty($Params['speech_tone']) ? $Params['speech_tone'][0] : '',

            'sample_rate' => $Params['sample_rate'] ?? [],
            'default_sample_rate' => $default_sample_rate,

            'count' => $Params['count'] ?? [],
            'thinking' => !empty($Params['thinking']),
            'upload' => $Params['upload'] ?? [],

            'maxtext' => $Params['maxtext'] ?? 0,
            'maximage' => $Params['maximage'] ?? 0,
            'maximagesize' => $Params['maximagesize'] ?? 0,
            'imagepix' => $Params['imagepix'] ?? [0,0],
            'imageratio' => $Params['imageratio'] ?? [0,0],
            'maxvideo' => $Params['maxvideo'] ?? 0,
            'maxvideosize' => $Params['maxvideosize'] ?? 0,
            'videoduration' => $Params['videoduration'] ?? [0,0],
        ];
    }


    /**
     * 基于已有音色创建当前管理员的自定义预设。
     */
    public function createVoice(int|string $uniacid,int $adminid,array $data): array
    {
        $speaker = trim((string)($data['speaker'] ?? ''));
        if($speaker !== ''){
            $sourceVoice = array_find(
                $this->videoParams::SPEECH_SPEAKER,
                fn(array $item): bool => (string)($item['value'] ?? '') === $speaker
            );
            if(empty($sourceVoice)){
                StatusCode::ERR('基础音色不存在');
            }
        }
        return $this->voiceServer->createUserVoice($uniacid,$adminid,$data);
    }


    /**
     * 使用的产品
     */
    public function getProduct(int|string $uniacid,array $workspace,int|string $product_id=''): array
    {
        $list = $this->videoParams::PRODUCT;
        $setting = $this->settingServer->getSettings(0,'siteset');

        $product = [];
        $settingKeys = [
            $this->videoParams::PRODUCT_TYPE_CHAT => 'prochat',
            $this->videoParams::PRODUCT_TYPE_IMAGE => 'proimage',
            $this->videoParams::PRODUCT_TYPE_AUDIO => 'proaudio',
            $this->videoParams::PRODUCT_TYPE_SPEECH => 'prospeech',
            $this->videoParams::PRODUCT_TYPE_VIDEO => 'provideo',
        ];
        foreach($list as $value){
            $settingKey = $settingKeys[$value['value']] ?? '';
            if($settingKey !== '' && empty($setting[$settingKey])){
                $modals = $this->modalServer->getModalLevel($uniacid,$value['value']);
                if(!empty($modals)){
                    $product[] = $value;
                }
            }
        }
        if(empty($product)){
            StatusCode::ERR('暂无可用的生成模型，请联系管理员配置');
        }
       
        $de_product_id = $workspace['default_product']['value'] ?? '';
        if(!empty($product_id) && in_array($product_id, array_column($product, 'value'))){
            $de_product_id = $product_id;
        }

        $de_product_id = !empty($de_product_id) && in_array($de_product_id,array_column($product,'value'),true)
            ? $de_product_id
            : $product[0]['value'];
        
        $default_product = [];
        if(!empty($de_product_id)){
            $default_product = array_filter($product, function (array $product) use ($de_product_id): bool {
                return $product['value'] == $de_product_id;
            });
            if(!empty($default_product)){
                $default_product = array_values($default_product)[0];
            }
        }
        return [
            'product' => $product,
            'default_product' => $default_product,
        ];
    }

    public function getPreferredProduct(int|string $uniacid,int|string $adminid): string
    {
        if(empty($adminid)){
            return '';
        }
        $row = AiworkPreference::where('uniacid',intval($uniacid))
            ->where('adminid',intval($adminid))
            ->first();
        return (string)($row['product_type'] ?? '');
    }


    /**
     * 保存产品偏好设置
     */
    public function savePreferredProduct(
        int|string $uniacid,
        int|string $adminid,
        string $productId
    ): array {
        if(empty($adminid)){
            StatusCode::ERR('管理员信息不正确');
        }
        if(!in_array($productId,$this->videoParams::PRODUCT_TYPE,true)){
            StatusCode::ERR('产品类型不正确');
        }
        $row = AiworkPreference::where('uniacid',intval($uniacid))
            ->where('adminid',intval($adminid))
            ->first();
        if(!empty($row['id'])){
            AiworkPreference::where('id',intval($row['id']))->update([
                'product_type' => $productId,
            ]);
        }else{
            AiworkPreference::insert([
                'uniacid' => intval($uniacid),
                'adminid' => intval($adminid),
                'product_type' => $productId,
            ]);
        }
        return [
            'product_id' => $productId,
        ];
    }


    public function getModal(int|string $uniacid,string $product_id,int|string $modal_id=0,int|string $version_id=0): array
    {

        if(!in_array($product_id, $this->videoParams::PRODUCT_TYPE)) {
            StatusCode::ERR('产品类型不正确');
        }

        $list = $this->modalServer->getModalLevel($uniacid,$product_id);
        $defaultModal = [];
        $defaultVersion = [];
        
        if(!empty($modal_id) && !empty($version_id)) {
            $children = [];
            foreach($list as $modal) {
                if($modal['value'] == $modal_id) {
                    $defaultModal = [
                        'value' => $modal['value'] ?? 0,
                        'label' => $modal['label'] ?? '',
                    ];
                    $children = $modal['children'];
                    break;
                }
            }

            foreach($children as $child) {
                if($child['value'] == $version_id) {
                    $defaultVersion = [
                        'value' => $child['value'] ?? 0,
                        'label' => $child['label'] ?? '',
                    ];
                    break;
                }
            }

            if(empty($defaultModal)){
                StatusCode::ERR('产品使用的模型不存在');
            }
            if(empty($defaultVersion)){
                StatusCode::ERR('产品使用的模型版本不存在');
            }

        }else{
            $modal = !empty($list[0]) ? $list[0] : [];
            $defaultModal = [
                'value' => $modal['value'] ?? 0,
                'label' => $modal['label'] ?? '',
            ];
            if(!empty($modal['children'])) {
                $defaultVersion = [
                    'value' => $modal['children'][0]['value'] ?? 0,
                    'label' => $modal['children'][0]['label'] ?? '',
                ];
            }
        }

        return [
            'modal' => $list,
            'default_modal' => $defaultModal,
            'default_version' => $defaultVersion,
        ];
    }


    /**
     * 使用的工作空间
     */
    public function getWorkspace(int|string $uniacid,int|string $workspace_id=0): array
    {
        $workspaceResult = $this->workspaceServer->list($uniacid, [
            'status' => WorkspaceServer::STATUS_ENABLED,
            'pagenum' => 1,
            'pagesize' => 100,
        ]);
        $worklist = $workspaceResult['list'];

        $workspaces = array_map(function (array $workspace): array {
            return [
                'value' => $workspace['id'],
                'label' => $workspace['name'],
            ];
        }, $worklist);

        if(!empty($workspace_id)) {
            $defaultWorkspace = array_filter($workspaces, function (array $workspace) use ($workspace_id): bool {
                return $workspace['value'] == $workspace_id;
            });
            if(!empty($defaultWorkspace)){
                $defaultWorkspace = array_values($defaultWorkspace)[0];
            }
        }else{
            $defaultWorkspace = !empty($workspaces) ? $workspaces[0] : [];
        }
        if(empty($defaultWorkspace)) {
            $defaultWorkspace = !empty($workspaces) ? $workspaces[0] : [
                'value' => 0,
                'label' => '默认工作空间',
            ];
        }
        return [
            'workspace' => $workspaces,
            'default_workspace' => $defaultWorkspace,
        ];
    }


    /**
     * 创建工作任务
     */
    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'integer','message'=>'应用id不正确'],
        ['name' => 'adminid','key' =>1, 'rule' => 'integer','message'=>'管理员id不正确'],
        ['name' => 'pagetype','key' =>3, 'rule' => 'in:single,batch,canvas,project','message'=>'任务类型不正确'],
    ])]
    public function create(
        int|string $uniacid,
        int|string $adminid,
        array|string $data,
        string $pagetype = 'single',
        bool $allowBatchChat = false
    ): array
    {
        if(is_string($data)){
            $data = json_decode($data,true);
        }
        if(!is_array($data) || empty($data)){
            StatusCode::ERR('任务信息不正确');
        }
        
        $params = [
            'pagetype' => $pagetype,
            'chatid' => intval($data['chatid'] ?? 0),
            'workspace_id' => $data['workspace_id'] ?? 0,
            'modal_id' => $data['modal_id'] ?? 0,
            'version_id' => $data['version_id'] ?? 0,
            'model_label' => $data['model_label'] ?? '',
            'version_label' => $data['version_label'] ?? '',
            'product_id' => $data['product_id'] ?? '',
            'prompt' => $data['prompt'] ?? '',
            'style_id' => intval($data['style_id'] ?? 0),
            'image_style_preview' => !empty($data['image_style_preview']) ? 1 : 0,
            'image_style_id' => intval($data['image_style_id'] ?? 0),
            'image_style_category_id' => intval($data['image_style_category_id'] ?? 0),
            'product_type' => $data['product_type'] ?? '',
            'mode' => $data['mode'] ?? '',
            'count' => intval($data['count'] ?? 0),
            'assets' => $data['assets'] ?? [],
            'ratio' => $data['ratio'] ?? '',
            'duration' => $data['duration'] ?? '',
            'resolution' => $data['resolution'] ?? '',
            'format' => $data['format'] ?? '',
            'language' => $data['language'] ?? '',
            'voice' => $data['voice'] ?? '',
            'image_width' => $data['image_width'] ?? 0,
            'image_height' => $data['image_height'] ?? 0,
            'first_frame' => $data['first_frame'] ?? '',
            'last_frame' => $data['last_frame'] ?? '',
            'camera_segments' => $data['camera_segments'] ?? [],
            'thinking' => !empty($data['thinking']),
            'history_limit' => max(0, min(30, intval($data['history_limit'] ?? 30))),
            'references' => $data['references'] ?? [],
            'speaker' => $data['speaker'] ?? '',
            'speakers' => is_array($data['speakers'] ?? null) ? array_values($data['speakers']) : [],
            'speech_tone' => trim((string)($data['speech_tone'] ?? '')),
            'speech_tone_custom' => trim((string)($data['speech_tone_custom'] ?? '')),
            'audio_config' => $data['audio_config'] ?? [],
            'sample_rate' => $data['sample_rate'] ?? 0,
            'enable_subtitle' => !empty($data['enable_subtitle']),
            'watermark' => $data['watermark'] ?? [],
            'additions' => $data['additions'] ?? [],
            'mix_speaker' => $data['mix_speaker'] ?? [],
            'canvas_id' => intval($data['canvas_id'] ?? 0),
            'canvas_node_key' => trim((string)($data['canvas_node_key'] ?? '')),
            'canvas_node_record_id' => intval($data['canvas_node_record_id'] ?? 0),
            'project_id' => intval($data['project_id'] ?? 0),
            'project_dispatch_task_id' => intval($data['project_dispatch_task_id'] ?? 0),
        ];

        $this->checkParams($uniacid,$params,$adminid,$allowBatchChat);
        $canvasNodeId = $this->resolveCanvasNodeId($uniacid,$adminid,$params);

        $created = Db::transaction(function() use (&$params,$uniacid,$adminid,$canvasNodeId){
            if(empty($params['chatid'])){
                $params['chatid'] = $this->chatServer->createChat(
                    $uniacid,
                    $adminid,
                    $params['workspace_id'],
                    (string)$params['product_id'],
                    $params['prompt']
                );
            }
            $indata = [
                'uniacid' => intval($uniacid),
                'adminid' => intval($adminid),
                'chatid' => intval($params['chatid']),
                'workspace_id' => intval($params['workspace_id']),
                'canvas_id' => intval($params['canvas_id'] ?? 0),
                'canvas_node_id' => $canvasNodeId,
                'project_id' => intval($params['project_id'] ?? 0),
                'project_dispatch_task_id' => intval($params['project_dispatch_task_id'] ?? 0),
                'modal_id' => intval($params['modal_id']),
                'version_id' => intval($params['version_id']),
                'product_id' => (string)$params['product_id'],
                'mode' => (string)$params['mode'],
                'params' => $this->encodeJson($params),
                'status' => 'queued',
                'progress' => 0,
                'deduct_status' => BillingServer::initialDeductStatus(),
            ];
            $id = AiworkTask::insertGetId($indata);
            if(!empty($params['project_dispatch_task_id'])){
                AiworkProjectDispatchTask::where('id',intval($params['project_dispatch_task_id']))->update([
                    'aiwork_task_id' => $id,
                ]);
            }
            return [
                'id' => $id,
                'adminid' => intval($adminid),
            ];
        });
        $taskid = intval($created['id'] ?? 0);
        if(empty($taskid)){
            StatusCode::ERR('任务创建失败');
        }
        $queuedTask = $this->taskServer->serializeTask(
            $this->taskServer->getTaskRow($uniacid,$taskid)
        );
        $queuedTask['chatid'] = intval($params['chatid']);
        $this->chatServer->touchChat($uniacid,$params['chatid']);
        $this->sendTaskWs($uniacid,$created['adminid'],'queued',$queuedTask);

        try {
            $this->aiworkJob->runTask($uniacid, $adminid, $taskid);
        } catch (\Throwable $e) {
            LogServer::write('runTask error');
            $this->failTask(
                $uniacid,
                $taskid,
                '任务投递失败：' . $e->getMessage(),
                $adminid
            );
            StatusCode::ERR('任务提交失败，请稍后重试');
        }

        return $queuedTask;
    }

    /**
     * 将任务直接关联到画布记录。
     */
    private function resolveCanvasNodeId(
        int|string $uniacid,
        int|string $adminid,
        array $params
    ): int {
        $canvasId = intval($params['canvas_id'] ?? 0);
        $recordId = intval($params['canvas_node_record_id'] ?? 0);
        $nodeKey = trim((string)($params['canvas_node_key'] ?? ''));
        if($canvasId <= 0){
            return 0;
        }
        if($recordId > 0){
            $exists = (array) Db::table('aiwork_canvas_node')
                ->where('id',$recordId)
                ->where('canvas_id',$canvasId)
                ->where('uniacid',intval($uniacid))
                ->where('adminid',intval($adminid))
                ->first();
            if(!empty($exists['id'])){
                return $recordId;
            }
        }
        if($nodeKey === ''){
            return 0;
        }
        $row = (array) Db::table('aiwork_canvas_node')
            ->where('canvas_id',$canvasId)
            ->where('uniacid',intval($uniacid))
            ->where('adminid',intval($adminid))
            ->where('node_key',$nodeKey)
            ->first();
        return intval($row['id'] ?? 0);
    }


    /**
     * 执行任意 AI 任务，后续视频、对话等任务在这里分发
     * 由job异步执行，避免阻塞主线程
     */
    public function executeTask(int|string $uniacid,int|string $taskid): array
    {
        $task = $this->taskServer->getTaskRow($uniacid,$taskid);
        $params = $this->decodeJson($task['params'] ?? '');
        $productId = (string)($task['product_id'] ?? $params['product_id'] ?? '');
        if(!$this->beginTask($uniacid,$taskid)){
            return $this->taskServer->serializeTask($task);
        }
        if(in_array($productId,[
            $this->videoParams::PRODUCT_TYPE_IMAGE,
            $this->videoParams::PRODUCT_TYPE_AUDIO,
            $this->videoParams::PRODUCT_TYPE_SPEECH,
        ],true)){
            $runningRow = $this->taskServer->getTaskRow($uniacid,$taskid);
            $runningTask = $this->taskServer->serializeTask($runningRow);
            $this->sendTaskWs($uniacid,$runningRow['adminid'] ?? 0,'running',$runningTask);
        }

        if($productId === $this->videoParams::PRODUCT_TYPE_IMAGE){
            return $this->completeTask($uniacid,$taskid,$this->subImageTask($uniacid,$params));
        }elseif($productId === $this->videoParams::PRODUCT_TYPE_CHAT){
            $runningRow = $this->taskServer->getTaskRow($uniacid,$taskid);
            $runningTask = $this->taskServer->serializeTask($runningRow);
            $this->sendTaskWs($uniacid,$runningRow['adminid'] ?? 0,'running',$runningTask);
            return $this->completeTask(
                $uniacid,
                $taskid,
                $this->submitChatTask($uniacid,$params,$taskid)
            );
        }elseif($productId === $this->videoParams::PRODUCT_TYPE_AUDIO){
            return $this->completeTask($uniacid,$taskid,$this->submitAudioTask($uniacid,$params,$taskid));
        }elseif($productId === $this->videoParams::PRODUCT_TYPE_SPEECH){
            return $this->completeTask($uniacid,$taskid,$this->submitSpeechTask($uniacid,$params,$taskid));
        }elseif($productId === $this->videoParams::PRODUCT_TYPE_VIDEO){
            return $this->startVideoTask($uniacid,$taskid,$params);
        }

        StatusCode::ERR('暂不支持该任务类型');
        return [];
    }


    /**
     * 查询模型、版本和可用 API Key。
     */
    private function resolveModelContext(array $params): array
    {
        $modal = $this->modalServer->get($params['modal_id'] ?? 0);
        $version = array_find($modal['versions'] ?? [],function($v) use ($params){
            return (string)$v['id'] === (string)($params['version_id'] ?? 0);
        });
        if(empty($version['modalid'])){
            StatusCode::ERR('模型版本号不存在');
        }
        $apiKeys = $this->modalServer->getAvailableApiKeyList($modal['uniacid'], $modal['id']);
        return [
            'modal' => $modal,
            'version' => $version,
            'apikey' => (string)($apiKeys[0] ?? ''),
            'acctype' => $modal['acctype'] ?? 'normal',
            'apitype' => intval($modal['apitype'] ?? 0),
        ];
    }


    private function submitChatTask(int|string $uniacid,array $params,int|string $taskid): array
    {
        $context = $this->resolveModelContext($params);
        $messages = [];
        $historyLimit = max(0, min(30, intval($params['history_limit'] ?? 30)));
        $history = $historyLimit > 0
            ? $this->chatServer->getChatHistory(
                $uniacid,
                intval($params['chatid'] ?? 0),
                $historyLimit
            )
            : [];
        foreach($history as $item){
            $historyParams = $this->decodeJson($item['params'] ?? '');
            $historyResult = $this->decodeJson($item['result'] ?? '');
            $historyPrompt = trim((string)($historyParams['prompt'] ?? ''));
            $historyAnswer = trim((string)(
                $item['chat_result']['content']
                ?? $historyResult['choices'][0]['message']['content']
                ?? ''
            ));
            if($historyPrompt !== ''){
                $messages[] = ['role' => 'user','content' => $historyPrompt];
            }
            if($historyAnswer !== ''){
                $messages[] = ['role' => 'assistant','content' => $historyAnswer];
            }
        }

        $imageParts = [];
        foreach(($params['assets'] ?? []) as $asset){
            if(($asset['kind'] ?? 'image') !== 'image'){
                continue;
            }
            $url = $this->util->tomedia($uniacid,(string)($asset['path'] ?? ''));
            if($url !== ''){
                $imageParts[] = [
                    'type' => 'image_url',
                    'image_url' => ['url' => $url],
                ];
            }
        }
        if($imageParts === []){
            $messages[] = ['role' => 'user','content' => (string)$params['prompt']];
        }else{
            $messages[] = [
                'role' => 'user',
                'content' => array_merge(
                    [['type' => 'text','text' => (string)$params['prompt']]],
                    $imageParts
                ),
            ];
        }

        $provider = 'volc';
        if($context['apitype'] === ModalServer::API_TYPE_DEEPSEEK_NATIVE){
            $provider = 'deepseek';
        }
        if(
            $provider === 'deepseek'
            && $imageParts !== []
            && empty(VideoParams::MODEL_CAPABILITIES[$context['version']['modalid']]['vision'])
        ){
            StatusCode::ERR('当前DeepSeek模型不支持图片输入，请使用 deepseek-flash');
        }

        $request = [
            'model' => $context['version']['modalid'],
            'apikey' => $context['apikey'],
            'messages' => $messages,
            'stream' => true,
            'acctype' => $context['acctype'],
        ];
        if($provider === 'deepseek'){
            $request['thinking'] = [
                'type' => !empty($params['thinking']) ? 'enabled' : 'disabled',
            ];
        }elseif(!empty($params['thinking'])){
            $request['thinking'] = ['type' => 'enabled'];
        }

        $task = $this->taskServer->getTaskRow($uniacid,$taskid);
        $adminid = intval($task['adminid'] ?? 0);
        $chatid = intval($params['chatid'] ?? $task['chatid'] ?? 0);
        $workspaceId = intval($params['workspace_id'] ?? $task['workspace_id'] ?? 0);
        $answer = '';
        $reasoning = '';
        $pendingContent = '';
        $pendingReasoning = '';
        $finishReason = null;
        $seq = 0;
        $lastPushAt = microtime(true) - 1;
        $lastPersistAt = microtime(true);
        $persistedLength = 0;

        $flush = function(bool $force=false) use (
            &$answer,
            &$reasoning,
            &$pendingContent,
            &$pendingReasoning,
            &$finishReason,
            &$seq,
            &$lastPushAt,
            &$lastPersistAt,
            &$persistedLength,
            $uniacid,
            $adminid,
            $taskid,
            $chatid,
            $workspaceId
        ): void {
            $now = microtime(true);
            if(
                !$force
                && $pendingContent === ''
                && $pendingReasoning === ''
                && $finishReason === null
            ){
                return;
            }
            if(!$force && $now - $lastPushAt < 0.05){
                return;
            }

            $contentDelta = $pendingContent;
            $reasoningDelta = $pendingReasoning;
            $flushFinishReason = $finishReason;
            $pendingContent = '';
            $pendingReasoning = '';
            $finishReason = null;

            if(
                $contentDelta !== ''
                || $reasoningDelta !== ''
                || $flushFinishReason !== null
            ){
                $seq++;
                $this->sendChatDeltaWs(
                    $uniacid,
                    $adminid,
                    $taskid,
                    $chatid,
                    $workspaceId,
                    $seq,
                    $contentDelta,
                    $reasoningDelta,
                    $flushFinishReason
                );
                $lastPushAt = $now;
            }

            $length = mb_strlen($answer) + mb_strlen($reasoning);
            if(
                $force
                || $now - $lastPersistAt >= 0.5
                || $length - $persistedLength >= 400
            ){
                $this->persistChatDraft(
                    $uniacid,
                    $taskid,
                    $chatid,
                    $answer,
                    $reasoning,
                    $flushFinishReason
                );
                $lastPersistAt = $now;
                $persistedLength = $length;
            }
        };

        try{
            $chatApi = $this->volcChatApi;
            if($provider === 'deepseek'){
                $chatApi = $this->deepSeekChatApi;
            }
            return $this->modalServer->callWithAvailableApiKey(
                $context['modal']['uniacid'],
                $context['modal']['id'],
                function(string $apiKey) use (
                    $chatApi,
                    $request,
                    &$answer,
                    &$reasoning,
                    &$pendingContent,
                    &$pendingReasoning,
                    &$finishReason,
                    $flush
                ): array {
                    $request['apikey'] = $apiKey;
                    return $chatApi->chatStream(
                        $request,
                        function(array $chunk) use (
                            &$answer,
                            &$reasoning,
                            &$pendingContent,
                            &$pendingReasoning,
                            &$finishReason,
                            $flush
                        ): void {
                            foreach($chunk['choices'] ?? [] as $choice){
                                if(!is_array($choice) || intval($choice['index'] ?? 0) !== 0){
                                    continue;
                                }
                                $delta = is_array($choice['delta'] ?? null) ? $choice['delta'] : [];
                                if(isset($delta['content']) && is_string($delta['content'])){
                                    $answer .= $delta['content'];
                                    $pendingContent .= $delta['content'];
                                }
                                if(
                                    isset($delta['reasoning_content'])
                                    && is_string($delta['reasoning_content'])
                                ){
                                    $reasoning .= $delta['reasoning_content'];
                                    $pendingReasoning .= $delta['reasoning_content'];
                                }
                                if(!empty($choice['finish_reason'])){
                                    $finishReason = (string)$choice['finish_reason'];
                                }
                            }
                            $flush();
                        }
                    );
                },
                false // 流式内容可能已推送，失败时只标记 Key，不重放请求
            );
        }finally{
            $flush(true);
        }
    }


    /**
     * 推送聊天回答的增量内容。
     */
    private function sendChatDeltaWs(
        int|string $uniacid,
        int|string $adminid,
        int|string $taskid,
        int $chatid,
        int $workspaceId,
        int $seq,
        string $content,
        string $reasoning,
        ?string $finishReason
    ): void {
        if(empty($adminid)){
            return;
        }

        $delta = [];
        if($content !== ''){
            $delta['content'] = $content;
        }
        if($reasoning !== ''){
            $delta['reasoning_content'] = $reasoning;
        }
        $payload = [
            'task_id' => intval($taskid),
            'chatid' => $chatid,
            'workspace_id' => $workspaceId,
            'product_id' => $this->videoParams::PRODUCT_TYPE_CHAT,
            'seq' => $seq,
            'status' => 'running',
            'delta' => $delta,
        ];
        if($finishReason !== null){
            $payload['finish_reason'] = $finishReason;
        }

        try{
            $fd = $this->wsServer->getFd(intval($uniacid),'admin',intval($adminid));
            if(empty($fd)){
                return;
            }
            $this->wsServer->send($fd,'aiwork.chat.delta',$payload);
        }catch(\Throwable $e){
            // 流式推送失败不能中断模型响应读取
        }
    }


    /**
     * 节流保存流式草稿，刷新页面后可继续显示已生成的内容。
     */
    private function persistChatDraft(
        int|string $uniacid,
        int|string $taskid,
        int $chatid,
        string $answer,
        string $reasoning,
        ?string $finishReason
    ): void {
        if($answer === '' && $reasoning === ''){
            return;
        }

        $message = [
            'role' => 'assistant',
            'content' => $answer,
        ];
        if($reasoning !== ''){
            $message['reasoning_content'] = $reasoning;
        }

        $result = [
            'object' => 'chat.completion',
            'choices' => [[
                'index' => 0,
                'message' => $message,
                'finish_reason' => $finishReason,
            ]],
        ];
        try{
            AiworkChatResult::query()->upsert(
                [[
                    'uniacid' => intval($uniacid),
                    'taskid' => intval($taskid),
                    'chatid' => $chatid,
                    'content' => $answer,
                    'reasoning_content' => $reasoning,
                    'finish_reason' => (string)($finishReason ?? ''),
                    'usage_json' => null,
                    'result_json' => $this->encodeJson($result),
                ]],
                ['taskid'],
                [
                    'uniacid',
                    'chatid',
                    'content',
                    'reasoning_content',
                    'finish_reason',
                    'result_json',
                ]
            );
        }catch(\Throwable $e){
            // 草稿持久化失败不能中断流式输出
        }
    }


    private function submitAudioTask(int|string $uniacid,array $params,int|string $taskid): array
    {
        $context = $this->resolveModelContext($params);
        $references = [];
        $hasAudio = false;
        $hasImage = false;
        foreach(($params['assets'] ?? []) as $asset){
            $url = $this->util->tomedia($uniacid,(string)($asset['path'] ?? ''));
            if($url === ''){
                continue;
            }
            if(($asset['kind'] ?? '') === 'audio'){
                $hasAudio = true;
                $references[] = ['audio_url' => $url];
            }elseif(($asset['kind'] ?? '') === 'image'){
                $hasImage = true;
                $references[] = ['image_url' => $url];
            }
        }
        if($hasAudio && $hasImage){
            StatusCode::ERR('音频参考与图片参考不能同时使用');
        }
        $speakers = array_values(array_unique(array_filter(array_map(
            'trim',
            array_map('strval', is_array($params['speakers'] ?? null) ? $params['speakers'] : [])
        ))));
        if($speakers === [] && trim((string)($params['speaker'] ?? '')) !== ''){
            $speakers[] = trim((string)$params['speaker']);
        }
        if($speakers !== [] && ($hasAudio || $hasImage)){
            StatusCode::ERR('音色ID与参考素材不能同时使用');
        }
        foreach($speakers as $speaker){
            $references[] = ['speaker' => $speaker];
        }

        $audioConfig = is_array($params['audio_config'] ?? null) ? $params['audio_config'] : [];
        $audioConfig['format'] = (string)($params['format'] ?: ($audioConfig['format'] ?? 'mp3'));
        if(!empty($params['sample_rate'])){
            $audioConfig['sample_rate'] = intval($params['sample_rate']);
        }
        foreach(['speech_rate','loudness_rate','pitch_rate'] as $field){
            if(isset($audioConfig[$field])){
                $audioConfig[$field] = intval($audioConfig[$field]);
            }
        }

        $request = [
            'model' => $context['version']['modalid'],
            'apikey' => $context['apikey'],
            'acctype' => $context['acctype'],
            'text_prompt' => (string)$params['prompt'],
            'references' => $references,
            'audio_config' => $audioConfig,
            'enable_subtitle' => !empty($params['enable_subtitle']),
            'request_id' => 'aiwork-'.intval($taskid).'-'.bin2hex(random_bytes(8)),
        ];
        if(!empty($params['watermark']) && is_array($params['watermark'])){
            $request['watermark'] = $params['watermark'];
        }
        return $this->modalServer->callWithAvailableApiKey(
            $context['modal']['uniacid'],
            $context['modal']['id'],
            fn(string $apiKey): array => $this->volcAudioApi->generate(
                array_replace($request, ['apikey' => $apiKey])
            )
        );
    }

    /**
     * 提交语音合成任务
     */
    private function submitSpeechTask(int|string $uniacid,array $params,int|string $taskid): array
    {
        $context = $this->resolveModelContext($params);
        $speaker = trim((string)($params['speaker'] ?? ''));
        if($speaker === ''){
            StatusCode::ERR('请填写语音合成音色ID');
        }

        $audioConfig = is_array($params['audio_config'] ?? null) ? $params['audio_config'] : [];
        $request = [
            'model' => $context['version']['modalid'],
            'resource_id' => $context['version']['modalid'],
            'acctype' => $context['acctype'],
            'apikey' => $context['apikey'],
            'request_id' => 'aiwork-'.intval($taskid).'-'.bin2hex(random_bytes(8)),
            'text' => (string)$params['prompt'],
            'speaker' => $speaker,
            'speech_tone' => trim((string)($params['speech_tone'] ?? '')),
            'speech_tone_custom' => trim((string)($params['speech_tone_custom'] ?? '')),
            'format' => (string)($params['format'] ?: ($audioConfig['format'] ?? 'mp3')),
            'sample_rate' => intval($params['sample_rate'] ?? ($audioConfig['sample_rate'] ?? 24000)),
            'speech_rate' => intval($audioConfig['speech_rate'] ?? 0),
            'loudness_rate' => intval($audioConfig['loudness_rate'] ?? 0),
            'pitch_rate' => intval($audioConfig['pitch_rate'] ?? 0),
            'enable_subtitle' => !empty($params['enable_subtitle']),
            'watermark' => is_array($params['watermark'] ?? null) ? $params['watermark'] : [],
        ];
        if(!empty($params['additions']) && is_array($params['additions'])){
            $request['additions'] = $params['additions'];
        }
        if(!empty($params['mix_speaker']) && is_array($params['mix_speaker'])){
            $request['mix_speaker'] = $params['mix_speaker'];
        }
        return $this->modalServer->callWithAvailableApiKey(
            $context['modal']['uniacid'],
            $context['modal']['id'],
            fn(string $apiKey): array => $this->volcSpeechApi->generate(
                array_replace($request, ['apikey' => $apiKey])
            )
        );
    }


    private function startVideoTask(int|string $uniacid,int|string $taskid,array $params): array
    {

        $context = $this->resolveModelContext($params);
        $images = [];
        $videos = [];
        $audios = [];
        foreach(($params['assets'] ?? []) as $asset){
            $url = $this->util->tomedia($uniacid,(string)($asset['path'] ?? ''));
            if($url === ''){
                continue;
            }
            if(($asset['kind'] ?? '') === 'video'){
                $videos[] = $url;
            }elseif(($asset['kind'] ?? '') === 'audio'){
                $audios[] = $url;
            }else{
                $images[] = $url;
            }
        }

        $result = $this->modalServer->callWithAvailableApiKey(
            $context['modal']['uniacid'],
            $context['modal']['id'],
            fn(string $apiKey): array => $this->volcVideoApi->createTask([
                'model' => $context['version']['modalid'],
                'apikey' => $apiKey,
                'prompt' => (string)$params['prompt'],
                'acctype' => $context['acctype'],
                'images' => $images,
                'videos' => $videos,
                'audios' => $audios,
                'first_frame' => !empty($params['first_frame'])
                    ? $this->util->tomedia($uniacid,(string)$params['first_frame'])
                    : null,
                'last_frame' => !empty($params['last_frame'])
                    ? $this->util->tomedia($uniacid,(string)$params['last_frame'])
                    : null,
                'resolution' => (string)($params['resolution'] ?? ''),
                'ratio' => (string)($params['ratio'] ?? ''),
                'duration' => intval($params['duration'] ?? 0),
                'generate_audio' => ($params['voice'] ?? '') === 'on',
                'output_format' => (string)($params['format'] ?? 'mp4'),
            ])
        );
        $providerTaskId = (string)($result['id'] ?? '');
        AiworkTask::where('id',intval($taskid))
            ->where('uniacid',intval($uniacid))
            ->update([
                'provider_task_id' => $providerTaskId,
                'poll_attempts' => 0,
                'next_poll_at' => date('Y-m-d H:i:s',time() + 8),
                'progress' => 20,
                'result' => $this->encodeJson($result),
            ]);
        $taskRow = $this->taskServer->getTaskRow($uniacid,$taskid);
        $task = $this->taskServer->serializeTask($taskRow);
        $this->sendTaskWs($uniacid,$taskRow['adminid'] ?? 0,'running',$task);
        return $task;
    }


    public function pollVideoTasks(int $limit=10): int
    {
        $tasks = AiworkTask::where('product_id',$this->videoParams::PRODUCT_TYPE_VIDEO)
            ->where('status','running')
            ->whereNotNull('provider_task_id')
            ->where('provider_task_id','<>','')
            ->where(function($query){
                $query->whereNull('next_poll_at')->orWhere('next_poll_at','<=',date('Y-m-d H:i:s'));
            })
            ->orderBy('id','asc')
            ->limit($limit)
            ->get()
            ->toArray();
        foreach($tasks as $task){
            try{
                $this->pollVideoTask(intval($task['uniacid']),intval($task['id']));
            }catch(\Throwable $e){
                $attempts = intval($task['poll_attempts'] ?? 0) + 1;
                if($attempts >= 5){
                    $this->failTask(
                        intval($task['uniacid']),
                        intval($task['id']),
                        '视频状态查询失败：'.$e->getMessage(),
                        $task['adminid'] ?? 0
                    );
                }else{
                    AiworkTask::where('id',intval($task['id']))
                        ->where('uniacid',intval($task['uniacid']))
                        ->update([
                        'poll_attempts' => $attempts,
                        'next_poll_at' => date('Y-m-d H:i:s',time() + 30),
                    ]);
                }
            }
        }
        return count($tasks);
    }

    /**
     * 将运行超时的任务统一标记为异常失败，供定时任务调用。
     */
    public function markAbnormalRunningTasks(int $timeoutSeconds=1800): int
    {
        $timeoutSeconds = max(60,$timeoutSeconds);
        $cutoff = date('Y-m-d H:i:s',time() - $timeoutSeconds);
        $now = date('Y-m-d H:i:s');
        $minutes = intdiv($timeoutSeconds,60);
        $message = "任务运行超过{$minutes}分钟未返回结果，已标记为异常任务";
        $tasks = AiworkTask::where('status','running')
            ->where(function($query) use($cutoff){
                $query->where('started_at','<=',$cutoff)
                    ->orWhere(function($query) use($cutoff){
                        $query->whereNull('started_at')
                            ->where('created_at','<=',$cutoff);
                    });
            })
            ->orderBy('id','asc')
            ->get()
            ->toArray();

        $affected = 0;
        foreach($tasks as $task){
            $updated = AiworkTask::where('id',intval($task['id']))
                ->where('uniacid',intval($task['uniacid']))
                ->where('status','running')
                ->update([
                    'status' => 'failed',
                    'is_abnormal' => 1,
                    'error' => $message,
                    'next_poll_at' => null,
                    'finished_at' => $now,
                    'deduct_status' => BillingServer::NONE,
                ]);
            if(empty($updated)){
                continue;
            }

            $affected++;
            try{
                $serialized = $this->taskServer->serializeTask(
                    $this->taskServer->getTaskRow(intval($task['uniacid']),intval($task['id']))
                );
                $this->sendTaskWs(
                    intval($task['uniacid']),
                    intval($task['adminid'] ?? 0),
                    'failed',
                    $serialized
                );
            }catch(\Throwable $e){
                try{
                    $this->runlogServer->addLog(6,[
                        'uniacid' => intval($task['uniacid']),
                        'name' => 'AI任务异常状态通知',
                        'msg' => $e->getMessage(),
                        'content' => $e->getMessage(),
                    ]);
                }catch(\Throwable $ignored){
                    // 通知失败不能影响其他超时任务继续处理
                }
            }
        }

        return $affected;
    }


    public function pollVideoTask(int|string $uniacid,int|string $taskid): void
    {
        $task = $this->taskServer->getTaskRow($uniacid,$taskid);
        if(($task['status'] ?? '') !== 'running'){
            return;
        }
        $startedAt = strtotime((string)($task['started_at'] ?? $task['created_at'] ?? 'now'));
        if($startedAt > 0 && time() - $startedAt > 1800){
            $this->failTask($uniacid,$taskid,'视频生成超时，请稍后重试',$task['adminid'] ?? 0,true);
            return;
        }

        $params = $this->decodeJson($task['params'] ?? '');
        $context = $this->resolveModelContext($params);
        $result = $this->modalServer->callWithAvailableApiKey(
            $context['modal']['uniacid'],
            $context['modal']['id'],
            fn(string $apiKey): array => $this->volcVideoApi->getTask([
                'apikey' => $apiKey,
                'taskid' => (string)($task['provider_task_id'] ?? ''),
            ])
        );
        $status = strtolower((string)($result['status'] ?? ''));
        if(in_array($status,['succeeded','success','completed','done'],true)){
            $this->completeTask($uniacid,$taskid,$result);
            return;
        }
        if(in_array($status,['failed','error','cancelled'],true)){
            $message = (string)($result['error']['message'] ?? $result['message'] ?? '视频生成失败');
            $this->failTask($uniacid,$taskid,$message,$task['adminid'] ?? 0);
            return;
        }

        $attempts = intval($task['poll_attempts'] ?? 0) + 1;
        $delay = min(60,max(8,$attempts * 5));
        AiworkTask::where('id',intval($taskid))
            ->where('uniacid',intval($uniacid))
            ->update([
                'poll_attempts' => $attempts,
                'next_poll_at' => date('Y-m-d H:i:s',time() + $delay),
                'progress' => $status === 'queued' ? 20 : 55,
                'result' => $this->encodeJson($result),
            ]);
        $serialized = $this->taskServer->serializeTask(
            $this->taskServer->getTaskRow($uniacid,$taskid)
        );
        
        $this->sendTaskWs($uniacid,$task['adminid'] ?? 0,'running',$serialized);
    }


    /**
     * 将排队任务原子切换为运行中，防止同一任务重复执行
     */
    public function beginTask(int|string $uniacid,int|string $taskid): bool
    {
        $affected = AiworkTask::where('id',intval($taskid))->where('uniacid',intval($uniacid))
            ->where('status','queued')
            ->update([
                'status' => 'running',
                'progress' => 10,
                'started_at' => date('Y-m-d H:i:s'),
                'error' => null,
                'is_abnormal' => 0,
            ]);
        return !empty($affected);
    }

    /**
     * 复用原任务记录重新处理，不创建新的任务编号。
     */
    public function retryTask(
        int|string $uniacid,
        int|string $adminid,
        int|string $taskid
    ): array {
        $task = $this->taskServer->getTaskRow($uniacid, $taskid);
        if(
            !empty($adminid)
            && intval($task['adminid'] ?? 0) !== intval($adminid)
        ){
            StatusCode::ERR('无权重试该任务');
        }
        if((string)($task['status'] ?? '') !== 'failed'){
            StatusCode::ERR('仅失败任务可以重试');
        }
        $params = $this->decodeJson($task['params'] ?? '');
        $this->checkParams($uniacid,$params,$adminid);

        $affected = AiworkTask::where('id',intval($taskid))
            ->where('uniacid',intval($uniacid))
            ->where('status','failed')
            ->update([
                'status' => 'queued',
                'progress' => 0,
                'error' => null,
                'result' => null,
                'provider_task_id' => null,
                'poll_attempts' => 0,
                'next_poll_at' => null,
                'started_at' => null,
                'finished_at' => null,
                'is_abnormal' => 0,
                'deduct_status' => BillingServer::initialDeductStatus(),
                'consume_money' => 0,
                'consume_jifen' => 0,
            ]);
        if(empty($affected)){
            StatusCode::ERR('任务状态已变化，无法重试');
        }
        AiworkChatResult::where('uniacid',intval($uniacid))
            ->where('taskid',intval($taskid))
            ->delete();

        $queued = $this->taskServer->serializeTask(
            $this->taskServer->getTaskRow($uniacid, $taskid)
        );
        $this->sendTaskWs(
            $uniacid,
            intval($task['adminid'] ?? $adminid),
            'queued',
            $queued
        );

        try{
            $this->aiworkJob->runTask($uniacid, $adminid, $taskid);
        }catch(\Throwable $e){
            $this->failTask(
                $uniacid,
                $taskid,
                '任务重新投递失败：'.$e->getMessage(),
                $adminid
            );
            StatusCode::ERR('任务重新提交失败，请稍后重试');
        }

        return $queued;
    }



    /**
     * 通用任务成功完成入口
     */
    public function completeTask(
        int|string $uniacid,
        int|string $taskid,
        array $result
    ): array {
        $task = $this->taskServer->getTaskRow($uniacid,$taskid);
        $taskParams = $this->decodeJson($task['params'] ?? '');
        $isImageStylePreview = !empty($taskParams['image_style_preview']);

        if(in_array($task['status'],['done','failed'],true)){
            $this->notifyProjectMediaTask($uniacid,$task);
            return $this->taskServer->serializeTask($task);
        }
        $remoteAssets = [];
        $chatResultData = null;
        $assetIds = [];
        $token_in = 0;
        $token_out = 0;
        $images_in = 0;
        $images_out = 0;
        if($task['product_id'] == $this->videoParams::PRODUCT_TYPE_IMAGE){
            $images = $result['data'] ?? [];
            foreach($images as $image){
                if(empty($image['url'])){
                    continue;
                }
                $remoteAssets[] = [
                    'url' => $image['url'],
                    'size' => $image['size'] ?? '',
                    'type' => $this->videoParams::PRODUCT_TYPE_IMAGE,
                    'format' => $image['output_format'] ?? '',
                ];
            }

            $token_out = $result['usage']['output_tokens'] ?? 0;
            $images_out = $result['generated_images'] ?? 0;
            $images_in = $result['usage']['input_images'] ?? 0;

        }elseif($task['product_id'] == $this->videoParams::PRODUCT_TYPE_CHAT){
            $token_in = $result['usage']['prompt_tokens'] ?? 0;
            $token_out = $result['usage']['completion_tokens'] ?? 0;
            $message = is_array($result['choices'][0]['message'] ?? null)
                ? $result['choices'][0]['message']
                : [];
            $chatResultData = [
                'uniacid' => intval($uniacid),
                'taskid' => intval($taskid),
                'chatid' => intval($task['chatid'] ?? 0),
                'content' => (string)($message['content'] ?? ''),
                'reasoning_content' => (string)($message['reasoning_content'] ?? ''),
                'finish_reason' => (string)($result['choices'][0]['finish_reason'] ?? ''),
                'usage_json' => is_array($result['usage'] ?? null)
                    ? $this->encodeJson($result['usage'])
                    : null,
                'result_json' => $this->encodeJson($result),
            ];
        }elseif($task['product_id'] == $this->videoParams::PRODUCT_TYPE_VIDEO){
            $videoUrl = (string)(
                $result['content']['video_url']
                ?? $result['video_url']
                ?? $result['output']['video_url']
                ?? ''
            );
            if($videoUrl !== ''){
                $remoteAssets[] = [
                    'url' => $videoUrl,
                    'size' => (string)($result['resolution'] ?? ''),
                    'type' => $this->videoParams::PRODUCT_TYPE_VIDEO,
                    'format' => (string)($result['output_format'] ?? 'mp4'),
                ];
            }
        }elseif(in_array($task['product_id'],[
            $this->videoParams::PRODUCT_TYPE_AUDIO,
            $this->videoParams::PRODUCT_TYPE_SPEECH,
        ],true)){
            $audioUrl = (string)($result['url'] ?? $result['audio_url'] ?? '');
            $format = (string)(
                $result['audio_config']['format']
                ?? $taskParams['audio_config']['format']
                ?? $taskParams['format']
                ?? 'mp3'
            );
            $duration = (string)($result['duration'] ?? $result['original_duration'] ?? '');
            if($audioUrl !== ''){
                $remoteAssets[] = [
                    'url' => $audioUrl,
                    'size' => $duration,
                    'type' => $this->videoParams::PRODUCT_TYPE_AUDIO,
                    'format' => $format,
                ];
            }elseif(!empty($result['audio'])){
                $binary = base64_decode((string)$result['audio'],true);
                if($binary === false){
                    StatusCode::ERR('音频生成返回的Base64数据不正确');
                }
                $assetIds[] = $this->assetServer->storeBinaryResult(
                    intval($uniacid),
                    intval($taskid),
                    $this->videoParams::PRODUCT_TYPE_AUDIO,
                    $format,
                    $binary,
                    $duration
                );
            }
        }

        Db::transaction(function () use (
            $remoteAssets,
            $uniacid,
            $taskid,
            $chatResultData,
            $token_in,
            $token_out,
            $images_in,
            $images_out,
            &$assetIds
        ): void {
            if($remoteAssets !== []){
                $assetIds = array_merge(
                    $assetIds,
                    $this->assetServer->createAssets(
                        intval($uniacid),
                        intval($taskid),
                        $remoteAssets
                    )
                );
            }
            if($chatResultData !== null){
                AiworkChatResult::query()->upsert(
                    [$chatResultData],
                    ['taskid'],
                    [
                        'uniacid',
                        'chatid',
                        'content',
                        'reasoning_content',
                        'finish_reason',
                        'usage_json',
                        'result_json',
                    ]
                );
            }

            AiworkTask::where('id',intval($taskid))
                ->where('uniacid',intval($uniacid))
                ->update([
                    'status' => 'done',
                    'progress' => 100,
                    'result' => null,
                    'error' => null,
                    'next_poll_at' => null,
                    'token_in' => $token_in,
                    'token_out' => $token_out,
                    'images_in' => $images_in,
                    'images_out' => $images_out,
                    'finished_at' => date('Y-m-d H:i:s'),
                    'is_abnormal' => 0,
                ]);
        }, 3);


        foreach ($assetIds as $assetId) {
            try {
                //$this->assetServer->sync(intval($assetId));

                if($isImageStylePreview){
                    $this->imageStyleServer->updatePreviewPath(
                        intval($taskParams['image_style_id'] ?? 0),
                        intval($assetId)
                    );
                }
            } catch (\Throwable $e) {
                // 转存失败时保留任务结果，后台仍可手动上传风格图。
            }
        }

        $this->billingServer->settleTask(
            $uniacid,
            $taskid,
            $taskParams,
            $result
        );
        if($isImageStylePreview){
            return [];
        }

        $serialized = $this->taskServer->serializeTask(
            $this->taskServer->getTaskRow($uniacid,$taskid)
        );
        $this->notifyProjectMediaTask($uniacid,$task);
        $this->sendTaskWs($uniacid,$task['adminid'] ?? 0,'done',$serialized);

        //LogServer::write($uniacid);
        //LogServer::write($task['adminid'] ?? 0);
        //LogServer::write($serialized);

        $this->chatServer->touchChat($uniacid,$task['chatid'] ?? 0);
        return $serialized;
    }


    /**
     * 通用任务失败入口，图片、视频、对话等任务均可复用
     */
    public function failTask(
        int|string $uniacid,
        int|string $taskid,
        string $message,
        int|string|null $adminid=null,
        bool $abnormal=false
    ): void {
        $task = AiworkTask::where('id',intval($taskid))
            ->where('uniacid',intval($uniacid))
            ->first();
        if(empty($task['id']) || in_array($task['status'],['done','failed'],true)){
            if (!empty($task['id'])) {
                $this->notifyProjectMediaTask($uniacid,$task->toArray());
            }
            return;
        }

        $message = mb_substr(trim($message),0,2000);
        AiworkTask::where('id',intval($taskid))
            ->where('uniacid',intval($uniacid))
            ->update([
                'status' => 'failed',
                'error' => $message,
                'next_poll_at' => null,
                'finished_at' => date('Y-m-d H:i:s'),
                'is_abnormal' => $abnormal ? 1 : 0,
                'deduct_status' => BillingServer::NONE,
            ]);

        $serialized = $this->taskServer->serializeTask(
            $this->taskServer->getTaskRow($uniacid,$taskid)
        );
        $this->notifyProjectMediaTask($uniacid,$task->toArray());
        $this->sendTaskWs(
            $uniacid,
            $task['adminid'] ?? $adminid ?? 0,
            'failed',
            $serialized
        );

        $typeLabel = $this->getTaskTypeLabel($serialized);
        try{
            $this->runlogServer->addLog(6,[
                'uniacid' => $uniacid,
                'name' => $typeLabel,
                'msg' => $message,
                'content' => $message,
            ]);
        }catch(\Throwable $e){
            // 日志失败不能覆盖任务本身的失败状态
        }
    }

    private function notifyProjectMediaTask(int|string $uniacid, array $task): void
    {
        $taskParams = $this->decodeJson($task['params'] ?? '');
        $projectDispatchTaskId = intval($task['project_dispatch_task_id'] ?? 0);
        if ($projectDispatchTaskId <= 0) {
            $projectDispatchTaskId = intval(
                $taskParams['project_dispatch_task_id'] ?? 0
            );
        }
        $projectId = intval(
            $task['project_id'] ?? ($taskParams['project_id'] ?? 0)
        );
        if ($projectDispatchTaskId <= 0 && $projectId <= 0) {
            return;
        }
        LogServer::write(json_encode([
            'event' => 'project_media_sync_start',
            'aiwork_task_id' => intval($task['id'] ?? 0),
            'project_dispatch_task_id' => $projectDispatchTaskId,
            'project_id' => $projectId,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
        try {
            // completeTask/failTask 本身已运行在异步 Job 中，这里直接同步一次项目节点，
            // 避免再次入队后受消费者启动状态和队列积压影响。
            $this->projectMediaSyncJob->syncNow(
                intval($uniacid),
                intval($task['id'] ?? 0),
                $projectId
            );
        } catch (\Throwable $e) {
            LogServer::write(json_encode([
                'event' => 'project_media_sync_immediate_failed',
                'aiwork_task_id' => intval($task['id'] ?? 0),
                'project_dispatch_task_id' => $projectDispatchTaskId,
                'project_id' => $projectId,
                'error' => mb_substr($e->getMessage(), 0, 500),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
        }
    }

    /**
     * 兼容旧调用，实际复用通用任务失败逻辑
     */
    public function failImageTask(
        int|string $uniacid,
        int|string $taskid,
        string $message,
        int|string|null $adminid=null
    ): void {
        $this->failTask($uniacid,$taskid,$message,$adminid);
    }


    /**
     * 调用火山图片生成接口
     */
    private function subImageTask(int|string $uniacid,array $params): array
    {
        $modal = $this->modalServer->get($params['modal_id'] ?? 0);
        $version = array_find($modal['versions'] ?? [],function($v) use ($params){
            return $v['id'] == ($params['version_id'] ?? 0);
        });
        if(empty($version['modalid'])){
            StatusCode::ERR('模型版本号不存在');
        }


        $width = !empty($params['image_width']) ? intval($params['image_width']) : 0;
        $height = !empty($params['image_height']) ? intval($params['image_height']) : 0;
        $size = $params['ratio'] == 'adaptive'
            ? $params['resolution']
            : $width.'x'.$height;

        $images = [];
        foreach($params['assets'] ?? [] as $asset){
            $images[] = $this->util->tomedia($uniacid,$asset['path']);
        }

        $prompt = (string)($params['prompt'] ?? '');

        // 使用风格
        if(in_array($params['pagetype'],['single','batch','canvas'])){
            $prompt = $this->imageStyleServer->applyStyle(
                $prompt,
                intval($params['style_id'] ?? 0),
                $params['mode'] ?? ''
            );
        }

        if($params['count'] > 1){
            $prompt .= '，生成'.$params['count'].'张图片';
        }
        
        $gendata = [
            'images' => $images,
            'prompt' => $prompt,
            'acctype' => $modal['acctype'] ?? 'normal',
            'model' => $version['modalid'],
            'layer_decomposition' => ($params['mode'] ?? '') == 'splitimg',
            'output_format' => 'png',
            'size' => $size,
            'stream' => false,
            'watermark' => false,
        ];
        if($params['count'] > 1){
            $gendata['sequential_image_generation'] = $params['count'] > 1 ? 'auto' : 'disabled';
        }
        return $this->modalServer->callWithAvailableApiKey(
            $modal['uniacid'],
            $modal['id'],
            fn(string $apiKey): array => $this->volcImageApi->generate(
                array_replace($gendata, ['apikey' => $apiKey])
            )
        );
    }



    /**
     * 通用任务状态 WebSocket 推送
     */
    public function sendTaskWs(int|string $uniacid,int|string $adminid,string $status,array $task): void
    {
        if(empty($adminid)){
            return;
        }

        $typeLabel = $this->getTaskTypeLabel($task);
        $content = match($status){
            'done' => $typeLabel.'完成',
            'failed' => $typeLabel.'失败'.(!empty($task['error']) ? '：'.$task['error'] : ''),
            'running' => $typeLabel.'处理中',
            'queued' => $typeLabel.'已排队',
            default => $typeLabel.'状态已更新',
        };
        $statuscode = match($status){
            'done' => 'success',
            'failed' => 'error',
            'running' => 'success',
            'queued' => 'success',
            default => 'info',
        };

        try{
            $fd = $this->wsServer->getFd(intval($uniacid),'admin',intval($adminid));
            if(empty($fd)){
                return;
            }
            $this->wsServer->send($fd,'aiwork.task',[
                'task_id' => $task['id'],
                'status' => $status,
                'product_id' => $task['product_id'] ?? '',
                'chatid' => intval($task['chatid'] ?? 0),
                'title' => $typeLabel,
                'content' => mb_substr($content,0,240),
                'notice' => 'disabled',
                'statuscode' => $statuscode,
                'task' => $task,
            ]);
        }catch(\Throwable $e){
            // WS 不在线或发送失败时，任务仍可通过 /tasks 查询
        }
    }

    /**
     * 根据任务类型生成通用通知文案
     */
    private function getTaskTypeLabel(array $task): string
    {
        $productId = (string)($task['product_id'] ?? '');
        if($productId === ''){
            $productId = (string)($task['params']['product_id'] ?? '');
        }

        return match($productId){
            VideoParams::PRODUCT_TYPE_IMAGE => '生图任务',
            VideoParams::PRODUCT_TYPE_VIDEO => '视频任务',
            VideoParams::PRODUCT_TYPE_AUDIO => '音频任务',
            VideoParams::PRODUCT_TYPE_SPEECH => '语音合成任务',
            VideoParams::PRODUCT_TYPE_CHAT => '对话任务',
            default => 'AI任务',
        };
    }


    private function encodeJson(array $data): string
    {
        $json = json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        if($json === false){
            StatusCode::ERR('任务数据编码失败');
        }
        return $json;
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


    public function checkParams(
        int|string $uniacid,
        array $params,
        int|string $adminid=0,
        bool $allowBatchChat=false
    ): void
    {
        if(!empty($uniacid)){
            if(empty($params['workspace_id'])){
                StatusCode::ERR('workspace_id参数不正确');
            }
            $space = $this->workspaceServer->get($uniacid,$params['workspace_id']);
            if(empty($space)){
                StatusCode::ERR('工作空间不存在');
            }
        }

        if(!empty($params['pagetype']) && $params['pagetype'] === 'canvas'){
            if(empty($params['chatid'])){
                StatusCode::ERR('画布任务必须指定对话');
            }
        }
        if(!empty($params['pagetype']) && $params['pagetype'] === 'project'){
            if(empty($params['project_id'])){
                StatusCode::ERR('项目任务必须指定项目');
            }
        }

        if(!empty($params['chatid'])){
            $chat = $this->chatServer->getChat($uniacid,$params['chatid']);
            if(intval($chat['workspace_id'] ?? 0) !== intval($params['workspace_id'])){
                StatusCode::ERR('对话不属于当前工作空间');
            }
            if(!empty($adminid) && intval($chat['adminid'] ?? 0) !== intval($adminid)){
                StatusCode::ERR('无权访问该对话');
            }
            $chatProductType = (string)($chat['product_type'] ?? 'chat');
            var_dump($chatProductType);
            if($chatProductType === VideoParams::PRODUCT_TYPE_BATCH){
                if(!$allowBatchChat){
                    StatusCode::ERR('批量任务对话不能用于单任务');
                }
            }elseif($params['pagetype'] == 'canvas' && $chat['product_type'] !== VideoParams::PRODUCT_TYPE_CANVAS){
                StatusCode::ERR('对话不属于画布产品类型');
            }elseif(
                in_array($chatProductType,[VideoParams::PRODUCT_TYPE_IMAGE,VideoParams::PRODUCT_TYPE_VIDEO,VideoParams::PRODUCT_TYPE_AUDIO,VideoParams::PRODUCT_TYPE_SPEECH])
                && $chatProductType !== (string)$params['product_id']
            ){
                StatusCode::ERR('对话不属于当前产品类型');
            }

        }
        
        if(empty($params['modal_id'])){
            StatusCode::ERR('modal_id参数不正确');
        }
        $modal = $this->modalServer->get($params['modal_id']);
        if(empty($modal)){
            StatusCode::ERR('模型不存在');
        }
        if(empty($modal['versions'])){
            StatusCode::ERR('模型无版本数据');
        }
        
        if(empty($params['version_id'])){
            StatusCode::ERR('版本不正确');
        }
        $version = array_find($modal['versions'],function($v) use ($params){
            return $v['id'] == $params['version_id'];
        });
        if(empty($version)){
            StatusCode::ERR('版本不存在');
        }
        
        if(empty($params['product_id'])){
            StatusCode::ERR('产品类型product_id参数不正确');
        }
        if(!in_array($params['product_id'], $this->videoParams::PRODUCT_TYPE)){
            StatusCode::ERR('产品类型不在可使用的范围内容');
        }
        if($modal['type'] != $params['product_id']){
            StatusCode::ERR('模型类型与产品类型不匹配');
        }

        if(in_array($params['product_id'],[VideoParams::PRODUCT_TYPE_IMAGE,VideoParams::PRODUCT_TYPE_VIDEO,VideoParams::PRODUCT_TYPE_AUDIO,VideoParams::PRODUCT_TYPE_SPEECH])){
            $this->storageUsageServer->assertMediaSubmissionAllowed($uniacid);
        }
        
        if(empty($params['prompt'])){
            StatusCode::ERR('请先填写任务描述文字内容');
        }
        
        if(empty($version['modalid'])){
            StatusCode::ERR('模型版本号不存在');
        }

        $useparams = $this->videoParams::getAvailableOptions($version['modalid'],$params['product_id']);

        if(!empty($params['assets'])){
            if(!is_array($params['assets'])){
                StatusCode::ERR('素材参数不正确');
            }
            foreach($params['assets'] as $asset){
                if(!is_array($asset) || !isset($asset['path'])){
                    StatusCode::ERR('素材参数格式不正确');
                }
                if($params['product_id'] == $this->videoParams::PRODUCT_TYPE_IMAGE
                    && ($asset['kind'] ?? '') !== 'image'){
                    StatusCode::ERR('图片生成仅支持图片素材');
                }
                if($params['product_id'] == $this->videoParams::PRODUCT_TYPE_CHAT
                    && ($asset['kind'] ?? '') !== 'image'){
                    StatusCode::ERR('文图对话仅支持图片素材');
                }
            }
        }

        $count = max(1,intval($params['count'] ?? 1));
        if($count < 1 || $count > 10){
            StatusCode::ERR('数量参数不在可使用范围内');
        }

        if($params['product_id'] == $this->videoParams::PRODUCT_TYPE_IMAGE){
            $resolution_list = array_column($useparams['resolution'],'value');
            if(empty($params['resolution']) || !in_array($params['resolution'], $resolution_list)){
                StatusCode::ERR('resolution参数不在可使用范围内');
            }
            $modelist = array_column($this->videoParams::IMAGE_MODE,'value');
            if(!in_array($params['mode'], $modelist)){
                StatusCode::ERR('mode参数不在可使用范围内');
            }
            if($params['mode'] == 'splitimg' && empty($params['assets'])){
                StatusCode::ERR('分离图层必须传入一张图片');
            }
            if($params['mode'] == 'splitimg' && count($params['assets']) > 1){
                StatusCode::ERR('分离图层仅支持传入一张图片');
            }
            if($params['mode'] == 'splitimg' && $params['ratio'] != 'adaptive'){
                StatusCode::ERR('分离图层必须使用智能比例');
            }
            $styleId = intval($params['style_id'] ?? 0);
            if($styleId > 0 && !$this->imageStyleServer->hasStyle($styleId)){
                StatusCode::ERR('图片风格参数不正确');
            }
            if($params['mode'] == 'splitimg' && $styleId > 0){
                StatusCode::ERR('分离图层不支持图片风格参数');
            }

            // 文字多少只是建议，不做强制要求
            /*if(mb_strlen($params['prompt']) > 300){
                StatusCode::ERR('描述文字不能超过300个文字');
            }*/

            if(empty($params['ratio'])){
                StatusCode::ERR('ratio参数不正确');
            }
            if($params['ratio'] != 'adaptive'){
                if(empty($params['image_width']) || empty($params['image_height'])){
                    StatusCode::ERR('图片宽高参数不正确');
                }
                
                $image_width = intval($params['image_width']);
                $image_height = intval($params['image_height']);
                if($image_width < 300 || $image_width > 10000 || $image_height < 300 || $image_height > 10000){
                    StatusCode::ERR('图片宽高参数不在可使用范围内');
                }
                if($image_width * $image_height < 921600){
                    StatusCode::ERR('图片宽高不符合要求，宽高的乘积不能小于921600');
                }
                if($image_width * $image_height > 4624220){
                    StatusCode::ERR('图片宽高不符合要求，宽高的乘积不能大于4624220');
                }
            }

        }elseif($params['product_id'] == $this->videoParams::PRODUCT_TYPE_VIDEO){
            $resolution_list = array_column($useparams['resolution'],'value');
            if(empty($params['resolution']) || !in_array($params['resolution'], $resolution_list)){
                StatusCode::ERR('resolution参数不在可使用范围内');
            }
            if(empty($params['ratio'])){
                StatusCode::ERR('ratio参数不正确');
            }
            if(empty($params['duration'])){
                StatusCode::ERR('duration参数不正确');
            }

        }elseif($params['product_id'] == $this->videoParams::PRODUCT_TYPE_AUDIO){
            $formatList = array_column($this->videoParams::AUDIO_FORMAT,'value');
            if(empty($params['format']) || !in_array($params['format'],$formatList,true)){
                StatusCode::ERR('音频格式参数不正确');
            }
            $sampleRates = array_map('intval',array_column($this->videoParams::AUDIO_SAMPLE_RATE,'value'));
            $sampleRate = intval($params['sample_rate'] ?? 0);
            if(!empty($sampleRate) && !in_array($sampleRate,$sampleRates,true)){
                StatusCode::ERR('音频采样率参数不正确');
            }
            $audioCount = 0;
            $imageCount = 0;
            foreach(($params['assets'] ?? []) as $asset){
                if(($asset['kind'] ?? '') === 'audio'){
                    ++$audioCount;
                }elseif(($asset['kind'] ?? '') === 'image'){
                    ++$imageCount;
                }
            }
            if($audioCount > 3){
                StatusCode::ERR('最多上传3条参考音频');
            }
            if($imageCount > 1){
                StatusCode::ERR('最多上传1张参考图片');
            }
            if($audioCount > 0 && $imageCount > 0){
                StatusCode::ERR('音频参考与图片参考不能同时使用');
            }
            if(($audioCount > 0 || $imageCount > 0) && (!empty($params['speaker']) || !empty($params['speakers']))){
                StatusCode::ERR('音色ID与参考素材不能同时使用');
            }
        }elseif($params['product_id'] == $this->videoParams::PRODUCT_TYPE_SPEECH){
            if(!empty($params['assets'])){
                StatusCode::ERR('语音合成不支持上传参考素材');
            }
            if(empty($params['speaker'])){
                StatusCode::ERR('请填写语音合成音色ID');
            }
            $formatList = array_column($this->videoParams::SPEECH_FORMAT,'value');
            if(empty($params['format']) || !in_array($params['format'],$formatList,true)){
                StatusCode::ERR('语音合成格式参数不正确');
            }
            $sampleRates = array_map('intval',array_column($this->videoParams::SPEECH_SAMPLE_RATE,'value'));
            if(!in_array(intval($params['sample_rate'] ?? 0),$sampleRates,true)){
                StatusCode::ERR('语音合成采样率参数不正确');
            }
            $speechTone = trim((string)($params['speech_tone'] ?? ''));
            $speechToneCustom = trim((string)($params['speech_tone_custom'] ?? ''));
            $speechToneInstruction = null;
            if($speechTone !== ''){
                $speechToneInstruction = $this->videoParams::getSpeechToneInstruction($speechTone);
                if($speechToneInstruction === null){
                    StatusCode::ERR('语音情绪语气参数不正确');
                }
            }
            if((
                ($speechToneInstruction !== null && $speechToneInstruction !== '')
                || $speechToneCustom !== ''
            ) && empty($useparams['speech_tone'])){
                StatusCode::ERR('当前语音模型不支持情绪语气控制');
            }
            if(mb_strlen($speechToneCustom) > 120){
                StatusCode::ERR('自定义情绪语气不能超过120个字符');
            }
            $audioConfig = is_array($params['audio_config'] ?? null) ? $params['audio_config'] : [];
            foreach([
                'speech_rate' => [-50, 100],
                'loudness_rate' => [-50, 100],
                'pitch_rate' => [-12, 12],
            ] as $field => [$min, $max]){
                $value = intval($audioConfig[$field] ?? 0);
                if($value < $min || $value > $max){
                    StatusCode::ERR('语音合成'.$field.'参数超出允许范围');
                }
            }
        }
        

    }


}
