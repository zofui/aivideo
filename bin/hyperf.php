#!/usr/bin/env php
<?php

declare(strict_types=1);

use Hyperf\Contract\ApplicationInterface;
use Hyperf\Di\ClassLoader;

!defined('BASE_PATH') && define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/vendor/autoload.php';
date_default_timezone_set(getenv('APP_TIMEZONE') ?: 'Asia/Shanghai');
ClassLoader::init();

$container = require BASE_PATH . '/config/container.php';
$application = $container->get(ApplicationInterface::class);
$application->run();
