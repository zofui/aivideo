<?php
namespace App\Annotation\Aop;

use Hyperf\Di\Annotation\Inject;
use App\Annotation\Avalidate;
use Hyperf\Di\Annotation\Aspect;
use Hyperf\Di\Aop\AbstractAspect;
use Hyperf\Di\Aop\ProceedingJoinPoint;

use App\Annotation\Util\ValidateHelp;
use Hyperf\HttpServer\Contract\RequestInterface;

#[Aspect]
class AvalidateAop extends AbstractAspect
{

    // 要切入的注解，具体切入的还是使用了这些注解的类，仅可切入类注解和类方法注解
    public array $annotations = [
        Avalidate::class,
    ];

    #[Inject]
    protected RequestInterface $request;

    public function process(ProceedingJoinPoint $joinPoint)
    {

        $valid = $joinPoint->getAnnotationMetadata()->method[Avalidate::class] ?? null;
        if($valid){

            $rules = $valid->rules;
            
            if(!empty($rules) && is_array($rules)){

                $arguments = $joinPoint->getArguments();
                $args = [];

                foreach($rules as $k => $v){
                    if(isset($v['key'])){
                        $args[$v['name']] = $arguments[$v['key']];
                    }else{
                        $args[$v['name']] = $this->request->input($v['name']);
                    }
                }

                $validateHelp = new ValidateHelp;
                $validateHelp->checkRule($rules,$args);
            }
        }
        $result = $joinPoint->process();
        return $result;
    }
}