<?php
namespace App\Annotation;

use Attribute;
use Hyperf\Di\Annotation\AbstractAnnotation;

#[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
class Avalidate extends AbstractAnnotation
{
    public Array $rules;
    public bool $controller = false;

    public function __construct(
        Array $rules = [],
        bool $controller = false,
        ) {
        $this->rules = $rules ?? [
            'name' => '',
            'rule' => '',
            'message' => '',
            'value' => '',
        ];
        $this->controller = $controller ?? false;
    }
}