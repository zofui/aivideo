<?php

declare(strict_types=1);

namespace App\Job;

use App\Server\Aivideo\Project\ProjectServer;
use App\Server\Com\LogServer;
use Hyperf\AsyncQueue\Annotation\AsyncQueueMessage;
use Hyperf\Coroutine\Parallel;
use Hyperf\Di\Annotation\Inject;
use Psr\Container\ContainerInterface;

class AiworkProjectExecutionJob
{
    #[Inject]
    protected ContainerInterface $container;

    #[AsyncQueueMessage(pool: 'aiwork_project_execution', delay: 0)]
    public function execute(int $uniacid, int $projectId, int $dispatchTaskId): void
    {
        
        try {
            $projectServer = $this->container->get(ProjectServer::class);
            $projectServer->executeMediaDispatchTask($uniacid, $projectId, $dispatchTaskId);
        } catch (\Throwable $e) {
            $message = mb_substr($e->getMessage(), 0, 500);
            try {
                $this->container
                    ->get(ProjectServer::class)
                    ->failMediaDispatchTaskById(
                        $uniacid,
                        $projectId,
                        $dispatchTaskId,
                        $message
                    );
            } catch (\Throwable $failure) {
                LogServer::write(json_encode([
                    'event' => 'project_media_dispatch_failure_persist_error',
                    'project_id' => $projectId,
                    'dispatch_task_id' => $dispatchTaskId,
                    'error' => mb_substr($failure->getMessage(), 0, 500),
                    'pid' => getmypid(),
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
            }
            LogServer::write(json_encode([
                'event' => 'project_media_dispatch_job_error',
                'project_id' => $projectId,
                'dispatch_task_id' => $dispatchTaskId,
                'error' => $message,
                'pid' => getmypid(),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
        }
    }

    /**
     * 同批项目媒体任务并发提交；每个任务创建成功后立即进入 aiwork 生成队列。
     *
     * @param array<int, int|string> $dispatchTaskIds
     */
    #[AsyncQueueMessage(pool: 'aiwork_project_execution', delay: 0)]
    public function executeBatch(
        int $uniacid,
        int $projectId,
        array $dispatchTaskIds
    ): void {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $dispatchTaskIds),
            static fn(int $id): bool => $id > 0
        )));
        if ($ids === []) {
            return;
        }

        $projectServer = $this->container->get(ProjectServer::class);
        foreach (array_chunk($ids, 5) as $chunk) {
            $parallel = new Parallel();
            foreach ($chunk as $dispatchTaskId) {
                $parallel->add(function () use (
                    $projectServer,
                    $uniacid,
                    $projectId,
                    $dispatchTaskId
                ): void {
                    try {
                        $projectServer->executeMediaDispatchTask(
                            $uniacid,
                            $projectId,
                            $dispatchTaskId
                        );
                    } catch (\Throwable $e) {
                        $message = mb_substr($e->getMessage(), 0, 500);
                        try {
                            $projectServer->failMediaDispatchTaskById(
                                $uniacid,
                                $projectId,
                                $dispatchTaskId,
                                $message
                            );
                        } catch (\Throwable $failure) {
                            LogServer::write(json_encode([
                                'event' => 'project_media_batch_failure_persist_error',
                                'project_id' => $projectId,
                                'dispatch_task_id' => $dispatchTaskId,
                                'error' => mb_substr($failure->getMessage(), 0, 500),
                                'pid' => getmypid(),
                            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
                        }
                    }
                });
            }
            $parallel->wait();
        }
    }

}
