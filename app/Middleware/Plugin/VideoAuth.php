<?php

declare(strict_types=1);

namespace App\Middleware\Plugin;

use App\Middleware\Plugin\AbstructPlugin;


class VideoAuth extends AbstructPlugin
{

    protected function getPluginKey(): string
    {
        return $this->pluginServer->plugin_video;
    }
    
    

}
