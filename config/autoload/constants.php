<?php

declare(strict_types=1);

use function Hyperf\Support\env;

/*
 * 全局常量定义
 *
 * Hyperf 的注解扫描发生在容器初始化之前，只加载 config/config.php 与
 * config/autoload/{annotations,dependencies}.php，因此本文件由 config/config.php
 * 通过 require_once 提前引入，保证扫描阶段注解里引用的常量已经存在。
 */

// 缓存 key 前缀（含分隔符），用于手动拼接 key，如 CACHE_PREFIX . $uniacid . ':' . $key
! defined('CACHE_PREFIX') && define('CACHE_PREFIX', (string) env('CACHE_PREFIX', 'aiv:'));

// 注解 #[Cacheable]/#[CacheEvict] 的 prefix 参数使用（不含分隔符）
// Hyperf 内部拼接规则为 prefix . ':' . value，带冒号会拼出 bear:: 双冒号
! defined('CACHE_PREFIX_KEY') && define('CACHE_PREFIX_KEY', rtrim(CACHE_PREFIX, ':'));

return [];
