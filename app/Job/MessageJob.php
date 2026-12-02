<?php

declare(strict_types=1);

namespace App\Job;

use Hyperf\Di\Annotation\Inject;
use Psr\Container\ContainerInterface;
use Hyperf\AsyncQueue\Annotation\AsyncQueueMessage;

use App\Server\Data\MsgAdminServer;
use App\Server\Site\RunlogServer;

class MessageJob
{

    #[Inject]
    protected ContainerInterface $container;

    #[Inject]
    protected RunlogServer $runlogServer;

    public function getMsgAdminServer(){
        return $this->container->get(MsgAdminServer::class);
    }

    
    /**
     * 发给应用的通知
     */
    #[AsyncQueueMessage(pool: 'default', delay: 0)]
    public function Adminmess($uniacid,$content,$title='',$path='',$type='')
    {
        try{
            $data = [
                'content' => $content,
                'title' => $title,
                'path' => $path,
                'type' => $type,
            ];
            $this->getMsgAdminServer()->send($uniacid,$data);
        }catch(\Throwable $e){
            $this->runlogServer->addLog(6,
                [
                    'uniacid' => $uniacid,
                    'name' => '应用通知',
                    'msg' => $e->getMessage(),
                    'content' => $e->getMessage(),
                ]
            );
        }
    }


    #[AsyncQueueMessage(pool: 'default', delay: 1)]
    public function Joinmess($params)
    {
        //var_dump($params);
        
    }

    
}