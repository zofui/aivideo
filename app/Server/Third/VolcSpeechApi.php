<?php

declare(strict_types = 1);

namespace App\Server\Third;

use App\Common\StatusCode;
use App\Server\Aivideo\VideoParams;
use GuzzleHttp\Exception\GuzzleException;
use Hyperf\Di\Annotation\Inject;
use Hyperf\Guzzle\ClientFactory;
use Psr\Http\Message\ResponseInterface;

/**
 * 豆包语音合成 HTTP Chunked/SSE 单向流式 V3。
 */
class VolcSpeechApi
{

    private const API_URL = 'https://openspeech.bytedance.com/api/v3/tts/unidirectional';
    private const API_URL_PLAN = 'https://openspeech.bytedance.com/api/v3/plan/tts/unidirectional';

    private const AUDIO_FORMATS = ['mp3', 'ogg_opus', 'pcm'];

    private const SAMPLE_RATES = [8000, 16000, 22050, 24000, 32000, 44100, 48000];

    private const SPEECH_MODEL_STANDARD = 'seed-tts-2.0-standard';

    private const SPEECH_MODEL_EXPRESSIVE = 'seed-tts-2.0-expressive';

    #[Inject]
    protected ClientFactory $clientFactory;

    /**
     * @param callable(int, array<string, mixed>): void|null $onEvent
     * @return array<string, mixed>
     */
    public function generate(array $data, ?callable $onEvent = null): array
    {
        $apiKey = trim((string)($data['apikey'] ?? $data['api_key'] ?? ''));
        if($apiKey === ''){
            StatusCode::ERR('语音合成API Key不能为空');
        }

        $resourceId = trim((string)($data['resource_id'] ?? $data['model'] ?? ''));
        if($resourceId === ''){
            StatusCode::ERR('语音合成资源ID不能为空');
        }

        $payload = $this->buildPayload($data,$resourceId);
        $requestId = trim((string)($data['request_id'] ?? ''));
        if($requestId === ''){
            $requestId = 'aiwork-'.bin2hex(random_bytes(16));
        }

        $apiUrl = $data['acctype'] === 'plan' ? self::API_URL_PLAN : self::API_URL;
        $response = $this->request($apiKey,$resourceId,$requestId,$payload,$apiUrl);
        $data = $this->consumeStream($response,$onEvent);
        //file_put_contents(BASE_PATH."/runtime/volcspeech.log", var_export($data, true).PHP_EOL, FILE_APPEND);
        return $data;
    }


    public function testConnection(array $data): array
    {
        $status = true;
        $message = '连接正常';
        try{
            $request = [
                'api_key' => $data['api_key'],
                'acctype' => $data['acctype'],
                'model' => $data['model'],
                'text' => '1',
                'speaker' => 'zh_female_vv_uranus_bigtts',
                'format' => 'mp3',
                'sample_rate' => 24000,
            ];
            $this->generate($request);
        }catch(\Throwable $e){
            $message = $e->getMessage();
            StatusCode::ERR($message);
        }
        return [
            'status' => $status,
            'message' => $message,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPayload(array $data, string $resourceId): array
    {
        $text = trim((string)($data['text'] ?? $data['text_prompt'] ?? $data['prompt'] ?? ''));
        $ssml = trim((string)($data['ssml'] ?? ''));
        if($text === '' && $ssml === ''){
            StatusCode::ERR('语音合成文本不能为空');
        }

        $speaker = trim((string)($data['speaker'] ?? ''));
        if($speaker === ''){
            StatusCode::ERR('语音合成音色ID不能为空');
        }

        $audioConfig = is_array($data['audio_config'] ?? null) ? $data['audio_config'] : [];
        $format = strtolower(trim((string)($data['format'] ?? $audioConfig['format'] ?? 'mp3')));
        if(!in_array($format,self::AUDIO_FORMATS,true)){
            StatusCode::ERR('语音合成格式仅支持 mp3、ogg_opus、pcm');
        }
        $sampleRate = intval($data['sample_rate'] ?? $audioConfig['sample_rate'] ?? 24000);
        if(!in_array($sampleRate,self::SAMPLE_RATES,true)){
            StatusCode::ERR('语音合成采样率不正确');
        }

        $audioParams = [
            'format' => $format,
            'sample_rate' => $sampleRate,
        ];
        foreach([
            'emotion',
            'emotion_scale',
            'speech_rate',
            'loudness_rate',
            'enable_timestamp',
        ] as $field){
            if(array_key_exists($field,$data)){
                $audioParams[$field] = $data[$field];
            }elseif(array_key_exists($field,$audioConfig)){
                $audioParams[$field] = $audioConfig[$field];
            }
        }
        foreach(['speech_rate','loudness_rate','emotion_scale'] as $field){
            if(isset($audioParams[$field])){
                if(!is_numeric($audioParams[$field])){
                    StatusCode::ERR($field.'必须是数字');
                }
                $audioParams[$field] = intval($audioParams[$field]);
            }
        }
        if(isset($audioParams['speech_rate'])
            && ($audioParams['speech_rate'] < -50 || $audioParams['speech_rate'] > 100)){
            StatusCode::ERR('语音合成语速超出允许范围');
        }
        if(isset($audioParams['loudness_rate'])
            && ($audioParams['loudness_rate'] < -50 || $audioParams['loudness_rate'] > 100)){
            StatusCode::ERR('语音合成音量超出允许范围');
        }
        if(isset($audioParams['emotion_scale'])
            && ($audioParams['emotion_scale'] < 1 || $audioParams['emotion_scale'] > 5)){
            StatusCode::ERR('语音合成情感强度超出允许范围');
        }
        $enableSubtitle = $this->isEnabled(
            $data['enable_subtitle']
            ?? $audioConfig['enable_subtitle']
            ?? false
        );
        if($enableSubtitle){
            if(str_contains($resourceId,'-1.0')){
                $audioParams['enable_timestamp'] = true;
            }else{
                $audioParams['enable_subtitle'] = true;
            }
        }

        $params = [
            'speaker' => $speaker,
            'audio_params' => $audioParams,
        ];
        if($ssml !== ''){
            $params['ssml'] = $ssml;
        }else{
            $params['text'] = $text;
        }

        $additionsInput = $data['additions'] ?? [];
        if(is_string($additionsInput)){
            $decodedAdditions = json_decode($additionsInput,true);
            $additions = is_array($decodedAdditions) ? $decodedAdditions : [];
        }else{
            $additions = is_array($additionsInput) ? $additionsInput : [];
        }
        $speechToneInstruction = $this->resolveSpeechToneInstruction($data);
        if($speechToneInstruction !== '' && !$this->isSpeechTwo($resourceId)){
            StatusCode::ERR('当前语音模型不支持情绪语气控制');
        }
        if($speechToneInstruction !== ''){
            $additions['context_texts'] = [$speechToneInstruction];
        }
        if($this->hasCotTags($text) && !array_key_exists('use_tag_parser',$additions)){
            $additions['use_tag_parser'] = true;
        }
        if($this->isSpeechTwo($resourceId)){
            $expressive = $this->hasCotTags($text)
                || $this->hasContextTexts($additions)
                || $this->isEnabled($additions['use_tag_parser'] ?? false);
            $params['model'] = $expressive
                ? self::SPEECH_MODEL_EXPRESSIVE
                : self::SPEECH_MODEL_STANDARD;
        }
        $pitchRate = intval($data['pitch_rate'] ?? $audioConfig['pitch_rate'] ?? 0);
        if($pitchRate !== 0){
            if($pitchRate < -12 || $pitchRate > 12){
                StatusCode::ERR('语音合成音调超出允许范围');
            }
            $additions['post_process'] = array_merge(
                is_array($additions['post_process'] ?? null) ? $additions['post_process'] : [],
                ['pitch' => $pitchRate]
            );
        }

        $watermark = is_array($data['watermark'] ?? null) ? $data['watermark'] : [];
        if(array_key_exists('aigc_watermark',$watermark)){
            $additions['aigc_watermark'] = $this->isEnabled($watermark['aigc_watermark']);
        }
        if(is_array($watermark['aigc_metadata'] ?? null)){
            $metadata = $watermark['aigc_metadata'];
            $additions['aigc_metadata'] = [
                'enable' => $this->isEnabled($metadata['enable'] ?? false),
            ];
            foreach(['content_producer','produce_id','content_propagator','propagate_id'] as $field){
                if(isset($metadata[$field]) && is_scalar($metadata[$field])){
                    $additions['aigc_metadata'][$field] = trim((string)$metadata[$field]);
                }
            }
        }
        if($additions !== []){
            $encodedAdditions = json_encode(
                $additions,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );
            if($encodedAdditions === false){
                StatusCode::ERR('语音合成自定义参数编码失败');
            }
            $params['additions'] = $encodedAdditions;
        }

        if(is_array($data['mix_speaker'] ?? null)){
            $params['mix_speaker'] = $data['mix_speaker'];
        }

        $payload = [
            'req_params' => $params,
        ];
        if(is_array($data['user'] ?? null)){
            $payload['user'] = $data['user'];
        }elseif(trim((string)($data['user_uid'] ?? '')) !== ''){
            $payload['user'] = [
                'uid' => trim((string)$data['user_uid']),
            ];
        }
        return $payload;
    }

    /**
     * req_params.model 仅对声音复刻 2.0 生效。
     */
    private function isSpeechTwo(string $resourceId): bool
    {
        return preg_match(
            '/^(?:doubao-)?(?:seed-tts|seed-icl)-2[.-]0(?:-(?:standard|expressive))?$/i',
            $resourceId
        ) === 1;
    }

    private function hasCotTags(string $text): bool
    {
        return preg_match('/<cot\b[^>]*>.*?<\/cot>/is',$text) === 1;
    }

    private function hasContextTexts(array $additions): bool
    {
        $contextTexts = $additions['context_texts'] ?? null;
        if(is_string($contextTexts)){
            return trim($contextTexts) !== '';
        }
        if(!is_array($contextTexts)){
            return false;
        }
        foreach($contextTexts as $contextText){
            return is_scalar($contextText) && trim((string)$contextText) !== '';
        }
        return false;
    }

    private function resolveSpeechToneInstruction(array $data): string
    {
        $speechTone = trim((string)($data['speech_tone'] ?? ''));
        $instruction = '';
        if($speechTone !== ''){
            $instruction = VideoParams::getSpeechToneInstruction($speechTone);
            if($instruction === null){
                StatusCode::ERR('语音情绪语气参数不正确');
            }
        }

        $customTone = trim((string)($data['speech_tone_custom'] ?? ''));
        if($customTone !== ''){
            if(mb_strlen($customTone) > 120){
                StatusCode::ERR('自定义情绪语气不能超过120个字符');
            }
            return $customTone;
        }
        return $instruction;
    }

    private function isEnabled(mixed $value): bool
    {
        if(is_bool($value)){
            return $value;
        }
        return in_array($value,[1,'1','true','on'],true);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function request(
        string $apiKey,
        string $resourceId,
        string $requestId,
        array $payload,
        string $apiUrl
    ): ResponseInterface {
        try{
            
            $client = $this->clientFactory->create(['debug' => false]);
            $headers = [
                'X-Api-Key' => $apiKey,
                // 固定传这个，和模型id不一样
                'X-Api-Resource-Id' => $resourceId,
                'X-Api-Request-Id' => $requestId,
                'X-Control-Require-Usage-Tokens-Return' => '*',
                'Content-Type' => 'application/json',
                //'Accept' => 'text/event-stream',
            ];
            //var_dump($apiUrl,$headers,$payload);
            return $client->request('POST',$apiUrl,[
                'headers' => $headers,
                'json' => $payload,
                'connect_timeout' => 10,
                'timeout' => 300,
                'http_errors' => false,
                'stream' => true,
            ]);
        }catch(GuzzleException $e){
            StatusCode::ERR('语音合成请求失败：'.$e->getMessage());
        }
    }

    /**
     * @param callable(int, array<string, mixed>): void|null $onEvent
     * @return array<string, mixed>
     */
    private function consumeStream(ResponseInterface $response, ?callable $onEvent): array
    {
        $statusCode = $response->getStatusCode();
        $body = $response->getBody();
        if($statusCode < 200 || $statusCode >= 300){
            $raw = '';
            while(!$body->eof()){
                $raw .= $body->read(8192);
            }
            $result = json_decode($raw,true);
            $message = is_array($result)
                ? trim((string)($result['message'] ?? $result['error']['message'] ?? $result['header']['message'] ?? ''))
                : '';
            StatusCode::ERR(
                '语音合成接口请求失败：HTTP '.$statusCode
                .($message !== '' ? '，'.$message : '')
            );
        }

        $audio = fopen('php://temp/maxmemory:5242880','w+b');
        if($audio === false){
            StatusCode::ERR('无法创建语音合成临时文件');
        }
        $buffer = '';
        $sentences = [];
        $usage = [];
        $finished = false;
        $mode = null;

        try{
            while(!$body->eof()){
                $chunk = $body->read(8192);
                if($chunk === ''){
                    continue;
                }
                $buffer .= $chunk;
                $buffer = str_replace(["\r\n","\r"],"\n",$buffer);

                if($mode === null){
                    if(str_contains($buffer,'event:') || preg_match('/^\s*data:/m',$buffer)){
                        $mode = 'sse';
                    }elseif(str_contains($buffer,'{')){
                        $mode = 'json';
                    }
                }

                if($mode === 'sse'){
                    while(($end = strpos($buffer,"\n\n")) !== false){
                        $block = substr($buffer,0,$end);
                        $buffer = substr($buffer,$end + 2);
                        $state = $this->handleSseBlock($block,$audio,$sentences,$usage,$onEvent);
                        if($state === 'finished'){
                            $finished = true;
                        }
                    }
                }elseif($mode === 'json'){
                    $this->consumeJsonObjects($buffer,$audio,$sentences,$usage,$onEvent,$finished);
                }
            }
            if(trim($buffer) !== ''){
                if($mode === 'sse'){
                    $state = $this->handleSseBlock($buffer,$audio,$sentences,$usage,$onEvent);
                    if($state === 'finished'){
                        $finished = true;
                    }
                }else{
                    $this->consumeJsonObjects($buffer,$audio,$sentences,$usage,$onEvent,$finished);
                }
            }
            rewind($audio);
            $binary = stream_get_contents($audio);
            if($binary === false || $binary === ''){
                StatusCode::ERR('语音合成未返回音频数据');
            }
        }finally{
            fclose($audio);
        }

        $duration = 0.0;
        foreach($sentences as $sentence){
            foreach(($sentence['words'] ?? []) as $word){
                $endTime = (float)($word['endTime'] ?? $word['end_time'] ?? 0);
                if($endTime > $duration){
                    $duration = $endTime;
                }
            }
        }

        return [
            'audio' => base64_encode($binary),
            'usage' => $usage,
            'sentences' => $sentences,
            'duration' => $duration,
            'finished' => $finished,
            'logid' => $response->getHeaderLine('X-Tt-Logid'),
        ];
    }

    /**
     * @param resource $audio
     * @param array<int, array<string, mixed>> $sentences
     * @param array<string, mixed> $usage
     * @param callable(int, array<string, mixed>): void|null $onEvent
     */
    private function consumeJsonObjects(
        string &$buffer,
        $audio,
        array &$sentences,
        array &$usage,
        ?callable $onEvent,
        bool &$finished
    ): void {
        while(true){
            $value = $this->extractJsonObject($buffer);
            if($value === null){
                break;
            }
            $isList = array_keys($value) === range(0,count($value) - 1);
            if($isList){
                foreach($value as $item){
                    if(!is_array($item)){
                        continue;
                    }
                    $state = $this->handleStreamEvent(0,$item,$audio,$sentences,$usage,$onEvent);
                    if($state === 'finished'){
                        $finished = true;
                    }
                }
                continue;
            }
            $state = $this->handleStreamEvent(0,$value,$audio,$sentences,$usage,$onEvent);
            if($state === 'finished'){
                $finished = true;
            }
        }
    }

    /**
     * 从 HTTP Chunked 数据中提取一个完整 JSON object。
     *
     * @return array<string|int, mixed>|null
     */
    private function extractJsonObject(string &$buffer): ?array
    {
        $buffer = ltrim($buffer);
        $start = strpos($buffer,'{');
        if($start === false){
            return null;
        }
        if($start > 0){
            $buffer = substr($buffer,$start);
        }

        $depth = 0;
        $inString = false;
        $escaped = false;
        $length = strlen($buffer);
        for($i = 0; $i < $length; $i++){
            $char = $buffer[$i];
            if($inString){
                if($escaped){
                    $escaped = false;
                }elseif($char === '\\'){
                    $escaped = true;
                }elseif($char === '"'){
                    $inString = false;
                }
                continue;
            }
            if($char === '"'){
                $inString = true;
            }elseif($char === '{'){
                $depth++;
            }elseif($char === '}'){
                $depth--;
                if($depth === 0){
                    $json = substr($buffer,0,$i + 1);
                    $buffer = substr($buffer,$i + 1);
                    $result = json_decode($json,true);
                    if(!is_array($result)){
                        StatusCode::ERR('语音合成流式响应JSON格式不正确');
                    }
                    return $result;
                }
            }
        }
        return null;
    }

    /**
     * @param resource $audio
     * @param array<int, array<string, mixed>> $sentences
     * @param array<string, mixed> $usage
     * @param callable(int, array<string, mixed>): void|null $onEvent
     */
    private function handleSseBlock(
        string $block,
        $audio,
        array &$sentences,
        array &$usage,
        ?callable $onEvent
    ): string {
        $eventId = 0;
        $dataLines = [];
        foreach(explode("\n",$block) as $line){
            if(str_starts_with($line,'event:')){
                $eventId = intval(trim(substr($line,6)));
            }elseif(str_starts_with($line,'data:')){
                $dataLines[] = ltrim(substr($line,5));
            }
        }
        if($dataLines === []){
            return '';
        }

        $payload = trim(implode("\n",$dataLines));
        if($payload === '' || $payload === '[DONE]'){
            return '';
        }
        $result = json_decode($payload,true);
        if(!is_array($result)){
            StatusCode::ERR('语音合成流式响应格式不正确');
        }
        if($onEvent !== null){
            $onEvent($eventId,$result);
        }
        return $this->handleStreamEvent($eventId,$result,$audio,$sentences,$usage,null);
    }

    /**
     * @param resource $audio
     * @param array<int, array<string, mixed>> $sentences
     * @param array<string, mixed> $usage
     * @param callable(int, array<string, mixed>): void|null $onEvent
     */
    private function handleStreamEvent(
        int $eventId,
        array $result,
        $audio,
        array &$sentences,
        array &$usage,
        ?callable $onEvent
    ): string {
        if($onEvent !== null){
            $onEvent($eventId,$result);
        }

        $header = is_array($result['header'] ?? null) ? $result['header'] : [];
        $payload = is_array($result['payload'] ?? null) ? $result['payload'] : [];
        $code = intval($result['code'] ?? $header['code'] ?? 0);
        if($code !== 0 && $code !== 20000000){
            $message = trim((string)(
                $result['message']
                ?? $header['message']
                ?? $payload['message']
                ?? '语音合成失败'
            ));
            StatusCode::ERR('语音合成失败：'.$message);
        }
        $eventUsage = $result['usage'] ?? $payload['usage'] ?? null;
        if(is_array($eventUsage)){
            $usage = array_merge($usage,$eventUsage);
        }
        $sentence = $result['sentence'] ?? $payload['sentence'] ?? null;
        if(is_array($sentence)){
            $sentences[] = $sentence;
        }
        $audioData = $result['data'] ?? $payload['data'] ?? $payload['audio'] ?? null;
        if(is_array($audioData)){
            $audioData = $audioData['audio'] ?? $audioData['data'] ?? null;
        }
        if(($eventId === 352 || $eventId === 0) && is_string($audioData) && $audioData !== ''){
            $binary = base64_decode($audioData,true);
            if($binary === false){
                StatusCode::ERR('语音合成返回的Base64音频数据不正确');
            }
            if($binary !== ''){
                fwrite($audio,$binary);
            }
        }
        if($eventId === 152 || $code === 20000000){
            return 'finished';
        }
        if($eventId === 153){
            StatusCode::ERR('语音合成会话失败：'.trim((string)(
                $result['message'] ?? $header['message'] ?? ''
            )));
        }
        return '';
    }
}
