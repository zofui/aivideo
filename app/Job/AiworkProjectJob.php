<?php

declare(strict_types=1);

namespace App\Job;

use App\Server\Aivideo\Project\ProjectServer;
use App\Server\Com\LogServer;
use App\Server\Site\RunlogServer;
use Hyperf\AsyncQueue\Annotation\AsyncQueueMessage;
use Hyperf\Di\Annotation\Inject;
use Psr\Container\ContainerInterface;

class AiworkProjectJob
{
    #[Inject]
    protected ContainerInterface $container;

    #[Inject]
    protected RunlogServer $runlogServer;

    #[AsyncQueueMessage(pool: 'aiwork_project', delay: 1)]
    public function runNext(int|string $uniacid, int|string $projectid): void
    {
        $startedAt = microtime(true);
        LogServer::write(json_encode([
            'event' => 'project_job_start',
            'project_id' => intval($projectid),
            'pid' => getmypid(),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
        try {
            $this->container->get(ProjectServer::class)->runNext($uniacid, $projectid);
        } catch (\Throwable $e) {
            LogServer::write(json_encode([
                'event' => 'project_job_error',
                'project_id' => intval($projectid),
                'elapsed_seconds' => round(microtime(true) - $startedAt, 3),
                'error' => mb_substr($e->getMessage(), 0, 500),
                'pid' => getmypid(),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
            $this->runlogServer->addLog(6, [
                'uniacid' => $uniacid,
                'name' => 'AI项目组角色任务',
                'msg' => $e->getMessage(),
                'content' => $e->getMessage(),
            ]);
        } finally {
            LogServer::write(json_encode([
                'event' => 'project_job_end',
                'project_id' => intval($projectid),
                'elapsed_seconds' => round(microtime(true) - $startedAt, 3),
                'pid' => getmypid(),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
        }
    }
}
