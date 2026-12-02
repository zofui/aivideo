<?php

declare(strict_types = 1);

namespace App\Server\Message;

use Hyperf\Di\Annotation\Inject;
use Hyperf\Contract\SessionInterface;
use Hyperf\Cache\Annotation\Cacheable;
use Hyperf\Cache\Annotation\CacheEvict;

use App\Model\Shard\Model\User\User;

use App\Common\Captcha;
use App\Common\StatusCode;
use App\Common\Util;

use App\Server\Settings\SettingServer;
use App\Server\Sms\LlSms;
use App\Server\Sms\AliSms;
use App\Server\Sms\TenSms;

use App\Annotation\Avalidate;
use App\Model\Site\MessageLog;

class SmsServer
{


    #[Inject]
    protected SessionInterface $session;
    
    #[Inject()]
    protected Captcha $captcha;
    
    #[Inject()]
    protected Util $Util;

    #[Inject()]
    protected SettingServer $settingServer;

    #[Inject()]
    protected LlSms $llSms;
    #[Inject()]
    protected AliSms $aliSms;
    #[Inject()]
    protected TenSms $tenSms;

    #[Avalidate(rules:[
        ['name' => 'tel','key' => 1,'rule' =>'required','message'=>'手机号不正确'],
        ['name' => 'type','key' => 3,'rule' =>'in:register,login,resetpassword','message'=>'类型不正确'],
    ])]
    public function getSmsCode($uniacid,$tel,$verify,$type)
    {

        $settings = $this->settingServer->getSettings($uniacid,'user');
        if($settings['smslogin'] == 1){
            statusCode::ERR('短信验证登录已关闭');
        }

        if( !empty($verify) ){
            $rs = $this->captcha->check($verify);
            if(!$rs){
                statusCode::ERR('图形验证码不正确');
            }
        }

        if($type == 'register'){


        }elseif(in_array($type,['login','resetpassword'])){
            $user = User::where('uniacid',$uniacid)->where('account',$tel)->first();
            if(empty($user['id'])){
                statusCode::ERR('账户不存在');
            }
        }

        $code = rand(100000,999999);

        return [
            'code' => $code,
        ];
    }


    public function sendSms($uniacid,$data)
    {
        $settings = $this->settingServer->getSettings($uniacid,'message');
        $ip = $this->Util->getIp();

        if($settings['smsmaxnum'] > 0 && !empty($data['uid'])){
            $count = MessageLog::where('uniacid',$uniacid)->where('uid',$data['uid'])->where('type',1)->where('created_at','>=',date('Y-m-d 00:00:00'))->count();
            if($count >= $settings['smsmaxnum']){
                statusCode::ERR('您今日短信发送次数超过限制');
            }
        }
        if($settings['smsmaxip'] > 0){
            $count = MessageLog::where('uniacid',$uniacid)->where('ip',$ip)->where('type',1)->where('created_at','>=',date('Y-m-d 00:00:00'))->count();
            if($count >= $settings['smsmaxip']){
                statusCode::ERR('您今日短信发送次数超过限制了');
            }
        }

        if($settings['smstype'] == 0){
            $data = [
                'tel' => $data['tel'],
                'params' => $data['params'],
                'tempid' => $data['tempid'],
            ];
            $res = $this->llSms->send($uniacid,$data);
        }elseif($settings['smstype'] == 1){

            $data = [
                'tel' => $data['tel'],
                'params' => $data['params'],
                'tempid' => $data['tempid'],
            ];
            $res = $this->tenSms->send($uniacid,$data);

        }elseif($settings['smstype'] == 2){
            $data = [
                'tel' => $data['tel'],
                'params' => $data['params'],
                'tempid' => $data['tempid'],
                'content' => '',
            ];
            $res = $this->aliSms->send($uniacid,$data);
        }

        // 记录
        $content = substr($data['content'],0,220);
        $logdata = [
            'uniacid' => $uniacid,
            'uid' => $data['uid'] ?? 0,
            'shopid' => $data['shopid'] ?? 0,
            'ip' => $ip,
            'account' => $data['tel'],
            'content' => $content,
            'type' => 1,
        ];
        MessageLog::insert($logdata);

        return true;
    }
    
}