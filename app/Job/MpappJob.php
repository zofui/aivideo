<?php

declare(strict_types=1);

namespace App\Job;

use Hyperf\Di\Annotation\Inject;
use Psr\Container\ContainerInterface;

use Hyperf\AsyncQueue\Annotation\AsyncQueueMessage;
use App\Server\Mpapp\WxplatServer;
use App\Server\Mpapp\AliappServer;
use App\Server\Mpapp\WxappServer;
use App\Server\Site\RunlogServer;

use App\Common\StatusCode;

use App\Model\Mp\MpAutosubmit;
use App\Model\Mp\MpTemp;

class MpappJob
{

    #[Inject]
    protected ContainerInterface $container;

    public function getWxplatServer(){
        return $this->container->get(WxplatServer::class);
    }
    public function getAliappServer(){
        return $this->container->get(AliappServer::class);
    }

    public function getWxappServer(){
        return $this->container->get(WxappServer::class);
    }

    #[Inject]
    protected RunlogServer $runlogServer;

    /**
     * 处理微信小程序检测单状态，需要等待120秒后再检测
     */
    #[AsyncQueueMessage(pool: 'default', delay: 120)]
    public function checkSubwxapp($uniacid)
    {
        try{
            $this->getWxappServer()->checkPrivacy($uniacid);
        }catch(\Throwable $e){
            $this->runlogServer->addLog(6,
                [
                    'uniacid' => $uniacid,
                    'name' => '处理微信小程序检测单',
                    'msg' => $e->getMessage(),
                    'content' => $e->getMessage(),  
                ]
            );
        }
    }

    /**
     * 生成体验版
     */
    #[AsyncQueueMessage(pool: 'default', delay: 5)]
    public function createViewQr($uniacid,$version)
    {
        try{
            $this->getWxappServer()->createViewQr($uniacid,$version);
        }catch(\Throwable $e){
            $this->runlogServer->addLog(6,
                [
                    'uniacid' => $uniacid,
                    'name' => '生成体验版',
                    'msg' => $e->getMessage(),
                    'content' => $e->getMessage(),
                ]
            );
        }
    }


    /**
     * 自动使用模板任务,在mptempserver同步模板库时使用
     */
    #[AsyncQueueMessage(pool: 'default', delay: 5)]
    public function autoUseTemplate($uniacid,$type,$mptempid)
    {
        try{

            $mptemp = MpTemp::where('id',$mptempid)->first();
            if(empty($mptemp)){
                StatusCode::ERR('模板不存在');
            }
    
            $info = MpAutosubmit::where('uniacid',$uniacid)->where('type',$type)->first();
            if(empty($info['status']) || $info['status'] == 0){
                StatusCode::ERR('未开启自动提交任务');
            }
            if($mptemp['sortid'] != $info['sortid']){
                StatusCode::ERR('模板分类不匹配');
            }

            $onlineversion = $this->getWxappServer()->getOnlineVersion($uniacid);
            if(version_compare($mptemp['version'],$onlineversion['online']['version'],'<=')){
                StatusCode::ERR('线上版本大于模板版本');
            }

            if($type == $this->getWxappServer()->wxapp){
                $info = [
                    'id' => $mptemp['tempid'],
                    'version' => $mptemp['version'],
                    'desc' => $mptemp['desc'],
                ];
                $this->getWxappServer()->commitTemplate($uniacid,$info);
            }elseif($type == $this->getAliappServer()->aliapp){
                $this->getAliappServer()->autoUseTemplate($uniacid);
            }

            $this->autoSubmitTemplate($uniacid,$type);

        }catch(\Throwable $e){
            // 加入日志记录
            $this->runlogServer->addLog(4,
                [
                    'uniacid' => $uniacid,
                    'name' => '小程序自动使用模板',
                    'msg' => $e->getMessage(),
                    'content' => $e->getMessage(),
                ]
            );
            StatusCode::ERR('自动使用模板失败:'.$e->getMessage());
        }
    }


    /**
     * 自动提交审核模板任务，考虑到模板审核要花时间，所以等待300秒再提交
     */
    #[AsyncQueueMessage(pool: 'default', delay: 300)]
    public function autoSubmitTemplate($uniacid,$type)
    {
        try{
            if($type == $this->getWxappServer()->wxapp){
                $this->getWxappServer()->commitVersion($uniacid);

            }elseif($type == $this->getAliappServer()->aliapp){
                $this->getAliappServer()->commitVersion($uniacid);
            }
        }catch(\Throwable $e){
            // 加入日志记录
            $this->runlogServer->addLog(5,
                [
                    'uniacid' => $uniacid,
                    'name' => '小程序自动提交审核',
                    'msg' => $e->getMessage(),
                    'content' => $e->getMessage(),
                ]
            );
            StatusCode::ERR('自动提交模板失败:'.$e->getMessage());
        }
    }

}