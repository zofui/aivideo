<?php

declare(strict_types=1);

namespace App\Job;

use App\Server\Aivideo\AiworkServer;
use Hyperf\AsyncQueue\Annotation\AsyncQueueMessage;
use Hyperf\Di\Annotation\Inject;
use Psr\Container\ContainerInterface;
use App\Server\Site\RunlogServer;
use App\Server\Com\LogServer;

class AiworkJob
{
    #[Inject]
    protected ContainerInterface $container;

    #[Inject]
    protected RunlogServer $runlogServer;

    /**
     * 执行通用 AI 任务。
     */
    #[AsyncQueueMessage(pool: 'aiwork', delay: 0)]
    public function runTask(int|string $uniacid, int|string $adminid, int|string $taskid): void
    {
        //LogServer::write('runTask');
        try {
            $this->container
                ->get(AiworkServer::class)
                ->executeTask($uniacid, $taskid);
        } catch (\Throwable $e) {
            
            $this->runlogServer->addLog(6,
                [
                    'uniacid' => $uniacid,
                    'name' => 'ai生成任务',
                    'msg' => $e->getMessage(),
                    'content' => $e->getMessage(),
                ]
            );
            try {
                $this->container
                    ->get(AiworkServer::class)
                    ->failTask($uniacid, $taskid, $e->getMessage(), $adminid);
            } catch (\Throwable $eu) {
                // 不需要再接错误信息
            }
        }
    }

}
