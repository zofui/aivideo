<?php
namespace App\Annotation;

use Attribute;
use Hyperf\Di\Annotation\AbstractAnnotation;

#[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
class OperationLog extends AbstractAnnotation
{
    public string $name;
    public string $tips;
    public bool $inapp;

    public function __construct(
        string $name = '',
        string $tips = '',
        bool $inapp = true
        ) {
        $this->name = $name;
        $this->tips = $tips ?? '';
        $this->inapp = $inapp ? true : false;
    }
}