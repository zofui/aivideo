<?php

declare(strict_types=1);

namespace App\Job;

use Hyperf\Di\Annotation\Inject;
use Psr\Container\ContainerInterface;

use Hyperf\AsyncQueue\Annotation\AsyncQueueMessage;
use App\Server\Order\OrderServer;
use App\Server\Site\RunlogServer;

class OrderJob
{

    #[Inject]
    protected ContainerInterface $container;

    public function getOrderServer(){
        return $this->container->get(OrderServer::class);
    }

    #[Inject]
    protected RunlogServer $runlogServer;

    /**
     * 完成订单
     */
    #[AsyncQueueMessage(pool: 'default', delay: 1)]
    public function ComOrder($uniacid,$oid)
    {
        try{
            $this->getOrderServer()->comOrder($uniacid,$oid);
        }catch(\Throwable $e){
            $this->runlogServer->addLog(6,
                [
                    'uniacid' => $uniacid,
                    'name' => '完成订单',
                    'msg' => $e->getMessage(),
                    'content' => $e->getMessage(),
                ]
            );
        }
    }

}