<?php

declare(strict_types=1);

namespace App\Common;

use App\Common\StatusCode;
use function Hyperf\Support\env;

final class Edition
{
    public const SAAS = 'saas';
    public const ALONE = 'alone';
    public const STANDALONE = self::ALONE;

    private static ?string $edition = null;
    private const DEV_ENVIRONMENTS = ['dev', 'development', 'local'];

    public static function current(): string
    {
        if (self::$edition !== null) {
            return self::$edition;
        }

        $appEnv = strtolower(trim((string) env('APP_ENV', 'production')));
        if (in_array($appEnv, self::DEV_ENVIRONMENTS, true)) {
            $override = strtolower(trim((string) env('APP_EDITION', '')));
            if ($override !== '') {
                if ($override === 'standalone') {
                    $override = self::ALONE;
                }
                return self::$edition = self::validate($override);
            }
        }
        

        $file = BASE_PATH . '/app/Version/Version.php';
        $version = is_file($file) ? include $file : [];
        $edition = is_array($version)
            ? strtolower(trim((string)($version['edition'] ?? self::SAAS)))
            : self::SAAS;

        return self::$edition = self::validate($edition);
    }

    public static function isStandalone(): bool
    {
        return self::current() === self::ALONE;
    }

    private static function validate(string $edition): string
    {
        if (!in_array($edition, [self::SAAS, self::ALONE], true)) {
            StatusCode::ERR('Invalid product edition: ' . $edition);
        }
        return $edition;
    }
}
