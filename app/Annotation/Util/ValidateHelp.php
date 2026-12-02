<?php
namespace App\Annotation\Util;

use Hyperf\Di\Annotation\Inject;
use Hyperf\Validation\Contract\ValidatorFactoryInterface;
use App\Common\StatusCode;

class ValidateHelp
{
    #[Inject]
    protected ValidatorFactoryInterface $validationFactory;

    public function checkRule($rules,$args)
    {   

        $list = [];
        $message = [];
        foreach ($rules as $v) {
            $list[$v['name']] = $v['rule'];
            $message[$v['name'] . '*'] = $v['message'];
        }
        $validator = $this->validationFactory->make(
            $args,
            $list,
            $message
        );
        if ($validator->fails()){
            $errorMessage = $validator->errors()->first();  
            StatusCode::ERR($errorMessage);
            return false;
        }
        return true;
    }
}

