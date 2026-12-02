<?php
declare(strict_types = 1);

namespace App\Server\Mpapp;

use App\Annotation\Avalidate;
use Hyperf\Di\Annotation\Inject;
use Hyperf\Cache\Annotation\CacheEvict;
use Hyperf\Cache\Annotation\Cacheable;

use App\Server\Settings\SettingServer;
use App\Server\Mpapp\WxplatServer;
use App\Common\Util;
use App\Common\StatusCode;

use App\Model\Mp\MpApp;
use App\Model\Mp\MpSet;
use App\Model\Mp\MpCommit;

use App\Job\MpappJob;

class H5Server {

    #[Inject()]
    protected WxplatServer $wxplatServer;

    #[Inject()]
    protected SettingServer $settingServer;

    #[Inject()]
    protected Util $util;
    
    




}