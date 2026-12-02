<?php

namespace App\Server\Aivideo;

class VideoParams
{

    public const BATCH_DATA_VERSION = 1; // 画布数据版本
    public const MAX_CARDS = 500; // 画布最大卡片数
    public const MAX_PENDING_TASKS = 60; // 画布最大待处理任务数
    public const MAX_VIDEO_TOTAL_DURATION = 60; // 单个视频产品的目标总时长上限

    public const PRODUCT_TYPE_CHAT = 'chat';
    public const PRODUCT_TYPE_AUDIO = 'audio';
    public const PRODUCT_TYPE_SPEECH = 'speech';
    public const PRODUCT_TYPE_VIDEO = 'video';
    public const PRODUCT_TYPE_IMAGE = 'image';
    public const PRODUCT_TYPE_BATCH = 'mix';
    public const PRODUCT_TYPE_CANVAS = 'canvas';
    public const PRODUCT_TYPE_PROJECT = 'project';

    public const PRODUCT_TYPE = [
        self::PRODUCT_TYPE_CHAT,
        self::PRODUCT_TYPE_IMAGE,
        self::PRODUCT_TYPE_AUDIO,
        self::PRODUCT_TYPE_SPEECH,
        self::PRODUCT_TYPE_VIDEO,
    ];

    public const PRODUCT = [
        ['name'=>'文图对话','value'=>self::PRODUCT_TYPE_CHAT],
        ['name'=>'生成图片','value'=>self::PRODUCT_TYPE_IMAGE],
        ['name'=>'生成音频','value'=>self::PRODUCT_TYPE_AUDIO],
        ['name'=>'合成语音','value'=>self::PRODUCT_TYPE_SPEECH],
        ['name'=>'生成视频','value'=>self::PRODUCT_TYPE_VIDEO],
    ];
    
    const VIDEO_MODE_REFERENCE = 'reference';
    const VIDEO_MODE_EDIT = 'edit';
    const VIDEO_MODE_EXTEND = 'extend';
    const VIDEO_MODE_FRAME = 'frame';
    const VIDEO_MODE_FIRSTFRAME = 'firstframe';

    public const MODE = [
        ['name'=>'全能参考','value'=>self::VIDEO_MODE_REFERENCE],
        ['name'=>'视频编辑','value'=>self::VIDEO_MODE_EDIT],
        ['name'=>'视频延长','value'=>self::VIDEO_MODE_EXTEND],
        ['name'=>'按首尾帧','value'=>self::VIDEO_MODE_FRAME],
        ['name'=>'按首帧','value'=>self::VIDEO_MODE_FIRSTFRAME],
    ];

    public const RESOLUTION = [
        ['name'=>'480p','value'=>'480p'],
        ['name'=>'720p','value'=>'720p'],
        ['name'=>'1080p','value'=>'1080p'],
        ['name'=>'4k','value'=>'4k'],
    ];

    public const FORMAT = [
        ['name'=>'mp4','value'=>'mp4'],
        ['name'=>'mov','value'=>'mov'],
    ];

    public const AUDIO_FORMAT = [
        ['name'=>'MP3','value'=>'mp3'],
        ['name'=>'WAV','value'=>'wav'],
        ['name'=>'PCM','value'=>'pcm'],
        ['name'=>'OGG Opus','value'=>'ogg_opus'],
    ];

    public const AUDIO_SAMPLE_RATE = [
        ['name'=>'8 kHz','value'=>8000],
        ['name'=>'16 kHz','value'=>16000],
        ['name'=>'24 kHz','value'=>24000],
        ['name'=>'32 kHz','value'=>32000],
        ['name'=>'40 kHz','value'=>40000],
        ['name'=>'44.1 kHz','value'=>44100],
        ['name'=>'48 kHz','value'=>48000],
    ];

    public const SPEECH_FORMAT = [
        ['name'=>'MP3','value'=>'mp3'],
        ['name'=>'OGG Opus','value'=>'ogg_opus'],
        ['name'=>'PCM','value'=>'pcm'],
    ];

    public const SPEECH_SAMPLE_RATE = [
        ['name'=>'8 kHz','value'=>8000],
        ['name'=>'16 kHz','value'=>16000],
        ['name'=>'22.05 kHz','value'=>22050],
        ['name'=>'24 kHz','value'=>24000],
        ['name'=>'32 kHz','value'=>32000],
        ['name'=>'44.1 kHz','value'=>44100,'isdefault'=>1],
        ['name'=>'48 kHz','value'=>48000],
    ];

    public const SPEECH_SPEAKER = [
        [
            'name'=>'爽快思思',
            'value'=>'zh_female_vv_uranus_bigtts',
            'description'=>'节奏轻快、吐字清晰，适合口播、信息播报和节奏明快的短视频。',
        ],
        [
            'name'=>'湾湾小何',
            'value'=>'zh_female_xiaohe_uranus_bigtts',
            'description'=>'语调自然亲切，表达柔和，适合客服、讲解与日常对话场景。',
        ],
        [
            'name'=>'高冷御姐',
            'value'=>'zh_male_wennuanahu_uranus_bigtts',
            'description'=>'声线冷静克制，适合品牌旁白、知识讲解和氛围感内容。',
        ],
        [
            'name'=>'阳光青年',
            'value'=>'zh_male_wennuanahu_uranus_bigtts',
            'description'=>'语气温暖明朗，适合生活分享、产品介绍和轻快叙事。',
        ],
        [
            'name'=>'北京小爷',
            'value'=>'zh_male_wennuanahu_uranus_bigtts',
            'description'=>'表达松弛自然，适合轻松聊天、趣味内容和口语化表达。',
        ],
        [
            'name'=>'少年梓辛',
            'value'=>'zh_male_wennuanahu_uranus_bigtts',
            'description'=>'声音年轻清晰，适合科普讲解、故事叙述和短视频配音。',
        ],
    ];

    public const SPEECH_TONE = [
        [
            'name'=>'自然',
            'value'=>'natural',
            'prompt'=>'',
        ],
        [
            'name'=>'温柔',
            'value'=>'gentle',
            'prompt'=>'用温柔、轻柔、亲切的语气说',
        ],
        [
            'name'=>'开心',
            'value'=>'happy',
            'prompt'=>'用开心、轻快、充满活力的语气说',
        ],
        [
            'name'=>'悲伤',
            'value'=>'sad',
            'prompt'=>'用悲伤、低落的语气说',
        ],
        [
            'name'=>'愤怒',
            'value'=>'angry',
            'prompt'=>'用愤怒、激动的语气说',
        ],
        [
            'name'=>'撒娇',
            'value'=>'coquettish',
            'prompt'=>'用撒娇、可爱的语气说',
        ],
        [
            'name'=>'低沉',
            'value'=>'low',
            'prompt'=>'用低沉、克制的语气说',
        ],
        [
            'name'=>'激动',
            'value'=>'excited',
            'prompt'=>'用激动、高昂的语气说',
        ],
        [
            'name'=>'严肃',
            'value'=>'serious',
            'prompt'=>'用严肃、郑重的语气说',
        ],
        [
            'name'=>'俏皮',
            'value'=>'playful',
            'prompt'=>'用俏皮、轻松的语气说',
        ],
        [
            'name'=>'耳语',
            'value'=>'whisper',
            'prompt'=>'用轻声耳语的语气说',
        ],
        [
            'name'=>'播音',
            'value'=>'broadcast',
            'prompt'=>'用标准、清晰、专业的播音语气说',
        ],
    ];

    /**
     * 根据固定的情绪语气值取得语音指令，非法值返回 null。
     */
    public static function getSpeechToneInstruction(string $value): ?string
    {
        foreach(self::SPEECH_TONE as $option){
            if($option['value'] === $value){
                return (string)$option['prompt'];
            }
        }
        return null;
    }

    public const LANGUAGE = [
        ['name'=>'中文','value'=>'zh'],
        ['name'=>'英文','value'=>'en'],
    ];

    public const VOICE = [
        ['name'=>'有声','value'=>'on'],
        ['name'=>'无声','value'=>'off'],
    ];

    public const RATIO = [
        ['name'=>'21:9','value'=>'21:9'],
        ['name'=>'16:9','value'=>'16:9'],
        ['name'=>'4:3','value'=>'4:3'],
        ['name'=>'1:1','value'=>'1:1'],
        ['name'=>'3:4','value'=>'3:4'],
        ['name'=>'9:16','value'=>'9:16'],
        ['name'=>'智能比例','value'=>'adaptive'],
    ];

    public const DURATION = [
        ['name'=>'智能时长','value'=>-1],
        ['name'=>'4s','value'=>4],
        ['name'=>'5s','value'=>5],
        ['name'=>'6s','value'=>6],
        ['name'=>'7s','value'=>7],
        ['name'=>'8s','value'=>8],
        ['name'=>'9s','value'=>9],
        ['name'=>'10s','value'=>10],
        ['name'=>'11s','value'=>11],
        ['name'=>'12s','value'=>12],
        ['name'=>'13s','value'=>13],
        ['name'=>'14s','value'=>14],
        ['name'=>'15s','value'=>15],
        ['name'=>'16s','value'=>16],
        ['name'=>'17s','value'=>17],
        ['name'=>'18s','value'=>18],
        ['name'=>'19s','value'=>19],
        ['name'=>'20s','value'=>20],
        ['name'=>'21s','value'=>21],
        ['name'=>'22s','value'=>22],
        ['name'=>'23s','value'=>23],
        ['name'=>'24s','value'=>24],
        ['name'=>'25s','value'=>25],
        ['name'=>'26s','value'=>26],
        ['name'=>'27s','value'=>27],
        ['name'=>'28s','value'=>28],
        ['name'=>'29s','value'=>29],
        ['name'=>'30s','value'=>30],
    ];

    public const IMAGE_MODE_CREATEIMG = 'createimg';
    public const IMAGE_MODE_SPLITIMG = 'splitimg';

    public const IMAGE_MODE = [
        ['name'=>'生成图片','value'=>self::IMAGE_MODE_CREATEIMG],
        ['name'=>'分离图层','value'=>self::IMAGE_MODE_SPLITIMG],
    ];

    public const IMAGE_RATIO = [
        ['name'=>'智能比例','value'=>'adaptive','width'=>'-','height'=>'-'],
        ['name'=>'21:9','value'=>'21:9','width'=>3024,'height'=>1440],
        ['name'=>'16:9','value'=>'16:9','width'=>2560,'height'=>1440],
        ['name'=>'3:2','value'=>'3:2','width'=>2496,'height'=>1664],
        ['name'=>'4:3','value'=>'4:3','width'=>2304,'height'=>1728],
        ['name'=>'1:1','value'=>'1:1','width'=>2048,'height'=>2048],
        ['name'=>'3:4','value'=>'3:4','width'=>1728,'height'=>2304],
        ['name'=>'2:3','value'=>'2:3','width'=>1664,'height'=>2496],
        ['name'=>'9:16','value'=>'9:16','width'=>1440,'height'=>2560],
    ];

    public const IMAGE_RESOLUTION = [
        ['name'=>'1K','value'=>'1K'],
        ['name'=>'1.5K','value'=>'1.5K'],
        ['name'=>'2K','value'=>'2K'],
        ['name'=>'4K','value'=>'4K'],
    ];

    public const DEFAULT_IMAGE_STYLE_ID = 'realistic_photo';
    public const NO_IMAGE_STYLE_ID = '';

    public const COUNT = [
        ['name'=>'1张','value'=>1],
        ['name'=>'2张','value'=>2],
        ['name'=>'3张','value'=>3],
        ['name'=>'4张','value'=>4],
        ['name'=>'5张','value'=>5],
        ['name'=>'6张','value'=>6],
        ['name'=>'7张','value'=>7],
        ['name'=>'8张','value'=>8],
        ['name'=>'9张','value'=>9],
    ];

    public const UPLOAD = [
        ['name'=>'上传视频','value'=>'video'],
        ['name'=>'上传图片','value'=>'image'],
        ['name'=>'上传音频','value'=>'audio'],
        ['name'=>'PDF','value'=>'pdf'],
        ['name'=>'Word','value'=>'word'],
        ['name'=>'Excel','value'=>'excel'],
        ['name'=>'PPT','value'=>'ppt'],
        ['name'=>'其他','value'=>'other'],
    ];

    /**
     * 模型支持的正片时长（排除 -1 智能时长），升序返回。
     *
     * @return array<int, int>
     */
    public static function videoDurationOptions(string $modelId): array
    {
        $options = self::MODEL_CAPABILITIES[$modelId]['duration'] ?? [];
        $values = [];
        foreach (is_array($options) ? $options : [] as $option) {
            $value = intval($option);
            if ($value > 0) {
                $values[] = $value;
            }
        }
        $values = array_values(array_unique($values));
        sort($values);
        return $values;
    }

    /**
     * 将目标总时长拆成当前模型可接受的多个片段时长。
     *
     * @return array<int, int>
     */
    public static function splitVideoDurations(int $duration, string $modelId): array
    {
        $duration = max(1, $duration);
        $options = self::videoDurationOptions($modelId);
        if ($options === []) {
            return [$duration];
        }

        $maxDuration = max($options);
        if ($duration <= $maxDuration) {
            return [self::nearestVideoDuration($duration, $options)];
        }

        $segmentCount = intval(ceil($duration / $maxDuration));
        $remaining = $duration;
        $segments = [];
        for ($index = 0; $index < $segmentCount; $index++) {
            $slots = $segmentCount - $index;
            $target = intval(ceil($remaining / $slots));
            $segment = self::nearestVideoDuration($target, $options);
            $segments[] = $segment;
            $remaining -= $segment;
        }

        return $segments;
    }

    /**
     * @param array<int, int> $options
     */
    private static function nearestVideoDuration(int $target, array $options): int
    {
        $selected = $options[0];
        $distance = abs($selected - $target);
        foreach ($options as $option) {
            $optionDistance = abs($option - $target);
            if ($optionDistance < $distance || ($optionDistance === $distance && $option > $selected)) {
                $selected = $option;
                $distance = $optionDistance;
            }
        }
        return $selected;
    }



    /**
     * 按模型版本筛选可用选项
     * @param string $modelId 模型版本 id
     * @return array 形如 ['mode' => [...], 'resolution' => [...], ...]
     */
    public static function getAvailableOptions(string $modelId,string $product_type): array
    {
        $caps = self::MODEL_CAPABILITIES[$modelId] ?? [];

        $format = [];
        if($product_type == self::PRODUCT_TYPE_AUDIO){
            $format = self::AUDIO_FORMAT;
        }elseif($product_type == self::PRODUCT_TYPE_SPEECH){
            $format = self::SPEECH_FORMAT;
        }else{
            $format = self::FORMAT;
        }

        $mode = [];
        if($product_type == self::PRODUCT_TYPE_IMAGE){
            $mode = self::IMAGE_MODE;
        }elseif($product_type == self::PRODUCT_TYPE_VIDEO){
            $mode = self::MODE;
        }

        $resolution = [];
        if($product_type == self::PRODUCT_TYPE_IMAGE){
            $resolution = self::IMAGE_RESOLUTION;
        }elseif($product_type == self::PRODUCT_TYPE_VIDEO){
            $resolution = self::RESOLUTION;
        }

        $ratio = [];
        if($product_type == self::PRODUCT_TYPE_IMAGE){
            $ratio = self::IMAGE_RATIO;
        }elseif($product_type == self::PRODUCT_TYPE_VIDEO){
            $ratio = self::RATIO;
        }

        $sample_rate = [];
        if($product_type == self::PRODUCT_TYPE_AUDIO){
            $sample_rate = self::AUDIO_SAMPLE_RATE;
        }elseif($product_type == self::PRODUCT_TYPE_SPEECH){
            $sample_rate = self::SPEECH_SAMPLE_RATE;
        }

        // 先使用默认的，选择的时候会调用全部界面选项
        $speaker = [];
        if($product_type == self::PRODUCT_TYPE_SPEECH){
            $speaker = self::SPEECH_SPEAKER;
        }

        $speechTone = [];
        if($product_type == self::PRODUCT_TYPE_SPEECH && !empty($caps['speech_tone'])){
            $speechTone = self::SPEECH_TONE;
        }

        return [
            'mode'       => self::filter($mode,       $caps['mode']       ?? null),
            'resolution' => self::filter($resolution, $caps['resolution'] ?? null),
            'format'     => self::filter($format,     $caps['format']     ?? null),
            'language'   => self::filter(self::LANGUAGE,   $caps['language']   ?? null),
            'voice'      => self::filter(self::VOICE,      $caps['voice']      ?? null),
            'ratio'      => self::filter($ratio,      $caps['ratio']      ?? null),
            'duration'   => self::filter(self::DURATION,   $caps['duration']   ?? null),
            'count'      => self::filter(self::COUNT, $caps['count'] ?? null),
            'upload'     => self::filter(self::UPLOAD, $caps['upload'] ?? null),
            'sample_rate' => self::filter($sample_rate, $caps['sample_rate'] ?? null),
            'thinking' => false,
            'stream'     => $caps['stream']     ?? false,
            'speaker' => $speaker,
            'speech_tone' => $speechTone,

            'maxtext' => $caps['maxtext'] ?? 0,
            'maximage' => $caps['maximage'] ?? 0,
            'maximagesize' => $caps['maximagesize'] ?? 0,
            'imagepix' => $caps['imagepix'] ?? [0,0],
            'imageratio' => $caps['imageratio'] ?? [0,0],
            'maxvideo' => $caps['maxvideo'] ?? 0,
            'maxvideosize' => $caps['maxvideosize'] ?? 0,
            'videoduration' => $caps['videoduration'] ?? [0,0],

        ];
    }



    public const MODEL_CAPABILITIES  = [
        'doubao-seedance-2-5-260628' => [
            'isvideo' => 1,
            'isimage' => 0,
            'mode' => ['reference','edit','extend','frame'],
            'resolution' => ['480p','720p','1080p'],
            'format' => ['mp4','mov'],
            'language' => ['zh','en'],
            'voice' => ['on','off'],
            'ratio' => null,
            'duration' => [-1,4,5,6,7,8,9,10,11,12,13,14,15,16,17,18,19,20,21,22,23,24,25,26,27,28,29,30],
            'count' => [1],
            'upload' => ['video','image','audio'],
            'maxtext' => 500,
            'maximage' => 30,
            'maximagesize' => 10*1024,
            'imagepix' => [300,6000],
            'imageratio' => [0.4,2.5],
            'maxvideo' => 10,
            'maxvideosize' => 200*1024,
            'videoduration' => [2,30],
        ],
        'doubao-seedance-2-0-260128' => [
            'isvideo' => 1,
            'isimage' => 0,
            'mode' => ['reference','frame'],
            'resolution' => ['480p','720p','1080p','4k'],
            'format' => ['mp4'],
            'language' => ['zh','en'],
            'voice' => ['on','off'],
            'ratio' => null,
            'duration' => [-1,4,5,6,7,8,9,10,11,12,13,14,15],
            'count' => [1],
            'upload' => ['video','image','audio'], 
            'maxtext' => 500,
            'maximage' => 9,
            'maximagesize' => 10*1024,
            'imagepix' => [300,6000],
            'imageratio' => [0.4,2.5],
            'maxvideo' => 3,
            'maxvideosize' => 200*1024,
            'videoduration' => [2,15],
        ],
        'doubao-seedance-2-0-mini-260615' => [
            'isvideo' => 1,
            'isimage' => 0,
            'mode' => ['reference','frame'],
            'resolution' => ['480p','720p'],
            'format' => ['mp4'],
            'language' => ['zh','en'],
            'voice' => ['on','off'],
            'ratio' => null,
            'duration' => [-1,4,5,6,7,8,9,10,11,12,13,14,15],
            'count' => [1],
            'upload' => ['video','image','audio'], 
            'maxtext' => 500,
            'maximage' => 9,
            'maximagesize' => 10*1024,
            'imagepix' => [300,6000],
            'imageratio' => [0.4,2.5],
            'maxvideo' => 3,
            'maxvideosize' => 200*1024,
            'videoduration' => [2,15],
        ],
        'doubao-seedance-2-0-fast-260128' => [
            'isvideo' => 1,
            'isimage' => 0,
            'mode' => ['reference','frame'],
            'resolution' => ['480p','720p'],
            'format' => ['mp4'],
            'language' => ['zh','en'],
            'voice' => ['on','off'],
            'ratio' => null,
            'duration' => [-1,4,5,6,7,8,9,10,11,12,13,14,15],
            'count' => [1],
            'upload' => ['video','image','audio'], 
            'maxtext' => 500,
            'maximage' => 9,
            'maximagesize' => 10*1024,
            'imagepix' => [300,6000],
            'imageratio' => [0.4,2.5],
            'maxvideo' => 3,
            'maxvideosize' => 200*1024,
            'videoduration' => [2,15],
        ],
        'doubao-seedream-5-5-261028' => [
            'isvideo' => 0,
            'isimage' => 1,
            'mode' => ['createimg','splitimg'],
            'ratio' => null,
            'resolution' => ['1K','1.5K','2K'],
            'stream' => false,
            'voice' => [],
            'count' => [1],
            'upload' => ['image'], 
            'duration' => [],
            'maxtext' => 300,
            'maximage' => 10,
            'maximagesize' => 30*1024,
            'imagepix' => [14,6000],
            'imageratio' => [0.06,16],
            'maxvideo' => -1,
        ],
        'doubao-seedream-5-0-pro-260628' => [
            'isvideo' => 0,
            'isimage' => 1,
            'mode' => ['createimg','splitimg'],
            'ratio' => null,
            'resolution' => ['1K','1.5K','2K'],
            'stream' => false,
            'voice' => [],
            'count' => [1],
            'upload' => ['image'], 
            'duration' => [],
            'maxtext' => 300,
            'maximage' => 10,
            'maximagesize' => 30*1024,
            'imagepix' => [14,6000],
            'imageratio' => [0.06,16],
            'maxvideo' => -1,
        ],
        'doubao-seedream-5-0-flash-260915' => [
            'isvideo' => 0,
            'isimage' => 1,
            'mode' => ['createimg','splitimg'],
            'ratio' => null,
            'resolution' => ['1K','1.5K','2K'],
            'stream' => false,
            'voice' => [],
            'count' => [1],
            'upload' => ['image'],
            'duration' => [],
            'maxtext' => 300,
            'maximage' => 10,
            'maximagesize' => 30*1024,
            'imagepix' => [14,6000],
            'imageratio' => [0.06,16],
            'maxvideo' => -1,
        ],
        'doubao-seedream-4-0-250828' => [
            'isvideo' => 0,
            'isimage' => 1,
            'mode' => ['createimg'],
            'ratio' => null,
            'resolution' => ['2K','4K'],
            'stream' => true,
            'voice' => [],
            'count' => [1,2,3,4,5,6,7,8,9],
            'upload' => ['image'],
            'duration' => [],
            'maxtext' => 300,
            'maximage' => 10,
            'maximagesize' => 30*1024,
            'imagepix' => [14,6000],
            'imageratio' => [0.06,16],
            'maxvideo' => -1,
        ],
        'doubao-seedream-4-0' => [
            'isvideo' => 0,
            'isimage' => 1,
            'mode' => ['createimg'],
            'ratio' => null,
            'resolution' => ['2K','4K'],
            'stream' => true,
            'voice' => [],
            'upload' => ['image'],
            'duration' => [],
            'maxtext' => 300,
            'maximage' => 10,
            'maximagesize' => 30*1024,
            'imagepix' => [14,6000],
            'imageratio' => [0.06,16],
            'maxvideo' => -1,
        ],
        'deepseek-v4-1-flash-261017' => [
            'isvideo' => 0,
            'isimage' => 0,
            'ischat' => 1,
            'thinking' => 1,
            'stream' => 1,
            'voice' => [],
            'upload' => ['image','pdf','word','excel','ppt','other'],
            'duration' => [],
            'maxtext' => 0,
            'maxvideo' => -1,
        ],
        'deepseek-v4-1-flash-economy-261017' => [
            'isvideo' => 0,
            'isimage' => 0,
            'ischat' => 1,
            'thinking' => 1,
            'voice' => [],
            'stream' => ['image','pdf','word','excel','ppt','other'],
            'duration' => [],
            'maxtext' => 0,
            'maxvideo' => -1,
        ],
        'deepseek-flash' => [
            'isvideo' => 0,
            'isimage' => 0,
            'ischat' => 1,
            'thinking' => 1,
            'stream' => 1,
            'voice' => [],
            'vision' => 1,
            'upload' => ['image','pdf','word','excel','ppt','other'],
            'duration' => [],
            'maxtext' => 0,
            'maxvideo' => -1,
        ],
        'deepseek-v4-flash' => [
            'isvideo' => 0,
            'isimage' => 0,
            'ischat' => 1,
            'thinking' => 1,
            'stream' => 1,
            'vision' => 1,
            'voice' => [],
            'upload' => ['image','pdf','word','excel','ppt','other'],
            'duration' => [],
            'maxtext' => 0,
            'maxvideo' => -1,
        ],
        'deepseek-v4-pro' => [
            'isvideo' => 0,
            'isimage' => 0,
            'ischat' => 1,
            'thinking' => 1,
            'stream' => 1,
            'vision' => 0,
            'voice' => [],
            'upload' => [],
            'duration' => [],
            'maxtext' => 0,
            'maxvideo' => -1,
        ],
        'seed-tts-2.0' => [
            'isvideo' => 0,
            'isimage' => 0,
            'isspeech' => 1,
            'speech_tone' => 1,
            'voice' => [],
            'format' => ['mp3','ogg_opus','pcm'],
            'sample_rate' => [8000,16000,22050,24000,32000,44100,48000],
            'stream' => 1,
            'duration' => [],
            'maxtext' => 0,
            'maxvideo' => -1,
        ],
        'seed-tts-1.0' => [
            'isvideo' => 0,
            'isimage' => 0,
            'isspeech' => 1,
            'voice' => [],
            'format' => ['mp3','ogg_opus','pcm'],
            'sample_rate' => [8000,16000,22050,24000,32000,44100,48000],
            'stream' => 1,
            'duration' => [],
            'maxtext' => 0,
            'maxvideo' => -1,
        ],
        'seed-tts-1.0-concurr' => [
            'isvideo' => 0,
            'isimage' => 0,
            'isspeech' => 1,
            'voice' => [],
            'format' => ['mp3','ogg_opus','pcm'],
            'sample_rate' => [8000,16000,22050,24000,32000,44100,48000],
            'stream' => 1,
            'duration' => [],
            'maxtext' => 0,
            'maxvideo' => -1,
        ],
        'seed-audio-1.0' => [
            'isvideo' => 0,
            'isimage' => 0,
            'isaudio' => 1,
            'voice' => [],
            'format' => ['mp3','wav','pcm','ogg_opus'],
            'duration' => [],
            'maxtext' => 0,
            'maxvideo' => -1,
        ],
        'doubao-seed-tts-2-0' => [
            'isvideo' => 0,
            'isimage' => 0,
            'isaudio' => 0,
            'isspeech' => 1,
            'speech_tone' => 1,
            'voice' => [],
            'format' => ['mp3','ogg_opus','pcm'],
            'sample_rate' => [8000,16000,22050,24000,32000,44100,48000],
            'stream' => 1,
            'duration' => [],
            'maxtext' => 0,
            'maxvideo' => -1,
        ],
        'seed-tts-2-0' => [
            'isvideo' => 0,
            'isimage' => 0,
            'isaudio' => 0,
            'isspeech' => 1,
            'speech_tone' => 1,
            'voice' => [],
            'format' => ['mp3','ogg_opus','pcm'],
            'sample_rate' => [8000,16000,22050,24000,32000,44100,48000],
            'stream' => 1,
            'duration' => [],
            'maxtext' => 0,
            'maxvideo' => -1,
        ],
    ];


    /**
     * 白名单过滤：$allowed 为 null 表示全部允许
     */
    private static function filter(array $options, ?array $allowed): array
    {
        if ($allowed === null) {
            return $options;  // 该维度全部允许
        }
        if($allowed === []){
            return []; // 该维度全部不允许
        }
        return array_values(array_filter(
            $options,
            fn(array $opt): bool => in_array($opt['value'], $allowed, true)
        ));
    }


}
