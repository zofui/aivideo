<?php

declare(strict_types = 1);

namespace App\Server\Message;

use Hyperf\Di\Annotation\Inject;
use Hyperf\Contract\SessionInterface;
use Hyperf\Cache\Annotation\Cacheable;
use Hyperf\Cache\Annotation\CacheEvict;

use App\Model\Shard\Model\User\User;

use App\Server\Settings\SettingServer;
use App\Common\StatusCode;
use App\Common\Util;

use App\Annotation\Avalidate;
use PHPMailer\PHPMailer\PHPMailer;

use App\Model\Site\MessageLog;

class EmailServer
{


    #[Inject]
    protected SessionInterface $session;
    
    
    #[Inject()]
    protected Util $Util;

    #[Inject()]
    protected SettingServer $settingsServer;


    #[Avalidate(rules:[
        ['name' => 'email','key' => 1,'rule' =>'required','message'=>'邮箱不正确'],
    ])]
    public function getCode($uniacid,$email,$uid=0,$shopid=0)
    {
        if(strpos($email,'@') === false){
            statusCode::ERR('邮箱格式不正确');
        }
        $settings = $this->settingsServer->getSettings($uniacid,'message');
        if(empty($settings['emailhost']) || empty($settings['emailport']) || empty($settings['emailuser']) || empty($settings['emailpass']) || empty($settings['emailname'])){
            statusCode::ERR('邮箱配置不正确');
        }
        $code = rand(100000,999999);
        $data = [
            'email' => $email,
            'subject' => '验证码通知',
            'content' => '<h3>您的验证码是：' . $code . '</h3>',
            'uid' => $uid ?? 0,
            'shopid' => $shopid ?? 0,
        ];
        $this->send($uniacid, $data);
        return [
            'code' => $code,
        ];
    }


    public function send($uniacid,$data)
    {
        if(strpos($data['email'],'@') === false){
            statusCode::ERR('邮箱格式不正确');
        }
        if(empty($data['subject']) || empty($data['content'])){
            statusCode::ERR('邮件内容不正确');
        }

        if($uniacid == 0){
            $ptset = $this->settingsServer->getSettings(0,'siteset');
            $settings = [
                'emailhost' => $ptset['emailhost'],
                'emailport' => $ptset['emailport'],
                'emailuser' => $ptset['emailuser'],
                'emailpass' => $ptset['emailpass'],
                'emailname' => $ptset['emailname'],
            ];
        }else{
            $settings = $this->settingsServer->getSettings($uniacid,'message');
        }
        
        if(
            empty($settings['emailhost']) 
            || empty($settings['emailport']) 
            || empty($settings['emailuser']) 
            || empty($settings['emailpass']) 
            || empty($settings['emailname'])
        ){
            statusCode::ERR('邮箱配置不正确');
        }

        $config = [
            'host' => $settings['emailhost'],
            'port' => $settings['emailport'],
            'username' => $settings['emailuser'],
            'password' => $settings['emailpass'],
            'from_email' => $settings['emailuser'],
            'from_name' => $settings['emailname'],
            'secure' => 'ssl',
        ];
        $this->sendEmail($data['email'], $data['subject'], $data['content'], $config);
        
        $content = substr($data['content'],0,220);

        // 记录
        $logdata = [
            'uniacid' => $uniacid,
            'uid' => $data['uid'] ?? 0,
            'shopid' => $data['shopid'] ?? 0,
            'ip' => $this->Util->getIp(),
            'account' => $data['email'],
            'content' => $content,
            'type' => 2,
        ];
        MessageLog::insert($logdata);

        return true;
    }

    
    public function sendEmail(string $to, string $subject, string $content, array $config): bool
    {
        try {
            $mail = new PHPMailer(true);
            $mail->isSMTP();
            $mail->Host       = $config['host'] ?? '';
            $mail->Port       = (int)($config['port'] ?? 465);
            $mail->SMTPAuth   = true;
            $mail->Username   = $config['username'] ?? '';
            $mail->Password   = $config['password'] ?? '';
            $mail->SMTPSecure = $config['secure'] ?? PHPMailer::ENCRYPTION_SMTPS; // ssl: ENCRYPTION_SMTPS, tls: ENCRYPTION_STARTTLS
            $mail->CharSet    = 'UTF-8';
    
            $fromEmail = $config['from_email'] ?? $mail->Username;
            $fromName  = $config['from_name'] ?? '系统通知';
    
            $mail->setFrom($fromEmail, $fromName);
            $mail->addAddress($to);
    
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body    = $content;
    
            $mail->send();
            return true;

        } catch (\Exception $e) {
            StatusCode::ERR($mail->ErrorInfo ?: $e->getMessage());
        }
    }
    
}