<?php

declare(strict_types=1);

namespace App\Server\Sms;

use Hyperf\Di\Annotation\Inject;
use App\Common\Util;
use App\Common\StatusCode;

use App\Server\Settings\SettingServer;

class LlSms
{
    #[Inject()]
    protected Util $util;

    #[Inject()]
    protected SettingServer $settingServer;


    public $api = 'https://apis.shlianlu.com/sms/trade/personal/send';


    /**
     * 发送联麓短信
     *
     * @param array $params 必填键：llid,llacc,llpass,tel,llsign
     * @param array $temparr 模板变量，如 ['name' => '张三']
     * @param string $tempstr 模板字符串，如 '您好 ${name}'
     */
    public function send($uniacid,array $data): bool
    {

        $settings = $this->settingServer->getSettings($uniacid,'message');

        if(empty($settings['llid'])){
            StatusCode::ERR('未设置联麓短信ID');
        }
        if(empty($settings['llappid'])){
            StatusCode::ERR('未设置联麓短信AppID');
        }
        if(empty($settings['llkey'])){
            StatusCode::ERR('未设置联麓短信Key');
        }
        if(empty($data['tel'])){
            StatusCode::ERR('未设置手机号');
        }
        if(empty($data['tempid'])){
            StatusCode::ERR('未设置模板ID');
        }
        
        $TemplateParamSet = [];
        if(!empty($data['params'])){
            foreach($data['params'] as $k => $v){
                $TemplateParamSet[] = $v;
            }
        }

        if(is_array($data['tel'])){
            $tel = $data['tel'];
        }else{
            $tel = [$data['tel']];
        }
        $postdata = [
            'MchId' => (string) $settings['llid'],
            'AppId' => (string) $settings['llappid'],
            'Version' => '1.2.0',
            'Type' => '3',
            'TimeStamp' => time()*1000,
            'SignType' => 'MD5',
            'PhoneNumberSet' => $tel,
            'TemplateId' => $data['tempid'],
            'TemplateParamSet' => $TemplateParamSet,
        ];

        $data['Signature'] = $this->getSignature($postdata,$settings['llkey']);

        $headers = [
            'content-type' => 'application/json;charset=utf-8',
            'accept' => 'application/json',
        ];

        $httpRes = $this->util->httpPost($this->api, ['data' => $postdata,'isjson'=>1],$headers);
        if (empty($httpRes['status']) || empty($httpRes['content'])) {
            StatusCode::ERR('发送失败: 请求短信网关失败');
        }

        $resarr = json_decode($httpRes['content'],true);

        if (($resarr['message'] ?? '') === 'success' && ($resarr['status'] ?? '') === '00') {
            return true;
        }

        $message = $resarr['message'] ?? '未知错误';
        StatusCode::ERR('发送短信失败: ' . $message);
        
    }

    private function getSignature(array $params,$key): string
    {
        // 按照请求中的参数名排序
        ksort($params);
        //去除相关参数
        $noSignKey = array("Signature", "ContextParamSet", "TemplateParamSet", "SessionContextSet", "PhoneNumberSet", "SessionContext", "PhoneList", "phoneSet");
        $signStr = '';
        //按顺序拼接
        foreach ($params as $k => $value) {
            if(!in_array($k, $noSignKey)) {
                $signStr .= "{$k}={$value}&";
            }
        }
        //最后拼接上appkey
        $signStr .= "key={$key}";
        //MD5加密后大写
        $signature = strtoupper(md5($signStr));
        return $signature;
    }
}
