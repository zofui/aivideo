<?php

declare(strict_types=1);

namespace App\Crontab;

use App\Server\Aivideo\AiworkServer;
use App\Server\Aivideo\Project\ProjectServer;
use App\Server\Aivideo\Project\ProjectProcess;
use App\Server\Site\RunlogServer;
use Hyperf\Crontab\Annotation\Crontab;
use Hyperf\Di\Annotation\Inject;

class AiworkVideoCrontab
{
    #[Inject]
    protected AiworkServer $aiworkServer;

    #[Inject]
    protected ProjectServer $projectServer;

    #[Inject]
    protected ProjectProcess $projectProcess;

    #[Inject]
    protected RunlogServer $runlogServer;

    #[Crontab(
        name: 'aiworkVideoPoll',
        rule: '*/10 * * * * *',
        enable: true,
        singleton: true,
        memo: 'AI视频任务状态轮询'
    )]
    public function poll(): void
    {
        try {
            $this->aiworkServer->pollVideoTasks(10);
        } catch (\Throwable $e) {
            $this->runlogServer->addLog(6, [
                'uniacid' => 0,
                'name' => 'AI视频任务状态轮询',
                'msg' => $e->getMessage(),
                'content' => $e->getMessage(),
            ]);
        }

        try {
            $this->projectProcess->pollMediaTasks(10);
        } catch (\Throwable $e) {
            $this->runlogServer->addLog(6, [
                'uniacid' => 0,
                'name' => 'AI项目组媒体任务同步',
                'msg' => $e->getMessage(),
                'content' => $e->getMessage(),
            ]);
        }

        try {
            $this->projectServer->markStalledProjectTasks(1800, 20);
        } catch (\Throwable $e) {
            $this->runlogServer->addLog(6, [
                'uniacid' => 0,
                'name' => 'AI项目组超时任务检查',
                'msg' => $e->getMessage(),
                'content' => $e->getMessage(),
            ]);
        }
    }

    #[Crontab(
        name: 'aiworkRunningTimeout',
        rule: '0 * * * * *',
        enable: true,
        singleton: true,
        memo: 'AI任务运行超时异常标记'
    )]
    public function markRunningTasksAbnormal(): void
    {
        try{
            $affected = $this->aiworkServer->markAbnormalRunningTasks(1800);
            if($affected > 0){
                $this->runlogServer->setCranbtabLog('aiworkRunningTimeout');
            }
        }catch(\Throwable $e){
            $this->runlogServer->addLog(6,[
                'uniacid' => 0,
                'name' => 'AI任务运行超时异常标记',
                'msg' => $e->getMessage(),
                'content' => $e->getMessage(),
            ]);
        }
    }
}
