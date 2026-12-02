<?php

declare(strict_types=1);

use function Hyperf\Support\env;

return [
    'enabled' => filter_var(env('AIWORK_ASSET_SYNC_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
    'normal_limit' => max(1, (int) env('AIWORK_ASSET_NORMAL_LIMIT', 1)),
    'night_limit' => max(1, (int) env('AIWORK_ASSET_NIGHT_LIMIT', 10)),
    'night_start' => min(23, max(0, (int) env('AIWORK_ASSET_NIGHT_START', 0))),
    'night_end' => min(24, max(0, (int) env('AIWORK_ASSET_NIGHT_END', 6))),
    'download_timeout' => max(1, (int) env('AIWORK_ASSET_DOWNLOAD_TIMEOUT', 120)),
    'connect_timeout' => max(1, (int) env('AIWORK_ASSET_CONNECT_TIMEOUT', 10)),
    'concurrency' => max(1, (int) env('AIWORK_ASSET_CONCURRENCY', 10)),
    'lock_seconds' => max(60, (int) env('AIWORK_ASSET_LOCK_SECONDS', 1800)),
    'retry_base_seconds' => max(1, (int) env('AIWORK_ASSET_RETRY_BASE_SECONDS', 60)),
    'retry_max_seconds' => max(1, (int) env('AIWORK_ASSET_RETRY_MAX_SECONDS', 3600)),
];
