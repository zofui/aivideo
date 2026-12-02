<?php

declare(strict_types=1);

namespace App\Job;

use Hyperf\Di\Annotation\Inject;
use Psr\Container\ContainerInterface;

use Hyperf\AsyncQueue\Annotation\AsyncQueueMessage;
use App\Model\Site\Operationlog;
use App\Common\StatusCode;

use App\Server\Site\RunlogServer;

class OperationJob
{

    #[Inject]
    protected RunlogServer $runlogServer;

    /**
     * 操作记录
     */
    #[AsyncQueueMessage(pool: 'default', delay: 0)]
    public function addLog($data)
    {
        if(empty($data['name'])){
            return false;
        }
        try{
            $params = '';
            if(!empty($data['params'])){
                if(is_array($data['params'])){
                    $params = json_encode($data['params'],JSON_UNESCAPED_UNICODE);
                }elseif(is_string($data['params'])){
                    $params = $data['params'];
                }
            }
            
            $params = mb_strcut($params,0,60000);

            $indata = [
                'uniacid' => !empty($data['uniacid']) ? $data['uniacid'] : 0,
                'adminid' => !empty($data['adminid']) ? $data['adminid'] : 0,
                'name' => $data['name'],
                'tips' => !empty($data['tips']) ? $data['tips'] : '',
                'path' => !empty($data['path']) ? $data['path'] : '',
                'content' => $params,
            ];
            
            Operationlog::insert($indata);
            return true;
        }catch(\Throwable $e){
            $this->runlogServer->addLog(6,
                [
                    'name' => '操作记录',
                    'msg' => $e->getMessage(),
                    'content' => $e->getMessage(),
                ]
            );
            return false;
        }
    }

}