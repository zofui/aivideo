<?php

declare(strict_types=1);

namespace App\Job;

use App\Server\Aivideo\Project\ProjectServer;
use App\Server\Com\LogServer;
use App\Server\Aivideo\Project\ProjectProcess;

use Hyperf\AsyncQueue\Annotation\AsyncQueueMessage;
use Hyperf\Di\Annotation\Inject;
use Psr\Container\ContainerInterface;

class AiworkProjectMediaSyncJob
{
    #[Inject]
    protected ContainerInterface $container;


    #[AsyncQueueMessage(pool: 'aiwork_project_execution', delay: 0)]
    public function sync(int|string $uniacid, int|string $aiworkTaskId): void
    {
        //LogServer::write('AiworkProjectMediaSyncJob syncNow');
        $this->syncNow($uniacid, $aiworkTaskId);
    }

    public function syncNow(
        int|string $uniacid,
        int|string $aiworkTaskId,
        int|string $projectId = 0
    ): void
    {
        try {
            $projectProcess = $this->container->get(ProjectProcess::class);
            $projectProcess->pollMediaTasks(
                intval($aiworkTaskId) > 0 ? 1 : 50,
                intval($aiworkTaskId),
                intval($projectId)
            );
        } catch (\Throwable $e) {
            LogServer::write(json_encode([
                'event' => 'project_media_sync_job_error',
                'aiwork_task_id' => $aiworkTaskId,
                'project_id' => intval($projectId),
                'error' => mb_substr($e->getMessage(), 0, 500),
                'pid' => getmypid(),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
        }
    }
}
