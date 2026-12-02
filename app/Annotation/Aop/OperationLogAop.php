<?php
namespace App\Annotation\Aop;

use Hyperf\Di\Annotation\Inject;
use App\Annotation\OperationLog;
use Hyperf\Di\Annotation\Aspect;
use Hyperf\Di\Aop\AbstractAspect;
use Hyperf\Di\Aop\ProceedingJoinPoint;

use Hyperf\HttpServer\Contract\RequestInterface;
use Hyperf\Contract\SessionInterface;

use App\Job\OperationJob;

#[Aspect]
class OperationLogAop extends AbstractAspect
{

    // 要切入的注解，具体切入的还是使用了这些注解的类，仅可切入类注解和类方法注解
    public array $annotations = [
        OperationLog::class,
    ];

    #[Inject]
    protected RequestInterface $request;

    #[Inject]
    protected SessionInterface $session;

    #[Inject]
    protected OperationJob $operationJob;

    public function process(ProceedingJoinPoint $joinPoint)
    {
        // 先执行其他方法
        $result = $joinPoint->process();

        // 再异步处理记录
        $valid = $joinPoint->getAnnotationMetadata()->method[OperationLog::class] ?? null;
        if($valid){
            $name = $valid->name;
            if(!empty($name)){
                $tips = $valid->tips;
                $inapp = $valid->inapp;
                $path = $this->request->getPathInfo();
                if($inapp){
                    $uniacid = $this->session->get('uniacid');
                }else{
                    $uniacid = 0;
                }
                
                $params = $this->request->all();
                $admin = $this->session->get('admin',[]);

                $data = [
                    'name' => $name,
                    'tips' => !empty($tips) ? $tips : '',
                    'uniacid' => !empty($uniacid) ? $uniacid : 0,
                    'params' => !empty($params) ? $params : array(),
                    'adminid' => !empty($admin) ? $admin['id'] : 0,
                    'path' => $path ?? '',
                ];
                $this->operationJob->addLog($data);
            }
        }
        
        return $result;
    }
}