<?php

declare(strict_types=1);

namespace App\Controller\Site;

use App\Controller\AbstractController;
use App\Server\Site\PluginServer;
use App\Server\Site\VersionServer;

use Hyperf\Di\Annotation\Inject;
use Hyperf\HttpServer\Annotation\Controller;
use Hyperf\HttpServer\Annotation\RequestMapping;
use Hyperf\Redis\Redis;

use function Hyperf\Support\env;

#[Controller(prefix: '/siteadmin/')]
class InstallController extends AbstractController
{
    #[Inject]
    protected VersionServer $versionServer;

    #[Inject]
    protected PluginServer $pluginServer;

    #[Inject]
    protected Redis $redis;

    #[RequestMapping(path: 'install', methods: 'post')]
    public function install(): array
    {
        if ($this->installed()) {
            return $this->Fail('系统已经完成初始化');
        }

        $environmentErrors = $this->detectEnvironment();
        if ($environmentErrors !== []) {
            return $this->Fail(implode('；', $environmentErrors));
        }

        $data = [
            'site_name' => trim((string) $this->request->input('site_name', 'Ai视频站')),
            'username' => trim((string) $this->request->input('username', '')),
            'email' => trim((string) $this->request->input('email', '')),
            'password' => (string) $this->request->input('password', ''),
            'db_host' => trim((string) $this->request->input('db_host', 'mysql')),
            'db_port' => (int) $this->request->input('db_port', 3306),
            'db_database' => trim((string) $this->request->input('db_database', '')),
            'db_username' => trim((string) $this->request->input('db_username', 'root')),
            'db_password' => (string) $this->request->input('db_password', ''),
        ];

        $error = $this->validateInput($data);
        if ($error !== '') {
            return $this->Fail($error);
        }

        try {
            $restartRequired = $this->databaseConfigChanged($data);
            if ($restartRequired && (!is_file(BASE_PATH . '/.env') || !is_writable(BASE_PATH . '/.env'))) {
                throw new \RuntimeException('.env 不可写，无法保存页面填写的数据库配置');
            }

            $pdo = $this->createDatabaseIfMissing($data);
            $prefix = trim((string) env('DB_PREFIX', ''));
            $this->versionServer->updateDatabase($pdo, $data['db_database'], $prefix);
            $pdo->beginTransaction();
            try {
                $adminId = $this->createAdmin($pdo, $prefix, $data);
                $this->importInitialPlugins($pdo, $prefix, $adminId);
                $appId = $this->createInitialApp($pdo, $prefix, $adminId, $data['site_name']);
                $this->bindInitialPlugin($pdo, $prefix, $appId);
                $pdo->commit();
            } catch (\Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
            if ($restartRequired) {
                $this->persistDatabaseConfig($data);
            }

            $installedFile = BASE_PATH . '/installed';
            if (file_put_contents($installedFile, json_encode([
                'installed_at' => date(DATE_ATOM),
                'admin_id' => $adminId,
            ], JSON_UNESCAPED_UNICODE)) === false) {
                throw new \RuntimeException('初始化已完成，但创建 installed 标记文件失败，请检查项目根目录权限');
            }

        } catch (\Throwable $e) {
            return $this->Fail($e->getMessage());
        }

        return $this->Success([
            'restart_required' => $restartRequired,
        ], $restartRequired ? '数据库安装完成，请重启应用容器' : '安装完成');
    }

    private function detectEnvironment(): array
    {
        $errors = [];
        if (PHP_VERSION_ID < 80100) {
            $errors[] = 'PHP 版本必须为 8.1 或更高，当前为 ' . PHP_VERSION;
        }

        $extensions = ['pdo_mysql', 'redis', 'swoole', 'mbstring', 'openssl', 'zip', 'intl', 'gd', 'bcmath', 'sockets', 'pcntl'];
        foreach ($extensions as $extension) {
            if (!extension_loaded($extension)) {
                $errors[] = '缺少 PHP 扩展：' . $extension;
            }
        }

        if (is_dir(BASE_PATH . '/runtime') && !is_writable(BASE_PATH . '/runtime')) {
            $errors[] = 'runtime 目录不可写';
        }
        if (!is_writable(BASE_PATH)) {
            $errors[] = '项目根目录不可写，无法创建 installed 文件';
        }

        try {
            if (!(bool) $this->redis->ping()) {
                $errors[] = 'Redis 连接失败';
            }
        } catch (\Throwable $e) {
            $errors[] = 'Redis 连接失败：' . $e->getMessage();
        }

        if (!$this->ffmpegAvailable()) {
            $errors[] = 'FFmpeg 未安装';
        }

        return $errors;
    }

    private function ffmpegAvailable(): bool
    {
        foreach (['/usr/bin/ffmpeg', '/usr/local/bin/ffmpeg'] as $path) {
            if (is_executable($path)) {
                return true;
            }
        }
        if (!function_exists('shell_exec')) {
            return false;
        }
        return trim((string) shell_exec('command -v ffmpeg 2>/dev/null')) !== '';
    }

    private function createDatabaseIfMissing(array $data): \PDO
    {
        $host = $data['db_host'];
        $port = $data['db_port'];
        $database = $data['db_database'];
        $username = $data['db_username'];
        $password = $data['db_password'];

        $pdo = new \PDO(
            sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $host, $port),
            $username,
            $password,
            [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
        );
        $exists = $pdo->prepare(
            'SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = ?'
        );
        $exists->execute([$database]);
        if (!$exists->fetchColumn()) {
            $charset = preg_replace('/[^A-Za-z0-9_]/', '', (string) env('DB_CHARSET', 'utf8mb4')) ?: 'utf8mb4';
            $collation = preg_replace('/[^A-Za-z0-9_]/', '', (string) env('DB_COLLATION', 'utf8mb4_unicode_ci')) ?: 'utf8mb4_unicode_ci';
            $quoted = '`' . str_replace('`', '``', $database) . '`';
            $pdo->exec("CREATE DATABASE {$quoted} CHARACTER SET {$charset} COLLATE {$collation}");
        }

        return new \PDO(
            sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $database),
            $username,
            $password,
            [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
        );
    }

    private function installed(): bool
    {
        return is_file(BASE_PATH . '/installed');
    }

    private function validateInput(array $data): string
    {
        if ($data['site_name'] === '' || mb_strlen($data['site_name']) > 100) {
            return '站点名称不能为空且不能超过 100 个字符';
        }
        if (!preg_match('/^[A-Za-z0-9]{6,32}$/', $data['username'])) {
            return '管理员账号必须为 6-32 位英文或数字';
        }
        if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            return '请输入有效邮箱';
        }
        if (strlen($data['password']) < 8) {
            return '密码至少 8 位';
        }
        if ($data['db_host'] === '' || preg_match('/\s/', $data['db_host'])) {
            return '数据库主机不能为空且不能包含空格';
        }
        if ($data['db_port'] < 1 || $data['db_port'] > 65535) {
            return '数据库端口必须在 1-65535 之间';
        }
        if (!preg_match('/^[A-Za-z0-9_]+$/', $data['db_database'])) {
            return '数据库名称只能包含英文、数字和下划线';
        }
        if ($data['db_username'] === '') {
            return '数据库账号不能为空';
        }
        if ($data['db_password'] === '') {
            return '数据库密码不能为空';
        }
        return '';
    }

    private function databaseConfigChanged(array $data): bool
    {
        return (string) env('DB_HOST', 'mysql') !== $data['db_host']
            || (int) env('DB_PORT', 3306) !== $data['db_port']
            || (string) env('DB_DATABASE', '') !== $data['db_database']
            || (string) env('DB_USERNAME', '') !== $data['db_username']
            || (string) env('DB_PASSWORD', '') !== $data['db_password'];
    }

    private function createAdmin(\PDO $pdo, string $prefix, array $data): int
    {
        $table = '`' . $prefix . 'admin`';
        $exists = $pdo->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();
        if ((int) $exists > 0) {
            throw new \RuntimeException('系统已经完成初始化');
        }
        $statement = $pdo->prepare(
            "INSERT INTO {$table}
            (`username`, `password`, `status`, `type`, `usetype`, `adminid`, `email`, `name`, `created_at`, `updated_at`)
            VALUES (?, ?, 0, 30, 0, 0, ?, '站点管理员', NOW(), NOW())"
        );
        $statement->execute([
            $data['username'],
            password_hash($data['password'], PASSWORD_BCRYPT),
            $data['email'],
        ]);
        return (int) $pdo->lastInsertId();
    }

    private function importInitialPlugins(\PDO $pdo, string $prefix, int $adminId): void
    {
        $table = '`' . $prefix . 'plugin`';
        $query = $pdo->prepare("SELECT `id` FROM {$table} WHERE `key` = ? LIMIT 1");
        foreach ($this->pluginServer->getTempPlugins() as $plugin) {
            $query->execute([$plugin['id']]);
            if ($query->fetchColumn()) {
                continue;
            }
            $insert = $pdo->prepare(
                "INSERT INTO {$table}
                (`adminid`, `name`, `desc`, `key`, `thumb`, `number`, `path`, `detail`, `ishide`, `status`, `isauth`)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $insert->execute([
                $adminId,
                $plugin['name'],
                $plugin['desc'],
                $plugin['id'],
                $plugin['icon'] ?? '',
                $plugin['number'] ?? 0,
                $plugin['path'] ?? '',
                !empty($plugin['desc']) ? base64_encode($plugin['desc']) : '',
                $plugin['ishide'] ?? 0,
                $plugin['status'] ?? 0,
                $plugin['isauth'] ?? 0,
            ]);
        }
    }

    private function createInitialApp(\PDO $pdo, string $prefix, int $adminId, string $name): int
    {
        $appTable = '`' . $prefix . 'apps`';
        $accountTable = '`' . $prefix . 'apps_account`';
        $insert = $pdo->prepare(
            "INSERT INTO {$appTable}
            (`name`, `tel`, `remark`, `headimg`, `status`, `endtime`, `adminid`, `unset`, `created_at`, `updated_at`)
            VALUES (?, '', '安装向导创建', '', 0, 0, ?, 0, NOW(), NOW())"
        );
        $insert->execute([$name, $adminId]);
        $appId = (int) $pdo->lastInsertId();

        $account = $pdo->prepare(
            "INSERT INTO {$accountTable}
            (`uniacid`, `adminid`, `isact`, `created_at`, `updated_at`)
            VALUES (?, ?, 1, NOW(), NOW())"
        );
        $account->execute([$appId, $adminId]);
        return $appId;
    }

    private function bindInitialPlugin(\PDO $pdo, string $prefix, int $appId): void
    {
        $table = '`' . $prefix . 'apps_plugin`';
        $query = $pdo->prepare("SELECT `id` FROM {$table} WHERE `uniacid` = ? AND `plugin` = ? LIMIT 1");
        foreach ($this->pluginServer->getTempPlugins() as $plugin) {
            $query->execute([$appId, $plugin['id']]);
            if ($query->fetchColumn()) {
                continue;
            }
            $insert = $pdo->prepare(
                "INSERT INTO {$table}
                (`uniacid`, `plugin`, `ismenu`, `status`, `created_at`, `updated_at`)
                VALUES (?, ?, 0, 1, NOW(), NOW())"
            );
            $insert->execute([$appId, $plugin['id']]);
        }
    }

    private function persistDatabaseConfig(array $data): void
    {
        $path = BASE_PATH . '/.env';
        $content = file_get_contents($path);
        if ($content === false) {
            throw new \RuntimeException('读取 .env 失败');
        }
        $values = [
            'DB_HOST' => $data['db_host'],
            'DB_PORT' => (string) $data['db_port'],
            'DB_DATABASE' => $data['db_database'],
            'DB_USERNAME' => $data['db_username'],
            'DB_PASSWORD' => $data['db_password'],
        ];
        foreach ($values as $key => $value) {
            $value = str_replace(["\r", "\n"], '', (string) $value);
            $line = $key . '=' . $value;
            if (preg_match('/^' . $key . '=.*$/m', $content)) {
                $content = preg_replace('/^' . $key . '=.*$/m', $line, $content);
            } else {
                $content = rtrim($content) . PHP_EOL . $line . PHP_EOL;
            }
        }
        if (file_put_contents($path, $content, LOCK_EX) === false) {
            throw new \RuntimeException('保存数据库配置到 .env 失败');
        }
    }

}
