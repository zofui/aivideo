<?php

declare(strict_types=1);

namespace App\Process;

use Hyperf\AsyncQueue\Process\ConsumerProcess;

class AiworkProjectConsumerProcess extends ConsumerProcess
{
    protected string $pool = 'aiwork_project';
}
