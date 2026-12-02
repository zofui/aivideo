<?php

declare(strict_types=1);

namespace App\Crontab;

use Hyperf\Contract\StdoutLoggerInterface;
use Hyperf\Crontab\Annotation\Crontab;
use Hyperf\Di\Annotation\Inject;

use App\Server\Message\MessageServer;
use App\Server\Site\RunlogServer;


class MessageCrontab
{
    
    #[Inject()]
    protected MessageServer $messageServer;

    #[Inject()]
    protected RunlogServer $runlogServer;

    /**
     * 自动删除90天前的发送消息记录
     */
    #[Crontab(name:"deletelog",rule: "0 0 2 * * *",enable:true,singleton:true, memo: "删除N天前的消息记录，每天凌晨2点执行")]
    public function deletelog()
    {   
        $time = date('Y-m-d H:i:s',strtotime('-90 day'));
        //MessageLog::where('created_at','<',$time)->delete();
        $this->runlogServer->setCranbtabLog('deletelog');
    }

}