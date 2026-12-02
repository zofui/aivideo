<?php

declare(strict_types = 1);

namespace App\Server\Aivideo;

use Hyperf\Di\Annotation\Inject;

use App\Annotation\Avalidate;
use Hyperf\Cache\Annotation\Cacheable;
use Hyperf\Cache\Annotation\CacheEvict;
use Hyperf\Guzzle\ClientFactory;
use Hyperf\Redis\Redis;

use App\Common\Edition;
use App\Common\StatusCode;
use App\Common\Util;
use App\Exception\UpstreamApiException;

use App\Server\Settings\SettingServer;
use App\Server\Aivideo\ModalData;
use App\Server\Aivideo\VideoParams;

use App\Server\Third\VolcAudioApi;
use App\Server\Third\VolcImageApi;
use App\Server\Third\VolcSpeechApi;
use App\Server\Third\VolcVideoApi;
use App\Server\Third\DeepSeekChatApi;
use App\Server\Third\VolcChatApi;

use App\Model\Aivideo\Modal;
use App\Model\Aivideo\ModalVersion;
use App\Model\Aivideo\ModalUse;
use App\Model\Aivideo\ModalPrice;
use App\Model\Aivideo\ModalApiKey;
use Hyperf\DbConnection\Db;
/**
 * AI 模型管理
 *
 * uniacid 为 0 表示平台添加的模型，大于 0 表示应用自己添加的模型
 */
class ModalServer
{
    public const API_KEY_DEFAULT_REFRESH_SECONDS = 3600;

    public const API_KEY_RATE_LIMIT_REFRESH_SECONDS = 60;

    public const API_KEY_QUOTA_REFRESH_SECONDS = 3600;

    public const API_KEY_PLAN_QUOTA_REFRESH_SECONDS = 86400;

    public const CONNECT_STATUS_TTL_SECONDS = 3600;


    public const API_TYPE_SEEDANCE = 0;
    public const API_TYPE_SEEDREAM = 1;
    public const API_TYPE_DEEPSEEK_COL = 2;
    public const API_TYPE_GLM_COL = 3;
    public const API_TYPE_AUDIO_COL = 4;
    public const API_TYPE_DEEPSEEK_NATIVE = 5;
    public const API_TYPE_SPEECH_COL = 6;

    #[Inject()]
    protected Util $util;

    #[Inject()]
    protected ModalData $modalData;

    #[Inject()]
    protected SettingServer $settingServer;

    #[Inject()]
    protected VideoParams $videoParams;

    #[Inject()]
    protected DeepSeekChatApi $deepSeekChatApi;
    #[Inject()]
    protected VolcVideoApi $volcVideoApi;
    #[Inject()]
    protected VolcImageApi $volcImageApi;
    #[Inject()]
    protected VolcChatApi $volcChatApi;
    #[Inject()]
    protected VolcAudioApi $volcAudioApi;
    #[Inject()]
    protected VolcSpeechApi $volcSpeechApi;


    #[Inject()]
    protected ClientFactory $clientFactory;

    #[Inject()]
    protected Redis $redis;

    public $type_options = [
        ['id' => VideoParams::PRODUCT_TYPE_CHAT, 'name' => '文图对话'],
        ['id' => VideoParams::PRODUCT_TYPE_IMAGE, 'name' => '生成图片'],
        ['id' => VideoParams::PRODUCT_TYPE_AUDIO, 'name' => '生成音频'],
        ['id' => VideoParams::PRODUCT_TYPE_SPEECH, 'name' => '合成语音'],
        ['id' => VideoParams::PRODUCT_TYPE_VIDEO, 'name' => '生成视频'],
    ];

    public $api_options = [
        ['id' => self::API_TYPE_SEEDANCE, 'name' => 'Seedance(火山方舟)'],
        ['id' => self::API_TYPE_SEEDREAM, 'name' => 'Seedream(火山方舟)'],
        ['id' => self::API_TYPE_DEEPSEEK_COL, 'name' => 'DeepSeek(火山方舟)'],
        ['id' => self::API_TYPE_GLM_COL, 'name' => 'GLM(火山方舟)'],
        ['id' => self::API_TYPE_AUDIO_COL, 'name' => 'SeedAudio(豆包语音)'],
        ['id' => self::API_TYPE_DEEPSEEK_NATIVE, 'name' => 'DeepSeek API(官方)'],
        ['id' => self::API_TYPE_SPEECH_COL, 'name' => 'SeedSpeech(豆包语音合成)'],
    ];

    public $acctype_options = [
        ['id' => 'normal', 'name' => '普通接口'],
        ['id' => 'plan', 'name' => 'Plan接口'],
    ];

    public $version_status = [
        ['id' => 0, 'name' => '稳定版'],
        ['id' => 1, 'name' => '测试版',],
        ['id' => 2, 'name' => '已弃用',],
    ];

    public $channel_options = [
        ['id' => 0, 'name' => '极速推理通道'],
        ['id' => 1, 'name' => '标准推理通道'],
        ['id' => 2, 'name' => '高保真渲染通道'],
    ];

    public $pricetype_options = [
        ['id' => 0, 'name' => '按token计费'],
        ['id' => 1, 'name' => '按视频秒计费'],
        ['id' => 2, 'name' => '按图片张数计费'],
        ['id' => 3, 'name' => '按音频秒计费'],
        ['id' => 4, 'name' => '按万字符计费'],
    ];


    public $price_rules = [
        [
            'name'=>'输出像素',
            'id'=>'resol',
            'pro' => [
                ['id' => '480p', 'name' => '480P'],
                ['id' => '720p', 'name' => '720P'],
                ['id' => '1080p', 'name' => '1080P'],
                ['id' => '4k', 'name' => '4K'],
            ],
        ],
        [
            'name'=>'上传视频',
            'id'=>'video',
            'pro' => [
                ['id' => 'videoy', 'name' => '上传视频'],
                ['id' => 'videon', 'name' => '未传视频'],
            ],
        ],
    ];


    public $price_image_rules = [
        [
            'name'=>'产品类型',
            'id'=>'product',
            'pro' => [
                ['id' => 'create', 'name' => '生成图片'],
                ['id' => 'split', 'name' => '分离图层'],
            ],
        ],
        [
            'name'=>'输出像素',
            'id'=>'pixel',
            'pro' => [
                ['id' => 'd261', 'name' => '大于261万像素'],
                ['id' => 'x261', 'name' => '小于261万像素'],
            ],
        ],
        [
            'name'=>'生成方式',
            'id'=>'mode',
            'pro' => [
                ['id' => 'ref', 'name' => '图生图'],
                ['id' => 'text', 'name' => '文生图'],
            ],
        ],
    ];

    public $price_chat_rules = [
        [
            'name'=>'时间段',
            'id'=>'time',
            'pro' => [
                ['id' => 'free', 'name' => '空闲时段','explain'=>''],
                ['id' => 'busy', 'name' => '繁忙时段','explain'=>'周一至周五（不含法定节假日）9:00 - 12:00、14:00 - 18:00'],
            ],
        ],
        [
            'name'=>'输入输出',
            'id'=>'io',
            'pro' => [
                ['id' => 'in', 'name' => '输入'],
                ['id' => 'out', 'name' => '输出'],
            ],
        ]
    ];

    public $price_audio_rules = [
        [
            'name'=>'生成方式',
            'id'=>'audio',
            'pro' => [
                ['id' => 'standard', 'name' => '标准音频生成'],
            ],
        ],
    ];

    public $price_speech_rules = [
        [
            'name'=>'字符',
            'id'=>'char',
            'pro' => [
                ['id' => 'wan', 'name' => '1万字符'],
            ],
        ],
    ];


    /**
     * 任务产品类型选项，包含普通生成任务和工作区任务。
     */
    public function productOptions() : array
    {
        $options = $this->type_options;
        $options[] = ['id' => VideoParams::PRODUCT_TYPE_BATCH, 'name' => '批量生成'];
        $options[] = ['id' => VideoParams::PRODUCT_TYPE_CANVAS, 'name' => '画布生成'];
        $options[] = ['id' => VideoParams::PRODUCT_TYPE_PROJECT, 'name' => '项目组角色'];
        return $options;
    }


    /**
     * 列表
     * @param $uniacid 应用id，0为平台
     * @param $data[name,type,status,pagenum,pagesize]
     */
    public function List(int|string $uniacid,array $data,$from = 'admin') : array
    {
        $query = Modal::orderBy('sort', 'asc')->orderBy('id', 'desc');
        if(!empty($uniacid)){
            $query->where('uniacid', $uniacid);
        }

        if(!empty($data['name'])){
            $query->where('name', 'like', '%'.$data['name'].'%');
        }
        if(!empty($data['type'])){
            $query->where('type', $data['type']);
        }
        if($data['status'] == 1){
            $query->where('status', 0);
        }
        if($data['status'] == 2){
            $query->where('status', 1);
        }

        $pagenum = isset($data['pagenum']) ? intval($data['pagenum']) : 1;
        $pagesize = isset($data['pagesize']) ? intval($data['pagesize']) : 10;
        $rs = $query->paginate($pagesize,['*'],'page',$pagenum)->toArray();

        $list = [];
        if(!empty($rs['data'])){
            foreach ($rs['data'] as $v) {
                $list[] = $this->structItem($v,$from,$uniacid);
            }
        }

        return [
            'list' => $list,
            'total' => $rs['total'],
        ];
    }


    public function getModalLevel(int|string $uniacid,string $product_type='') : array
    {
        $res = $this->getModal($uniacid);
        $preferred = $this->preferredMap($uniacid);
        $order = array_flip(array_map('intval', array_column($res, 'id')));
        usort($res, function(array $a, array $b) use ($preferred, $order): int {
            $aFirst = !empty($preferred[$a['type']]['mid']) && (int)$preferred[$a['type']]['mid'] === (int)$a['id'];
            $bFirst = !empty($preferred[$b['type']]['mid']) && (int)$preferred[$b['type']]['mid'] === (int)$b['id'];
            return ($aFirst === $bFirst ? 0 : ($aFirst ? -1 : 1))
                ?: (($order[(int)$a['id']] ?? 0) <=> ($order[(int)$b['id']] ?? 0));
        });
        $list = [];
        foreach($res as $v){
            if(!empty($product_type) && $v['type'] != $product_type){
                continue;
            }
            $children = [];
            $version = $this->versionList($v['id']);
            if(!empty($version)){
                $preferredVid = (int)($preferred[$v['type']]['vid'] ?? 0);
                $versionOrder = array_flip(array_map('intval', array_column($version, 'id')));
                usort($version, static function(array $a, array $b) use ($preferredVid, $versionOrder): int {
                    $aFirst = $preferredVid > 0 && (int)$a['id'] === $preferredVid;
                    $bFirst = $preferredVid > 0 && (int)$b['id'] === $preferredVid;
                    return ($aFirst === $bFirst ? 0 : ($aFirst ? -1 : 1))
                        ?: (($versionOrder[(int)$a['id']] ?? 0) <=> ($versionOrder[(int)$b['id']] ?? 0));
                });
                foreach($version as $vv){
                    $children[] = [
                        'value' => $vv['id'],
                        'label' => $vv['name'],
                        'iscurrent' => !empty($vv['iscurrent']) ? 1 : 0,
                        'ispreferred' => $preferredVid > 0 && (int)$vv['id'] === $preferredVid ? 1 : 0,
                    ];
                }
            }
            if(empty($children)){
                continue;
            }
            $list[] = [
                'value' => $v['id'],
                'label' => $v['name'],
                'isfirst' => !empty($preferred[$v['type']]['mid']) && (int)$preferred[$v['type']]['mid'] === (int)$v['id'] ? 1 : 0,
                'preferred_version_id' => (int)($preferred[$v['type']]['vid'] ?? 0),
                'children' => $children,
            ];
        }
        return $list;
    }


    public function getModal(int|string $uniacid) : array
    {
        $query = Modal::where('status', 0)->orderBy('sort', 'desc')->orderBy('id', 'desc');

        $settings = $this->settingServer->getSettings($uniacid,'siteset');
        if(!empty($settings['appaddmodel'])){
            $query->whereIn('uniacid', [0,$uniacid]);
        }else{
            $query->where('uniacid', 0);
        }

        $rs = $query->get()->toArray();
        return $rs;
    }


    public function switchFirst(int|string $uniacid,int|string $id)
    {
        $info = Modal::where('id',$id)->whereIn('uniacid',[$uniacid,0])->first();
        if(empty($info['id'])){
            StatusCode::ERR('模型不存在');
        }

        $version = ModalVersion::where('mid',$id)
            ->whereIn('uniacid',[$uniacid,0])
            ->orderBy('iscurrent','desc')
            ->orderBy('id','desc')
            ->first();
        if(empty($version['id'])){
            StatusCode::ERR('该模型还没有版本，请先添加版本');
        }
        return $this->setPreferred($uniacid,(string)$info['type'],(int)$id,(int)$version['id']);
    }


    /**
     * 按模型类型保存首选模型和首选版本。
     */
    public function setPreferred(int|string $uniacid,string $type,int $mid,int $vid) : array
    {
        if(!in_array($type,$this->videoParams::PRODUCT_TYPE,true)){
            StatusCode::ERR('模型类型不正确');
        }
        $modal = Modal::where('id',$mid)
            ->where('status',0)
            ->whereIn('uniacid',[$uniacid,0])
            ->first();
        if(empty($modal['id']) || (string)$modal['type'] !== $type){
            StatusCode::ERR('模型不存在或与模型类型不匹配');
        }
        $version = ModalVersion::where('id',$vid)
            ->where('mid',$mid)
            ->whereIn('uniacid',[$uniacid,0])
            ->first();
        if(empty($version['id'])){
            StatusCode::ERR('首选版本不存在');
        }

        $this->storePreferred($uniacid,$type,$mid,$vid);
        return [
            'mid' => $mid,
            'vid' => $vid,
            'product_type' => $type,
            'updated_at' => date('Y-m-d H:i:s'),
        ];
    }


    private function storePreferred(int|string $uniacid,string $type,int $mid,int $vid) : void
    {
        $row = ModalUse::where('uniacid',$uniacid)->where('product_type',$type)->orderBy('updated_at','desc')->orderBy('id','desc')->first();
        $data = [
            'mid' => $mid,
            'vid' => $vid,
            'product_type' => $type,
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        if(!empty($row['id'])){
            ModalUse::where('id',$row['id'])->update($data);
            return;
        }
        $data['uniacid'] = $uniacid;
        $data['created_at'] = date('Y-m-d H:i:s');
        ModalUse::insert($data);
    }


    /**
     * 详情，含全部版本
     */
    #[Cacheable(prefix: CACHE_PREFIX_KEY,value: "#modal:#{id}",ttl:864000)]
    public function get(int|string $id) : array
    {
        $info = Modal::where('id',$id)->first();
        if(empty($info['id'])){
            StatusCode::ERR('模型不存在');
        }
        $item = $info->toArray();

        $apiKeys = $this->getApiKeyList($info['uniacid'], $id, true);
        $item['acctype'] = !empty($info['acctype']) ? $info['acctype'] : 'normal';
        $item['apikeys'] = $apiKeys;
        $item['api_key_items'] = $this->getApiKeyItems($info['uniacid'], $id);
        $item['versions'] = ModalVersion::where('mid',$id)->orderBy('iscurrent', 'desc')->orderBy('id', 'desc')->get()->toArray();
        return $item;
    }

    #[CacheEvict(prefix: CACHE_PREFIX_KEY,value: "#modal:#{id}")]
    public function clearCache(int|string $uniacid,int $id) : void
    {
        
    }


    /**
     * 添加编辑模型
     * @param $jsondata[id,name,subtitle,description,icon,type,status,sort]
     */
    public function save(int|string $uniacid, string|array $jsondata) : array
    {
        if(is_array($jsondata)){
            $data = $jsondata;
        }else{
            $data = json_decode($jsondata,true);
        }
        if(empty($data) || !is_array($data)){
            StatusCode::ERR('数据错误');
        }

        $acctype = trim((string)($data['acctype'] ?? 'normal'));
        if(!in_array($acctype, ['normal', 'plan'], true)){
            StatusCode::ERR('接口类型不正确');
        }
        $apitype = intval($data['apitype'] ?? 0);
        $type = (string)($data['type'] ?? '');
        if($apitype === self::API_TYPE_DEEPSEEK_NATIVE){
            if($type !== VideoParams::PRODUCT_TYPE_CHAT){
                StatusCode::ERR('DeepSeek官方API仅支持文图对话模型');
            }
            if($acctype !== 'normal'){
                StatusCode::ERR('DeepSeek官方API不支持Plan接口');
            }
        }
        $apiKeys = $this->normalizeApiKeys($data);

        try {
            $id = Db::transaction(function() use($uniacid,$data,$acctype,$apitype,$apiKeys){
                $id = isset($data['id']) ? intval($data['id']) : 0;
                $indata = [
                    'name' => !empty($data['name']) ? trim($data['name']) : '',
                    'subtitle' => !empty($data['subtitle']) ? trim($data['subtitle']) : '',
                    'desc' => !empty($data['desc']) ? trim($data['desc']) : '',
                    'status' => !empty($data['status']) ? 1 : 0,
                    'sort' => isset($data['sort']) ? intval($data['sort']) : 0,
                    'type' => !empty($data['type']) ? $data['type'] : '',
                    'api' => !empty($data['api']) ? trim($data['api']) : '',
                    'apitype' => $apitype,
                    'acctype' => $acctype,
                ];
                if(empty($indata['name'])){
                    StatusCode::ERR('模型名称不能为空');
                }
                if(empty($data['version']) || !is_array($data['version'])){
                    StatusCode::ERR('版本信息不能为空');
                }
        
                if($id > 0){
                    $info = Modal::where('id',$id)->where('uniacid',$uniacid)->first();
                    if(empty($info['id'])){
                        StatusCode::ERR('模型不存在');
                    }
                    $rs = Modal::where('id',$id)->where('uniacid',$uniacid)->update($indata);
                    $code = $info['code'];
                }else{
                    $indata['uniacid'] = $uniacid;
                    $indata['code'] = $this->createCode($uniacid);
                    $id = Modal::insertGetId($indata);
                    $rs = $id;
                }
                if(empty($id)){
                    StatusCode::ERR('保存失败');
                }
                $this->syncApiKeys($uniacid, $id, $apiKeys);
                
                $version = [];
                foreach($data['version'] as $v){
                    $modalid = !empty($v['modalid']) ? trim($v['modalid']) : '';
                    if(empty($modalid)){
                        StatusCode::ERR('模型id不能为空');
                    }
                    $pricelist = array_keys(VideoParams::MODEL_CAPABILITIES);
                    if(!in_array($modalid, $pricelist)){
                        StatusCode::ERR('模型id不在支持的范围内。');
                    }

                    $isvideo = !empty($v['isvideo']) ? 1 : 0;
                    $isimage = !empty($v['isimage']) ? 1 : 0;
                    
                    $target = VideoParams::MODEL_CAPABILITIES[$modalid];
                    if($isvideo == 1 && empty($target['isvideo'])){
                        StatusCode::ERR('模型'.$modalid.'不支持生成视频');
                    }
                    if($isimage == 1 && empty($target['isimage'])){
                        StatusCode::ERR('模型'.$modalid.'不支持生成图片');
                    }
                    
                    $version[] = [
                        'id' => !empty($v['id']) ? intval($v['id']) : 0,
                        'name' => !empty($v['name']) ? trim($v['name']) : '',
                        'modalid' => $modalid,
                        'pricetype' => !empty($v['pricetype']) ? intval($v['pricetype']) : 0,
                        'channel' => !empty($v['channel']) ? trim($v['channel']) : '',
                        'status' => !empty($v['status']) ? $v['status'] : 0,
                        'successrate' => isset($v['successrate']) ? round((float)$v['successrate'], 2) : 0,
                        'mid' => $id,
                        'iscurrent' => !empty($v['iscurrent']) ? $v['iscurrent'] : 0,
                        'pricelist' => !empty($v['pricelist']) && is_array($v['pricelist']) ? $v['pricelist'] : [],
                    ];
                }

                $vid = [];
                foreach($version as $v){
                    $rs = $this->saveVersion($uniacid,$v);
                    $vid[] = $rs['id'];
                }
                ModalVersion::where('uniacid',$uniacid)->where('mid',$id)->whereNotIn('id',$vid)->delete();
                ModalPrice::where('uniacid',$uniacid)->where('mid',$id)->whereNotIn('vid',$vid)->delete();

                return $id;
            });

            $this->clearCache($uniacid, $id);

            return ['id' => $id];
    
        } catch (\Throwable $e) {
            StatusCode::ERR($e->getMessage());
        }
    }


    /**
     * 批量处理
     * @param $type delete删除 up启用 down停用
     * @param $datalist 模型id的json数组
     */
    #[Avalidate(rules:[
        ['name'=>'type','key' =>1,'rule'=>'in:delete,up,down','message'=>'处理类型不正确'],
    ])]
    public function deal(int|string $uniacid,string $type,string $datalist) : array
    {
        $data = json_decode($datalist,true);
        if(empty($data) || !is_array($data)){
            StatusCode::ERR('无数据处理');
        }
        $ids = array_values(array_filter(array_map('intval',$data)));
        if(empty($ids)){
            StatusCode::ERR('无数据处理');
        }

        $exist = Modal::where('uniacid',$uniacid)->whereIn('id',$ids)->get()->toArray();
        if(empty($exist)){
            StatusCode::ERR('数据不存在');
        }

        if($type == 'delete'){
            Modal::where('uniacid',$uniacid)->whereIn('id',$ids)->delete();
            ModalVersion::where('uniacid',$uniacid)->whereIn('mid',$ids)->delete();
            ModalPrice::where('uniacid',$uniacid)->whereIn('mid',$ids)->delete();
            ModalUse::where('uniacid',$uniacid)->whereIn('mid',$ids)->delete();
            ModalApiKey::where('uniacid',$uniacid)->whereIn('mid',$ids)->delete();

        }elseif($type == 'up'){
            Modal::where('uniacid',$uniacid)->whereIn('id',$ids)->update(['status'=>0]);
        }elseif($type == 'down'){
            Modal::where('uniacid',$uniacid)->whereIn('id',$ids)->update(['status'=>1]);
        }

        foreach($exist as $v){
            $this->clearCache($uniacid, $v['id']);
        }

        return ['count' => count($exist)];
    }


    /**
     * 版本列表
     */
    public function versionList(int|string $mid) : array
    {
        $modal = $this->get($mid);
        if(empty($modal['id'])){
            return [];
        }

        $rs = ModalVersion::where('mid',$mid)->orderBy('iscurrent', 'desc')->orderBy('id', 'desc')->get()->toArray();

        $list = [];
        foreach($rs as $v){
            $list[] = $this->structVersion($modal['type'],$v);
        }
        return $list;
    }


    /**
     * 添加编辑版本
     * @param $jsondata[id,mid,name,modalid,pricetype,pricetype_img,channel,successrate,status,isvideo,isimage,pricelist,pricelist_img,iscurrent]
     */
    public function saveVersion(int|string $uniacid,string|array $jsondata) : array
    {
        if(is_array($jsondata)){
            $data = $jsondata;
        }else{
            $data = json_decode($jsondata,true);
            if(empty($data) || !is_array($data)){
                StatusCode::ERR('数据错误');
            }
        }

        $mid = isset($data['mid']) ? intval($data['mid']) : 0;
        $model = Modal::where('id',$mid)->where('uniacid',$uniacid)->first();
        if(empty($model['id'])){
            StatusCode::ERR('模型不存在');
        }

        $id = isset($data['id']) ? intval($data['id']) : 0;
        $indata = [
            'name' => !empty($data['name']) ? trim($data['name']) : '',
            'modalid' => !empty($data['modalid']) ? trim($data['modalid']) : '',
            'pricetype' => !empty($data['pricetype']) ? intval($data['pricetype']) : 0,
            'channel' => !empty($data['channel']) ? trim($data['channel']) : '',
            'successrate' => isset($data['successrate']) ? round((float)$data['successrate'], 2) : 0,
            'status' => !empty($data['status']) ? 1 : 0,
        ];
        if(empty($data['pricelist']) || !is_array($data['pricelist']) ){
            StatusCode::ERR('视频计价列表不能为空');
        }

        if($model['type'] == $this->videoParams::PRODUCT_TYPE_VIDEO && $indata['pricetype'] == 2){
            StatusCode::ERR('视频模型不能使用张数计价');
        }
        if($model['type'] == $this->videoParams::PRODUCT_TYPE_IMAGE && $indata['pricetype'] == 1){
            StatusCode::ERR('图片模型不能使用秒数计价');
        }
        if(in_array($model['type'],[
            $this->videoParams::PRODUCT_TYPE_AUDIO,
        ],true) && $indata['pricetype'] != 3){
            StatusCode::ERR('音频模型必须使用单次计价');
        }
        if(in_array($model['type'],[
            $this->videoParams::PRODUCT_TYPE_SPEECH,
        ],true) && $indata['pricetype'] != 4){
            StatusCode::ERR('音频模型必须使用万字符计价');
        }

        $pricelist = $this->normalizePriceList($data['pricelist'], $model['type']);
        $allPriceRules = array_column($pricelist, 'ruleid');
        if (count($allPriceRules) !== count(array_unique($allPriceRules))) {
            StatusCode::ERR('价格规格不能重复');
        }

        if(empty($indata['modalid'])){
            StatusCode::ERR('模型id不能为空');
        }
        if(empty($indata['name'])){
            StatusCode::ERR('版本名称不能为空');
        }
        if($indata['successrate'] < 0 || $indata['successrate'] > 100){
            StatusCode::ERR('成功率需在0到100之间');
        }

        $query = ModalVersion::where('uniacid',$uniacid)->where('mid',$mid)->where('modalid',$indata['modalid']);
        if($id > 0){
            $query = $query->where('id', '<>', $id);
        }
        $isset = $query->first();
        
        if(!empty($isset['id'])){
            StatusCode::ERR('版本号'.$indata['modalid'].'重复');
        }

        if($id > 0){
            $info = ModalVersion::where('id',$id)->where('uniacid',$uniacid)->where('mid',$mid)->first();
            if(empty($info['id'])){
                StatusCode::ERR('版本不存在');
            }
            ModalVersion::where('id',$id)->where('uniacid',$uniacid)->update($indata);
        }else{
            $indata['uniacid'] = $uniacid;
            $indata['mid'] = $mid;
            $id = ModalVersion::insertGetId($indata);
        }

        // 第一个版本或手动勾选时设为当前版本
        $count = ModalVersion::where('uniacid',$uniacid)->where('mid',$mid)->count();
        if(!empty($data['iscurrent']) || $count <= 1){
            $this->setCurrentVersion($uniacid,$mid,$id);
        }

        $priceRules = array_column($pricelist, 'ruleid');

        $priceQuery = ModalPrice::where('uniacid',$uniacid)
            ->where('mid',$mid)
            ->where('vid',$id);
        if ($priceRules === []) {
            $priceQuery->delete();
        } else {
            $priceQuery->whereNotIn('ruleid',$priceRules)->delete();
        }

        foreach($pricelist as $v){
            $isset = ModalPrice::where('uniacid',$uniacid)->where('mid',$mid)->where('vid',$id)->where('ruleid',$v['ruleid'])->first();
            if(empty($isset['id'])){
                ModalPrice::insert([
                    'uniacid' => $uniacid,
                    'mid' => $mid,
                    'vid' => $id,
                    'ruleid' => $v['ruleid'],
                    'price' => $v['price'],
                ]);
            }else{
                ModalPrice::where('id',$isset['id'])->update([
                    'price' => $v['price'],
                ]);
            }
        }

        return [
            'id' => $id
        ];
    }


    /**
     * 删除版本
     * @param $datalist 版本id的json数组
     */
    public function delVersion(int|string $uniacid,string $datalist) : array
    {
        $data = json_decode($datalist,true);
        if(empty($data) || !is_array($data)){
            StatusCode::ERR('无数据处理');
        }
        $ids = array_values(array_filter(array_map('intval',$data)));
        if(empty($ids)){
            StatusCode::ERR('无数据处理');
        }

        $exist = ModalVersion::where('uniacid',$uniacid)->whereIn('id',$ids)->get()->toArray();
        if(empty($exist)){
            StatusCode::ERR('数据不存在');
        }

        $mids = array_values(array_unique(array_map('intval', array_column($exist, 'mid'))));
        ModalVersion::where('uniacid',$uniacid)->whereIn('id',$ids)->delete();
        ModalPrice::where('uniacid',$uniacid)->whereIn('vid',$ids)->delete();

        // 当前版本被删除时，自动把剩余最新版本设为当前
        foreach($mids as $mid){
            $this->clearCache($uniacid, $mid);
            $has = ModalVersion::where('uniacid',$uniacid)->where('mid',$mid)->where('iscurrent',1)->first();
            if(!empty($has['id'])){
                continue;
            }
            $next = ModalVersion::where('uniacid',$uniacid)->where('mid',$mid)->orderBy('id','desc')->first();
            if(!empty($next['id'])){
                ModalVersion::where('id',$next['id'])->where('uniacid',$uniacid)->update(['iscurrent'=>1]);
            }
        }

        return ['count' => count($exist)];
    }


    /**
     * 设为当前使用版本
     */
    public function setCurrentVersion(int $uniacid,int $mid,int $vid) : array
    {
        $info = ModalVersion::where('id',$vid)->where('uniacid',$uniacid)->where('mid',$mid)->first();
        if(empty($info['id'])){
            StatusCode::ERR('版本不存在');
        }

        ModalVersion::where('uniacid',$uniacid)->where('mid',$mid)->update(['iscurrent'=>0]);
        ModalVersion::where('id',$vid)->where('uniacid',$uniacid)->update(['iscurrent'=>1]);

        $this->clearCache($uniacid, $mid);

        return ['id' => $vid];
    }


    /**
     * 测试模型对应接口地址的连通性。
     */
    public function testConnect(int|string $uniacid,int $id) : array
    {
        $info = $this->get($id);

        if(empty($info['versions'])){
            StatusCode::ERR('该模型还没有版本，请先添加版本');
        }
        if(!empty($info['status'])){
            StatusCode::ERR('模型已停用，无法测试');
        }

        /*$cache = $this->getConnectStatus($info['id']);
        if(!empty($cache['checked_at']) && strtotime($cache['checked_at']) > time() - self::CONNECT_STATUS_TTL_SECONDS){
            return $cache;
        }*/

        $version = ModalVersion::where('mid',$info['id'])->get()->toArray();
        if(empty($version)){
            StatusCode::ERR('模型还未设置版本');
        }

        try{
            foreach($version as $v){
                $result = $this->callWithAvailableApiKey(
                    $info['uniacid'] ?? 0,
                    $info['id'],
                    fn(string $apikey): array => $this->probeModalConnection($info,$v,$apikey),
                    true,
                    $v['id'],
                    true
                );
                $status = $this->setConnectStatus(
                    $info['id'],
                    true,
                    (string)($result['message'] ?? '接口连接正常'),
                    'test',
                    $v['id']
                );
                if(!$result['status']){
                    StatusCode::ERR('版本'.$v['name'].'连接失败：'.$result['message']);
                }
            }
            //return $status;
            return array_replace($result,$status ?? []);
        }catch(\Throwable $e){
            $this->setConnectStatus($info['id'],false,$e->getMessage(),'test',0);
            throw $e;
        }
    }


    /**
     * 获取模型状态
     */
    public function getConnectStatus(int|string $mid) : array
    {
        $unknown = [
            'status' => 'unknown',
            'success' => null,
            'label' => '未知',
            'message' => '1小时内未检测',
            'checked_at' => '',
            'vid' => 0,
        ];
        try{
            $raw = $this->redis->get($this->connectStatusKey($mid));
            $data = is_string($raw) ? json_decode($raw,true) : null;
            if(!is_array($data) || empty($data['checked_at'])){
                return $unknown;
            }
            $checkedAt = strtotime((string)$data['checked_at']) ?: 0;
            if($checkedAt <= 0 || time() - $checkedAt >= self::CONNECT_STATUS_TTL_SECONDS){
                $this->redis->del($this->connectStatusKey($mid));
                return $unknown;
            }
            $success = (bool)($data['success'] ?? false);
            return [
                'status' => $success ? 'success' : 'failed',
                'success' => $success,
                'label' => $success ? '连接正常' : '连接异常',
                'message' => (string)($data['message'] ?? ''),
                'checked_at' => (string)$data['checked_at'],
                'vid' => (int)($data['vid'] ?? 0),
            ];
        }catch(\Throwable){
            return $unknown;
        }
    }

    /*
    *  设置模型状态
    */
    public function setConnectStatus(
        int|string $mid,
        bool $success,
        string $message,
        string $source = 'request',
        int $vid = 0
    ) : array {
        $data = [
            'status' => $success ? 'success' : 'failed',
            'success' => $success,
            'label' => $success ? '连接正常' : '连接异常',
            'message' => $message,
            'checked_at' => date('Y-m-d H:i:s'),
            'source' => $source,
            'vid' => $vid,
        ];
        try{
            $this->redis->setex(
                $this->connectStatusKey($mid),
                self::CONNECT_STATUS_TTL_SECONDS,
                (string)json_encode($data,JSON_UNESCAPED_UNICODE)
            );
        }catch(\Throwable){
            // 状态缓存不可用时不阻断模型请求。
        }
        return $data;
    }


    public function probeSeedanceConnection(int $apitype)
    {
        if($apitype === self::API_TYPE_SEEDANCE){
            $res = $this->volcVideoApi;
        }elseif($apitype === self::API_TYPE_SEEDREAM){
            $res = $this->volcImageApi;
        }elseif($apitype === self::API_TYPE_DEEPSEEK_COL){
            $res = $this->volcChatApi;
        }elseif($apitype === self::API_TYPE_GLM_COL){
            $res = null;
        }elseif($apitype === self::API_TYPE_AUDIO_COL){
            $res = $this->volcAudioApi;
        }elseif($apitype === self::API_TYPE_DEEPSEEK_NATIVE){
            $res = $this->deepSeekChatApi;
        }elseif($apitype === self::API_TYPE_SPEECH_COL){
            $res = $this->volcSpeechApi;
        }
        return $res ?? null;
    }


    /**
     * 测试连接请求模型接口
     */
    private function probeModalConnection(array $modal,array $version,string $apiKey) : array
    {

        $class = $this->probeSeedanceConnection($modal['apitype']);
        if(empty($class)){
            StatusCode::ERR('模型接口连接失败：API类型不支持');
        }

        $request = [
            'model' => (string)($version['modalid'] ?? ''),
            'acctype' => (string)($modal['acctype'] ?? 'normal'),
            'api_key' => $apiKey,
            'prompt' => 'test',
        ];

        $res = $class->testConnection($request);
        if(!($res['status'] ?? false)){
            StatusCode::ERR('模型接口连接失败：'.(string)($res['message'] ?? '未知错误'));
        }
        return [
            'status' => true,
            'message' => (string)($res['message'] ?? '连接正常'),
        ];
    }


    private function resolveTestUrl(array $modal) : string
    {
        $custom = trim((string)($modal['api'] ?? ''));
        if($custom !== ''){
            return $custom;
        }
        $plan = (string)($modal['acctype'] ?? 'normal') === 'plan';
        return match ((string)($modal['type'] ?? '')) {
            $this->videoParams::PRODUCT_TYPE_VIDEO => $plan
                ? 'https://ark.cn-beijing.volces.com/api/plan/v3/contents/generations/tasks'
                : 'https://ark.cn-beijing.volces.com/api/v3/contents/generations/tasks',
            $this->videoParams::PRODUCT_TYPE_IMAGE => $plan
                ? 'https://ark.cn-beijing.volces.com/api/plan/v3/images/generations'
                : 'https://ark.cn-beijing.volces.com/api/v3/images/generations',
            $this->videoParams::PRODUCT_TYPE_AUDIO => $plan
                ? 'https://ark.cn-beijing.volces.com/api/plan/v3/tts/create'
                : 'https://openspeech.bytedance.com/api/v3/tts/create',
            $this->videoParams::PRODUCT_TYPE_SPEECH => $plan
                ? 'https://openspeech.bytedance.com/api/v3/plan/tts/unidirectional'
                : 'https://openspeech.bytedance.com/api/v3/tts/unidirectional',
            $this->videoParams::PRODUCT_TYPE_CHAT => (int)($modal['apitype'] ?? 0) === self::API_TYPE_DEEPSEEK_NATIVE
                ? 'https://api.deepseek.com/models'
                : ($plan
                    ? 'https://ark.cn-beijing.volces.com/api/plan/v3/chat/completions'
                    : 'https://ark.cn-beijing.volces.com/api/v3/chat/completions'),
            default => '',
        };
    }


    private function connectStatusKey(int|string $mid) : string
    {
        return 'aiwork:modal:connect:'.intval($mid);
    }


    /**
     * 客户端（应用后台）模型配置页数据
     * 对应 /admin/modal/get
     */
    public function getConfig(int|string $uniacid) : array
    {
        $uniacid = intval($uniacid);
        $query = Modal::where('status',0)->where('uniacid',0)->orderBy('sort', 'desc')->orderBy('id', 'desc');
        
        $rs = $query->get()->toArray();
        $preferred = $this->preferredMap($uniacid);
        $order = array_flip(array_map('intval', array_column($rs, 'id')));
        usort($rs, function(array $a, array $b) use ($preferred, $order): int {
            $aFirst = !empty($preferred[$a['type']]['mid']) && (int)$preferred[$a['type']]['mid'] === (int)$a['id'];
            $bFirst = !empty($preferred[$b['type']]['mid']) && (int)$preferred[$b['type']]['mid'] === (int)$b['id'];
            return ($aFirst === $bFirst ? 0 : ($aFirst ? -1 : 1))
                ?: (($order[(int)$a['id']] ?? 0) <=> ($order[(int)$b['id']] ?? 0));
        });

        $modals = [];
        if(!empty($rs)){
            foreach($rs as $v){
                $modals[] = $this->structItem($v,'admin',$uniacid,$preferred);
            }
        }

        $settings = $this->settingServer->getSettings($uniacid, 'appset');

        return [
            'settings' => $settings,
            'info' => [],
            'modals' => $modals,
            'channel_options' => $this->channel_options,
            'version_status' => $this->version_status,
            'acctype_options' => $this->acctype_options,
            'apitype_options' => $this->api_options,
            'modal_type_options' => $this->type_options,
            'price_options' => [
                'video' => $this->getPriceTmp($this->videoParams::PRODUCT_TYPE_VIDEO),
                'image' => $this->getPriceTmp($this->videoParams::PRODUCT_TYPE_IMAGE),
                'chat' => $this->getPriceTmp($this->videoParams::PRODUCT_TYPE_CHAT),
                'audio' => $this->getPriceTmp($this->videoParams::PRODUCT_TYPE_AUDIO),
                'speech' => $this->getPriceTmp($this->videoParams::PRODUCT_TYPE_SPEECH),
            ],
        ];
    }





    /**
     * 各模型的当前版本，key为模型id
     */
    protected function getCurrentVersionMap(int|string $uniacid,array $mids) : array
    {
        if(empty($mids)){
            return [];
        }
        $query = ModalVersion::whereIn('mid', $mids);
        if($uniacid > 0){
            // 应用端会混入平台(uniacid=0)的模型，版本也要一起取
            $query->whereIn('uniacid', $uniacid);
        }else{
            $query->where('uniacid', 0);
        }
        $rs = $query->orderBy('iscurrent', 'desc')->orderBy('id', 'desc')->get()->toArray();
        return $rs;
    }


    /**
     * 获取模型配置的多个 API Key
     */
    public function getApiKeyList(int|string $uniacid,int|string $mid,bool $includeDisabled = false) : array
    {
        $query = ModalApiKey::where('uniacid', $uniacid)->where('mid', $mid);
        if(!$includeDisabled){
            $query->where('status', 0);
        }
        $rows = $query->orderBy('sort', 'desc')->orderBy('id', 'desc')->get()->toArray();

        $keys = [];
        foreach($rows as $row){
            $apikey = trim((string)($row['apikey'] ?? ''));
            if($apikey !== ''){
                $keys[] = $apikey;
            }
        }
        return array_values(array_unique($keys));
    }


    /**
     * 获取可轮询使用的 API Key，按最久未使用优先。
     */
    public function getAvailableApiKeyList(int|string $uniacid,int|string $mid) : array
    {
        $this->refreshExpiredApiKeys($uniacid, $mid);
        $now = date('Y-m-d H:i:s');
        $rows = ModalApiKey::where('uniacid', $uniacid)
            ->where('mid', $mid)
            ->where('status', 0)
            ->where(function($query) use ($now){
                $query->whereNull('refresh_at')->orWhere('refresh_at', '<=', $now);
            })
            ->orderBy('last_used_at', 'asc')
            ->orderBy('sort', 'desc')
            ->orderBy('id', 'desc')
            ->get()
            ->toArray();

        $keys = [];
        foreach($rows as $row){
            $apikey = trim((string)($row['apikey'] ?? ''));
            if($apikey !== '' && !in_array($apikey, $keys, true)){
                $keys[] = $apikey;
            }
        }
        return $keys;
    }


    /**
     * 使用可用 Key 执行请求；429/鉴权失败时标记当前 Key 并换下一个。
     */
    public function callWithAvailableApiKey(
        int|string $uniacid,
        int|string $mid,
        callable $callback,
        bool $retry = true,
        int $vid = 0,
        bool $istest = false
    ) : mixed {
        $keys = $this->getAvailableApiKeyList($uniacid, $mid);
        if($keys === []){
            $this->setConnectStatus($mid,false,'当前模型没有可用的API Key','request',$vid);
            StatusCode::ERR('当前模型没有可用的API Key');
        }

        $lastError = null;
        foreach($keys as $apikey){
            ModalApiKey::where('uniacid', $uniacid)
                ->where('mid', $mid)
                ->where('apikey', $apikey)
                ->update(['last_used_at' => date('Y-m-d H:i:s')]);
            try{
                $result = $callback($apikey);
                $this->setConnectStatus($mid,true,'模型请求成功','request',$vid);
                return $result;
            }catch(\Throwable $e){
                $lastError = $e;
                $this->setConnectStatus($mid,false,$e->getMessage(),'request',$vid);
                if(!$istest){
                    $marked = $this->markApiKeyUnavailable($uniacid, $mid, $apikey, $e);
                    if(!$marked || !$retry){
                        throw $e;
                    }
                }
            }
        }

        if($lastError !== null){
            throw $lastError;
        }
        StatusCode::ERR('当前模型没有可用的API Key');
    }


    /**
     * 根据上游状态与错误码禁用 Key，并计算自动恢复时间。
     */
    public function markApiKeyUnavailable(
        int|string $uniacid,
        int|string $mid,
        string $apikey,
        \Throwable $error
    ) : bool {
        $httpStatus = $error instanceof UpstreamApiException
            ? $error->getHttpStatus()
            : (preg_match('/\bHTTP\s+(\d{3})\b/i', $error->getMessage(), $match) ? intval($match[1]) : 0);
        $errorCode = $error instanceof UpstreamApiException ? $error->getApiErrorCode() : '';
        $message = $error->getMessage();
        $lowerCode = strtolower($errorCode);
        $isNonKeyError = preg_match(
            '/serveroverloaded|server overload|requestbursttoofast|request burst|sessionquotaexceeded|服务资源紧张|请求量激增/i',
            $lowerCode.' '.strtolower($message)
        ) === 1;
        $isAuthError = $httpStatus === 401
            || preg_match('/authentication|invalid.*(api.?key|accountstatus)/i', $lowerCode) === 1;
        $isRateOrQuotaError = !$isNonKeyError && (
            $httpStatus === 429
            || preg_match('/quota|ratelimit|rate.?limit|requestburst|setlimit|concurrent/i', $lowerCode) === 1
        );
        if(!$isAuthError && !$isRateOrQuotaError){
            return false;
        }

        $resetTime = $error instanceof UpstreamApiException ? $error->getResetTime() : '';
        $refreshAt = $this->resolveApiKeyRefreshAt(
            $isAuthError,
            $errorCode,
            $message,
            $resetTime
        );
        $now = time();
        return ModalApiKey::where('uniacid', $uniacid)
            ->where('mid', $mid)
            ->where('apikey', $apikey)
            ->where('status', 0)
            ->update([
                'status' => 1,
                'disabled_at' => date('Y-m-d H:i:s', $now),
                'refresh_at' => $refreshAt !== null ? date('Y-m-d H:i:s', $refreshAt) : null,
            ]) > 0;
    }


    private function resolveApiKeyRefreshAt(
        bool $isAuthError,
        string $errorCode,
        string $message,
        string $resetTime
    ) : ?int {
        if($isAuthError){
            return null;
        }

        $now = time();
        $timestamp = $this->parseApiKeyResetTime($resetTime);
        if($timestamp === null && preg_match('/reset\s+at\s+([^。\.]+)/i', $message, $match)){
            $timestamp = $this->parseApiKeyResetTime(trim($match[1]));
        }
        if($timestamp !== null && $timestamp > $now){
            return min($timestamp, $now + 7776000);
        }

        $text = strtolower($errorCode.' '.$message);
        if(str_contains($text, 'agentplan') || str_contains($text, ' afp ')){
            return $now + self::API_KEY_PLAN_QUOTA_REFRESH_SECONDS;
        }
        if(
            str_contains($text, 'tpd')
            || str_contains($text, 'total per day')
            || str_contains($text, '每日')
        ){
            return intval(strtotime('tomorrow', $now)) ?: $now + 86400;
        }
        if(preg_match('/quota|额度|限额|exhausted|耗尽|usage limit|set usage limit/', $text)){
            return $now + self::API_KEY_QUOTA_REFRESH_SECONDS;
        }
        return $now + self::API_KEY_RATE_LIMIT_REFRESH_SECONDS;
    }


    private function parseApiKeyResetTime(string $value) : ?int
    {
        $value = trim(trim($value), " \t\n\r\0\x0B.,，。");
        if($value === ''){
            return null;
        }
        if(is_numeric($value)){
            $timestamp = intval($value);
            return $timestamp > 9999999999 ? intval($timestamp / 1000) : $timestamp;
        }
        $timestamp = strtotime($value);
        return $timestamp === false ? null : $timestamp;
    }


    /**
     * 获取 API Key 状态列表，Key 仅返回脱敏值
     */
    public function getApiKeyItems(int|string $uniacid,int|string $mid) : array
    {
        $rows = ModalApiKey::where('uniacid', $uniacid)
            ->where('mid', $mid)
            ->orderBy('sort', 'asc')
            ->orderBy('id', 'asc')
            ->get()
            ->toArray();

        $list = [];
        foreach($rows as $row){
            $status = intval($row['status'] ?? 0);
            $list[] = [
                'id' => intval($row['id']),
                'apikey' => $this->maskApiKey((string)($row['apikey'] ?? '')),
                'sort' => intval($row['sort'] ?? 0),
                'status' => $status,
                'statusstr' => $status === 0 ? '启用' : '禁用',
                'disabled_at' => $row['disabled_at'] ?? null,
                'refresh_at' => $row['refresh_at'] ?? null,
                'last_used_at' => $row['last_used_at'] ?? null,
            ];
        }
        return $list;
    }


    protected function maskApiKey(string $apikey) : string
    {
        $length = strlen($apikey);
        if($length <= 8){
            return str_repeat('*', max(4, $length));
        }
        return substr($apikey, 0, 4).'****'.substr($apikey, -4);
    }


    /**
     * 到达恢复时间后自动启用 Key 在自动任务里执行
     */
    protected function refreshExpiredApiKeys(int|string $uniacid,int|string $mid) : void
    {
        ModalApiKey::where('uniacid', $uniacid)
            ->where('mid', $mid)
            ->where('status', 1)
            ->whereNotNull('refresh_at')
            ->where('refresh_at', '<=', date('Y-m-d H:i:s'))
            ->update([
                'status' => 0,
                'disabled_at' => null,
                'refresh_at' => null,
            ]);
    }


    /**
     * 禁用或启用指定 Key；禁用时记录开始时间和自动恢复时间
     */
    public function setApiKeyStatus(
        int|string $uniacid,
        int|string $mid,
        int|string $id,
        int|string $status,
        int $refreshAfterSeconds = self::API_KEY_DEFAULT_REFRESH_SECONDS
    ) : array {
        $status = intval($status) === 0 ? 0 : 1;
        $info = ModalApiKey::where('uniacid', $uniacid)
            ->where('mid', $mid)
            ->where('id', $id)
            ->first();
        if(empty($info['id'])){
            StatusCode::ERR('API Key不存在');
        }

        $indata = [
            'status' => $status,
            'disabled_at' => null,
            'refresh_at' => null,
        ];
        if($status === 1){
            $now = time();
            $indata['disabled_at'] = date('Y-m-d H:i:s', $now);
            if($refreshAfterSeconds > 0){
                $indata['refresh_at'] = date('Y-m-d H:i:s', $now + $refreshAfterSeconds);
            }
        }
        ModalApiKey::where('id', $info['id'])->update($indata);

        return $this->getApiKeyItems($uniacid, $mid);
    }


    /**
     * 校验并清理提交的 API Key 列表
     */
    protected function normalizeApiKeys(array $data) : array
    {
        $raw = $data['apikeys'] ?? [];
        if(is_string($raw)){
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [$raw];
        }elseif(!is_array($raw)){
            $raw = [$raw];
        }

        $keys = [];
        foreach($raw as $apikey){
            if(!is_scalar($apikey)){
                StatusCode::ERR('API Key 数据格式不正确');
            }
            $apikey = trim((string)$apikey);
            if($apikey === ''){
                continue;
            }
            if(mb_strlen($apikey) > 255){
                StatusCode::ERR('单个API Key不能超过255个字符');
            }
            $keys[] = $apikey;
        }

        $keys = array_values(array_unique($keys));
        if(count($keys) > 100){
            StatusCode::ERR('单个模型最多配置100个API Key');
        }

        return $keys;
    }


    /**
     * 同步模型 API Key 子表，保留未变化 Key 的使用记录
     */
    protected function syncApiKeys(int|string $uniacid,int|string $mid,array $apiKeys) : void
    {
        $query = ModalApiKey::where('uniacid', $uniacid)->where('mid', $mid);
        if(empty($apiKeys)){
            $query->delete();
            return;
        }
        $query->whereNotIn('apikey', $apiKeys)->delete();

        foreach($apiKeys as $sort => $apikey){
            $info = ModalApiKey::where('uniacid', $uniacid)
                ->where('mid', $mid)
                ->where('apikey', $apikey)
                ->first();
            if(empty($info['id'])){
                ModalApiKey::insert([
                    'uniacid' => $uniacid,
                    'mid' => $mid,
                    'apikey' => $apikey,
                    'sort' => $sort,
                    'status' => 0,
                ]);
            }elseif(intval($info['sort']) !== $sort){
                ModalApiKey::where('id', $info['id'])->update(['sort' => $sort]);
            }
        }
    }


    protected function createCode(int|string $uniacid) : string
    {
        $code = $this->util->generateRandomString(8,2);
        $isset = Modal::where('code',$code)->first();
        if(empty($isset['id'])){
            return $code;
        }
        return $this->createCode($uniacid);
    }


    protected function getModalTypeStr(string $type) : string
    {
        if($type == $this->videoParams::PRODUCT_TYPE_VIDEO){
            return '生成视频模型';
        }elseif($type == $this->videoParams::PRODUCT_TYPE_IMAGE){
            return '生成图片模型';
        }elseif($type == $this->videoParams::PRODUCT_TYPE_CHAT){
            return '文图对话模型';
        }elseif($type == $this->videoParams::PRODUCT_TYPE_AUDIO){
            return '生成音频模型';
        }elseif($type == $this->videoParams::PRODUCT_TYPE_SPEECH){
            return '合成语音模型';
        }
        return '未知';
    }


    /**
     * 列表项结构
     */
    protected function structItem(array $v,string $from = 'admin',int|string $uniacid = 0,array $preferred = []) : array
    {

        $item = [
            'id' => $v['id'],
            'code' => $v['code'],
            'name' => $v['name'],
            'type' => $v['type'],
            'subtitle' => $v['subtitle'],
            'desc' => $v['desc'],
            'statusstr' => $v['status'] == 1 ? '已停用' : '启用中',
            'typestr' => $this->getModalTypeStr($v['type']),
            'acctype' => !empty($v['acctype']) ? $v['acctype'] : 'normal',
            'acctypestr' => !empty($v['acctype']) && $v['acctype'] == 'plan' ? 'Plan接口' : '普通接口',
        ];
        $version = $this->getCurrentVersionMap($v['uniacid'], [$v['id']]);
        if($from == 'superadmin'){
            $item['created_at'] = $v['created_at'];
            $item['sort'] = $v['sort'];
            $item['status'] = $v['status'];
            $item['api'] = $v['api'];
            $item['apitype'] = $v['apitype'];
            $apiKeys = $this->getApiKeyList($v['uniacid'], $v['id'], true);
            $item['apikeys'] = $apiKeys;
            $item['api_key_items'] = $this->getApiKeyItems($v['uniacid'], $v['id']);
            
            if(!empty($version[0])){
                $item['versionid'] = $version[0]['name'];
                $item['channel'] = $version[0]['channel'];
                $item['successrate'] = (float)$version[0]['successrate'];
            }
    
            $item['version'] = [];
            if(!empty($version)){
                foreach($version as $vv){
                    $item['version'][] = $this->structVersion($v['type'],$vv);
                }
            }
           
            $priceitem = !empty($item['version'][0]['pricelist'][0]) ? $item['version'][0]['pricelist'][0] : [];
            $price = !empty($priceitem['price']) ? $this->formatNumber((float)$priceitem['price']) : '0';
            if($version[0]['pricetype'] == 1){
                $item['pricestr'] = $price .'元/秒';
            }elseif($version[0]['pricetype'] == 2){
                $item['pricestr'] = $price .'元/张';
                }elseif($version[0]['pricetype'] == 3){
                    $item['pricestr'] = $price .'元/次';
            }else{
                $item['pricestr'] = $price .'元/百万token';
            }
            
        }else{

            $preferredVid = (int)($preferred[$v['type']]['vid'] ?? 0);
            $connectStatus = $this->getConnectStatus($v['id']);
            $item['isfirst'] = !empty($preferred[$v['type']]['mid'])
                && (int)$preferred[$v['type']]['mid'] === (int)$v['id'] ? 1 : 0;
            $item['preferred_version_id'] = $preferredVid;
            $item['connect_status'] = $connectStatus['status'];
            $item['connect_checked_at'] = $connectStatus['checked_at'];
            $versionname = ModalVersion::where('id',$preferredVid)->first();
            $item['preferred_version_name'] = $versionname['name'] ?? '';

            if(!empty($version[0])){
                $version = $this->structVersion($v['type'],$version[0]);

                $pricelist = $version['pricelist'];

                $item['version'] = $version['name'];
                $item['pricetype'] = intval($version['pricetype']);
                $item['pricelist'] = $pricelist;
                //$item['pricestr'] = $this->formatNumber((float)$version[0]['price']).'元/秒';
                $item['channel'] = $version['channel'];
                $item['specLabel'] = '接口状态';
                $item['specValue'] = $connectStatus['label'];
                $item['specValueTone'] = $connectStatus['status'] === 'success' ? 'secondary' : 'muted';

                $tags = [];
                $tags[] = $version['successrate'] > 0 ? '平均响应'.(float)$version['successrate'].'%' : '响应迅捷';
                if(!empty($version['channel'])){
                    $tags[] = $version['channel'];
                }
                $item['tags'] = $tags;

                $price = !empty($pricelist[0]['price']) ? $this->formatNumber((float)$pricelist[0]['price']) : '0';
                if($version['pricetype'] == 1){
                    $item['pricestr'] = $price .'元/秒';
                }elseif($version['pricetype'] == 2){
                    $item['pricestr'] = $price .'元/张';
                }elseif($version['pricetype'] == 3){
                    $item['pricestr'] = $price .'元/次';
                }else{
                    $item['pricestr'] = $price .'元/百万token';
                }
            }
        }

        return $item;
    }


    /**
     * 应用对模型的偏好设置
     */
    private function preferredMap(int|string $uniacid) : array
    {
        $config = SettingServer::getSet($uniacid,'appset') ?? [];
        if(array_key_exists('modal_preferences',$config)){
            $legacy = is_array($config['modal_preferences']) ? $config['modal_preferences'] : [];
            foreach($this->videoParams::PRODUCT_TYPE as $type){
                $item = $legacy[$type] ?? [];
                if(!empty($item['mid']) && !empty($item['vid'])){
                    $this->storePreferred($uniacid,$type,(int)$item['mid'],(int)$item['vid']);
                }
            }
            unset($config['modal_preferences']);
            $this->settingServer->saveSet($uniacid,$config ?: ['oss'=>[]],'appset');
        }

        $rows = ModalUse::where('uniacid',$uniacid)->orderBy('updated_at','asc')->orderBy('id','asc')->get()->toArray();
        $map = [];
        foreach($rows as $row){
            $mid = (int)($row['mid'] ?? 0);
            if($mid <= 0){
                continue;
            }
            $modal = Modal::where('id',$mid)->where('status',0)->first();
            if(empty($modal['id'])){
                continue;
            }
            $type = trim((string)($row['product_type'] ?? ''));
            if(!in_array($type,$this->videoParams::PRODUCT_TYPE,true)){
                $type = (string)$modal['type'];
            }
            if((string)$modal['type'] !== $type){
                continue;
            }
            $vid = (int)($row['vid'] ?? 0);
            if($vid <= 0){
                $version = ModalVersion::where('mid',$mid)->orderBy('iscurrent','desc')->orderBy('id','desc')->first();
                $vid = (int)($version['id'] ?? 0);
            }
            if($vid > 0){
                $map[$type] = [
                    'mid' => $mid,
                    'vid' => $vid,
                    'updated_at' => (string)($row['updated_at'] ?? ''),
                ];
            }
        }
        return $map;
    }


    protected function structVersion(string $modal_type,array $v) : array
    {
        $statusstr = '稳定版';
        if($v['status'] == 1){
            $statusstr = '测试版';
        }elseif($v['status'] == 2){
            $statusstr = '废弃版';
        }

        $list = ModalPrice::where('uniacid',$v['uniacid'])->where('mid',$v['mid'])->where('vid',$v['id'])->get()->toArray();
        $pricelist = $this->buildVersionPriceList($modal_type, $list);

        return [
            'id' => $v['id'],
            'uniacid' => $v['uniacid'],
            'mid' => $v['mid'],
            'name' => $v['name'],
            'modalid' => $v['modalid'],
            'pricetype' => (int)$v['pricetype'],
            'channel' => $v['channel'],
            'successrate' => (float)$v['successrate'],
            'iscurrent' => $v['iscurrent'],
            'status' => $v['status'],
            'statusstr' => $statusstr,
            'created_at' => $v['created_at'],
            'pricelist' => $pricelist,
        ];
    }


    /**
     * 根据版本和规格参数查询 modal_price 中配置的价格
     *
     * @param string|array $params 组合键或规格数组，例如 videoy|480p、['video'=>'videoy','resol'=>'480p']
     */
    public function getPrice(
        int|string $uniacid,
        int|string $mid,
        int|string $vid,
        string|array $params,
    ): array {
        $uniacid = intval($uniacid);
        $mid = intval($mid);
        $vid = intval($vid);
        if ($mid <= 0 || $vid <= 0) {
            StatusCode::ERR('模型或版本编号不正确');
        }

        $modal = $this->get($mid);
        if(empty($modal['id'])){
            StatusCode::ERR('模型不存在');
        }

        if(!in_array($modal['type'], $this->videoParams::PRODUCT_TYPE)){
            StatusCode::ERR('价格类型不正确');
        }

        $version = ModalVersion::where('id', $vid)->where('mid', $mid)->first();
        if (empty($version['id'])) {
            StatusCode::ERR('版本不存在');
        }
        if (!in_array(intval($version['uniacid']), [0, $uniacid], true)) {
            StatusCode::ERR('无权查询该版本价格');
        }

        if (Edition::isStandalone()) {
            return [
                'ruleid' => '',
                'name' => '单应用版',
                'price' => 0,
                'matched_ruleid' => '',
                'is_fallback' => false,
            ];
        }

        $combo = $this->resolvePriceCombo($params, $modal['type']);
        $prices = ModalPrice::where('uniacid', $version['uniacid'])
            ->where('mid', $mid)
            ->where('vid', $vid)
            ->get()
            ->toArray();
        $match = $this->findEffectivePrice($combo['ruleid'], $prices, $modal['type']);
        if ($match === null) {
            StatusCode::ERR('该规格未配置价格');
        }

        return [
            'ruleid' => $combo['ruleid'],
            'name' => $combo['name'],
            'price' => $match['price'],
            'matched_ruleid' => $match['matched_ruleid'],
            'is_fallback' => $match['is_fallback'],
        ];
    }

    
    public function getPriceTmp(string $type) : array
    {
        if($type == $this->videoParams::PRODUCT_TYPE_VIDEO){
            return $this->buildCombinations($this->price_rules);
        }elseif($type == $this->videoParams::PRODUCT_TYPE_IMAGE){
            return $this->buildCombinations($this->price_image_rules);
        }elseif($type == $this->videoParams::PRODUCT_TYPE_CHAT){
            return $this->buildCombinations($this->price_chat_rules);
        }elseif($type == $this->videoParams::PRODUCT_TYPE_AUDIO){
            return $this->buildCombinations($this->price_audio_rules);
        }elseif($type == $this->videoParams::PRODUCT_TYPE_SPEECH){
            return $this->buildCombinations($this->price_speech_rules);
        }
        StatusCode::ERR('价格类型不正确');
    }


    /**
     * 将 price_rules 做笛卡尔积组合
     *
     * 输出示例：
     * [
     *   ['ruleid' => 'videoy|480p',   'name' => '上传视频|480P'],
     *   ['ruleid' => 'videoy|720p',   'name' => '上传视频|720P'],
     *   ...
     * ]
     *
     * @param array $price_rules  你的规则数组
     * @param string $ruleidSep   ruleid 字段使用的连接符（默认 '|'）
     * @param string $nameSep     name 字段使用的连接符（默认 '|'）
     * @return array
     */
    public function buildCombinations(
        array $price_rules,
        string $ruleidSep = '|',
        string $nameSep = '|'
    ): array
    {
        if (empty($price_rules)) {
            return [];
        }

        // 1. 先把每个分组的 pro 提取出来
        $groups = [];
        foreach ($price_rules as $rule) {
            if (empty($rule['pro']) || !is_array($rule['pro'])) {
                continue;
            }
            $groups[] = $rule['pro'];
        }

        if (empty($groups)) {
            return [];
        }

        // 2. 用 reduce 做笛卡尔积
        $combinations = array_reduce($groups, function ($carry, $group) {
            if (empty($carry)) {
                // 第一组，直接展开
                return array_map(fn($item) => [$item], $group);
            }

            $result = [];
            foreach ($carry as $combo) {
                foreach ($group as $item) {
                    $result[] = array_merge($combo, [$item]);
                }
            }
            return $result;
        }, []);

        // 3. 组装成目标结构
        $list = [];
        foreach ($combinations as $combo) {
            $names = array_column($combo, 'name');
            $ruleIds = array_column($combo, 'id');

            $list[] = [
                'ruleid' => implode($ruleidSep, $ruleIds), // 'videoy|480p'
                'name' => implode($nameSep, $names),       // '上传视频|480P'
            ];
        }

        return $list;
    }


    protected function getPriceRules(string $type): array
    {
        if($type == $this->videoParams::PRODUCT_TYPE_CHAT){
            return $this->price_chat_rules;
        }
        if($type == $this->videoParams::PRODUCT_TYPE_IMAGE){
            return $this->price_image_rules;
        }
        if($type == $this->videoParams::PRODUCT_TYPE_AUDIO){
            return $this->price_audio_rules;
        }
        if($type == $this->videoParams::PRODUCT_TYPE_SPEECH){
            return $this->price_speech_rules;
        }
        return $this->price_rules;
    }



    /**
     * 把组合键、规格数组或分组规格数组拆成按值排序的机器规格数组
     */
    protected function normalizePriceParts(string|array $params, string $type): array
    {
        if (is_string($params)) {
            $decoded = json_decode($params, true);
            if (is_array($decoded)) {
                $params = $decoded;
            }
        }

        if (is_array($params)) {
            if (!empty($params['ruleid'])) {
                $rawRuleId = (string)$params['ruleid'];
            } elseif (isset($params['name']) && is_scalar($params['name'])) {
                $rawRuleId = (string)$params['name'];
            } else {
                $values = [];
                foreach ($params as $value) {
                    if (is_array($value)) {
                        foreach ($value as $item) {
                            if (!is_scalar($item)) {
                                StatusCode::ERR('价格规格数据格式不正确');
                            }
                            $values[] = (string)$item;
                        }
                    } else {
                        if (!is_scalar($value)) {
                            StatusCode::ERR('价格规格数据格式不正确');
                        }
                        $values[] = (string)$value;
                    }
                }
                $rawRuleId = implode('|', $values);
            }
        } else {
            $rawRuleId = trim($params);
        }

        $rawRuleId = trim($rawRuleId);
        if ($rawRuleId === '') {
            StatusCode::ERR('价格规格不能为空');
        }

        $labelMap = $this->getPriceOptionLabelMap($type);
        $optionIdMap = [];
        foreach ($this->getPriceRules($type) as $rule) {
            foreach ($rule['pro'] ?? [] as $option) {
                $optionIdMap[(string)$option['id']] = true;
            }
        }
        $parts = [];
        foreach (explode('|', $rawRuleId) as $part) {
            $part = trim($part);
            if ($part === '') {
                StatusCode::ERR('价格规格不能包含空值');
            }
            $parts[] = isset($optionIdMap[$part]) ? $part : ($labelMap[$part] ?? $part);
        }

        if (count($parts) !== count(array_unique($parts))) {
            StatusCode::ERR('价格规格不能重复');
        }
        sort($parts, SORT_STRING);
        return $parts;
    }


    protected function getPriceOptionLabelMap(string $type): array
    {
        $map = [];
        foreach ($this->getPriceRules($type) as $rule) {
            foreach ($rule['pro'] ?? [] as $option) {
                $name = trim((string)($option['name'] ?? ''));
                $id = trim((string)($option['id'] ?? ''));
                if ($name !== '' && $id !== '' && !isset($map[$name])) {
                    $map[$name] = $id;
                }
            }
        }
        return $map;
    }


    /**
     * 将任意顺序的规格转换为当前固定组合
     */
    protected function resolvePriceCombo(string|array $params, string $type): array
    {
        $parts = $this->normalizePriceParts($params, $type);
        foreach ($this->getPriceTmp($type) as $combo) {
            $comboParts = $this->normalizePriceParts($combo['ruleid'], $type);
            if ($parts === $comboParts) {
                return $combo;
            }
        }

        StatusCode::ERR('价格规格不正确');
    }


    /**
     * 校验并标准化版本价格输入
     */
    protected function normalizePriceList(array $pricelist, string $type): array
    {
        if ($pricelist === []) {
            return [];
        }

        $result = [];
        $seen = [];
        foreach ($pricelist as $item) {
            if (!is_array($item)) {
                StatusCode::ERR('价格数据格式不正确');
            }

            $ruleid = $item['ruleid'] ?? '';
            $combo = $this->resolvePriceCombo((string)$ruleid, $type);
            if (isset($seen[$combo['ruleid']])) {
                StatusCode::ERR('价格规格不能重复');
            }

            $price = $item['price'] ?? 0;
            $price = $price === '' ? 0 : $price;
            if (!is_numeric($price)) {
                StatusCode::ERR('价格必须是数字');
            }
            $price = round((float)$price, 2);
            if ($price < 0) {
                StatusCode::ERR('计价价格不能小于0');
            }

            $seen[$combo['ruleid']] = true;
            $result[] = [
                'ruleid' => $combo['ruleid'],
                'name' => $combo['name'],
                'price' => $price,
            ];
        }

        return $result;
    }


    /**
     * 查找精确价格；缺失时回退到匹配维度最多的旧价格
     */
    protected function findEffectivePrice(string $requestedRuleid, array $prices, string $type): ?array
    {
        $requestedParts = $this->normalizePriceParts($requestedRuleid, $type);
        $normalizedRows = [];
        $exactMatches = [];

        foreach ($prices as $price) {
            try {
                $parts = $this->normalizePriceParts((string)($price['ruleid'] ?? ''), $type);
            } catch (\RuntimeException) {
                continue;
            }

            $row = [
                'ruleid' => (string)$price['ruleid'],
                'price' => $price['price'],
                'parts' => $parts,
            ];
            $normalizedRows[] = $row;
            if ($parts === $requestedParts) {
                $exactMatches[] = $row;
            }
        }

        if ($exactMatches !== []) {
            return $this->selectPriceMatch($exactMatches, false);
        }

        $candidates = [];
        $maxMatched = 0;
        foreach ($normalizedRows as $row) {
            if ($row['parts'] === [] || array_diff($row['parts'], $requestedParts) !== []) {
                continue;
            }
            $matched = count($row['parts']);
            if ($matched > $maxMatched) {
                $candidates = [$row];
                $maxMatched = $matched;
            } elseif ($matched === $maxMatched) {
                $candidates[] = $row;
            }
        }

        return $candidates === [] ? null : $this->selectPriceMatch($candidates, true);
    }


    protected function selectPriceMatch(array $matches, bool $isFallback): array
    {
        $selectedPrice = null;
        foreach ($matches as $match) {
            if (!is_numeric($match['price'])) {
                StatusCode::ERR('数据库价格格式不正确');
            }
            $price = (float)$match['price'];
            if ($selectedPrice !== null && abs($selectedPrice - $price) > 0.00001) {
                StatusCode::ERR('价格规格存在歧义，请重新配置价格');
            }
            $selectedPrice = $price;
        }

        return [
            'price' => (float)$selectedPrice,
            'matched_ruleid' => (string)$matches[0]['ruleid'],
            'is_fallback' => $isFallback,
        ];
    }


    protected function buildVersionPriceList(string $type, array $prices): array
    {
        $result = [];
        foreach ($this->getPriceTmp($type) as $combo) {
            $match = $this->findEffectivePrice($combo['ruleid'], $prices, $type);
            $result[] = [
                'name' => $combo['name'],
                'ruleid' => $combo['ruleid'],
                'price' => $match['price'] ?? 0.0,
            ];
        }
        return $result;
    }


    /**
     * 1.20 显示成 1.2，整数不带小数位
     */
    protected function formatNumber(float $num) : string
    {
        $str = rtrim(rtrim(number_format($num, 2, '.', ''), '0'), '.');
        return $str === '' ? '0' : $str;
    }


    /**
     * 导入模型
     */
    public function importmodel(int|string $uniacid) : bool
    {
        $data = $this->modalData->getList();

        foreach($data as $v){
            $this->save($uniacid,$v);
        }

        return true;
    }


}
