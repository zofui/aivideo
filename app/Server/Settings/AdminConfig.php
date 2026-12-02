<?php

declare(strict_types = 1);

namespace App\Server\Settings;

use Hyperf\Di\Annotation\Inject;
use Psr\Container\ContainerInterface;
use Hyperf\Cache\Annotation\Cacheable;
use Hyperf\Cache\Annotation\CacheEvict;
use App\Annotation\Avalidate;

use App\Common\StatusCode;
use App\Common\Util;

use App\Server\Settings\SettingServer;
use App\Server\Site\PluginServer;
use App\Server\Site\AdminServer;
use App\Common\Edition;

class AdminConfig
{

    #[Inject]
    protected PluginServer $pluginServer;

    #[Inject]
    protected SettingServer $settingServer;

    #[Inject]
    protected AdminServer $adminServer;


    public function getConfig(int|string $uniacid,int|string $adminid)
    {
        $siteset = $this->settingServer->getSettings(0,'siteset');
        $auth = $this->pluginServer->getAllPluginAuth($uniacid);
        $admin = $this->adminServer->getAdmin($adminid);

        return [
            'isaivideo' => !empty($auth['isaivideo']) ? 1 : 0,
            'adminlevel' => $admin['type'],
            'usetype' => $admin['usetype'] ?? 0,
            'issiteadmin' => $admin['type'] == AdminServer::$superAdmin ? 1 : 0,
            'edition' => Edition::current(),
        ];
    }

}