<?php

declare(strict_types=1);

namespace App\Crontab;

use App\Server\Aivideo\TaskServer;
use App\Server\Site\RunlogServer;
use Hyperf\Crontab\Annotation\Crontab;
use Hyperf\Di\Annotation\Inject;

class TaskCrontab
{
    #[Inject]
    protected TaskServer $taskServer;

    #[Inject]
    protected RunlogServer $runlogServer;

    #[Crontab(
        name: 'aiworkTaskRecycleCleanup',
        rule: '0 20 3 * * *',
        enable: true,
        singleton: true,
        memo: '清理超过30天的AI任务回收站数据'
    )]
    public function cleanupRecycle(): void
    {
        try {
            $cleaned = 0;
            for($i = 0; $i < 10; $i++){
                $count = $this->taskServer->cleanupRecycle(30,500);
                $cleaned += $count;
                if($count < 500){
                    break;
                }
            }
            if($cleaned > 0){
                $this->runlogServer->setCranbtabLog('aiworkTaskRecycleCleanup');
            }
        } catch(\Throwable $e){
            $this->runlogServer->addLog(6,[
                'uniacid' => 0,
                'name' => 'AI任务回收站清理',
                'msg' => $e->getMessage(),
                'content' => $e->getMessage(),
            ]);
        }
    }
}
