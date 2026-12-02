<?php

declare(strict_types = 1);

namespace App\Server\Site;

use Hyperf\Di\Annotation\Inject;
use Hyperf\Cache\Annotation\Cacheable;
use Hyperf\Cache\Annotation\CacheEvict;
use Hyperf\Config\Annotation\Value;
use Hyperf\Guzzle\ClientFactory;
use Hyperf\Redis\Redis;
use Psr\Container\ContainerInterface;

use App\Server\Site\AdminServer;
use App\Server\Settings\SettingServer;
use App\Common\StatusCode;
use App\Common\Util;

use App\Annotation\Avalidate;
use Hyperf\DbConnection\Db;

class VersionServer
{

    #[Inject]
    protected AdminServer $adminServer;

    #[Inject]
    protected SettingServer $settingServer;

    #[Inject]
    protected Util $util;

    #[Inject]
    protected ClientFactory $clientFactory;

    #[Inject]
    protected Redis $redis;

    const API_URL_BASE = 'http://zofui886.cn';
    const API_URL = self::API_URL_BASE . '/api/v1/';

    private const UPDATE_LOCK_KEY = 'site:version:update:lock';

    private const UPDATE_LOCK_TTL = 1800;

    private const UPDATE_BLACKLIST_DIRECTORIES = ['runtime'];

    private const UPDATE_PACKAGE_SYNC_DIRECTORIES = ['config', 'app', 'db', 'template/web', 'template/mobile'];

    private function getDelFiles($oldfile,$newfile)
    {
        $list = [];
        $oldIterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($oldfile, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($oldIterator as $oldItem) {
            $relativePath = substr($oldItem->getPathname(), strlen($oldfile));
            $targetPath = rtrim($newfile, '/') . '/' . $relativePath;
            if(!file_exists($targetPath)){
                $list[] = $oldItem->getPathname();
            }
        }
        return $list;
    }


    /**
     * 按文件名顺序执行 db 目录下的全部 SQL 脚本。
     */
    public function updateDatabase(?\PDO $pdo = null, string $database = '', string $tablePrefix = ''): array
    {
        $dbPath = BASE_PATH . '/db';
        if (!is_dir($dbPath)) {
            return statusCode::ERR('数据库脚本目录不存在：' . $dbPath);
        }

        $files = glob($dbPath . '/*.sql') ?: [];
        usort($files, function (string $a, string $b): int {
            $va = $this->extractVersion(basename($a));
            $vb = $this->extractVersion(basename($b));
        
            // 两边都是版本号格式：按版本逐段比较
            if ($va !== null && $vb !== null) {
                return $this->compareVersion($va, $vb);
            }
        
            // 只有一个是版本号格式：版本号文件排前面（可按需改成排后面）
            if ($va !== null) {
                return -1;
            }
            if ($vb !== null) {
                return 1;
            }
        
            // 都不是版本号：保留原来的自然排序（忽略大小写）
            return strnatcasecmp(basename($a), basename($b));
        });
        if ($files === []) {
            return statusCode::ERR('数据库脚本目录中没有 SQL 文件：' . $dbPath);
        }

        $connection = $pdo === null ? Db::connection() : null;
        $database = $pdo === null
            ? trim((string) $connection->getDatabaseName())
            : trim($database);
        if ($database === '') {
            return statusCode::ERR('数据库连接未配置数据库名，请检查 DB_DATABASE');
        }
        if ($connection !== null) {
            $connection->unprepared('USE `' . str_replace('`', '``', $database) . '`');
            $tablePrefix = trim((string) $connection->getTablePrefix());
        } else {
            $tablePrefix = trim($tablePrefix);
            $pdo->exec('USE `' . str_replace('`', '``', $database) . '`');
        }
        if ($tablePrefix !== '' && !preg_match('/^[A-Za-z0-9_]+$/', $tablePrefix)) {
            return statusCode::ERR('数据库表前缀格式不正确，请检查 DB_PREFIX');
        }
        $results = [];

        foreach ($files as $file) {
            $sql = file_get_contents($file);
            if ($sql === false) {
                return statusCode::ERR('数据库脚本读取失败：' . $file);
            }

            // 原始 SQL 不会自动应用连接表前缀。
            $sql = str_replace(
                ['`aiv_', "'aiv_"],
                ['`' . $tablePrefix, "'" . $tablePrefix],
                $sql
            );
            $statements = $this->splitSqlStatements($sql);
            foreach ($statements as $index => $statement) {
                try {
                    if ($pdo !== null) {
                        $pdo->exec($statement);
                    } else {
                        $connection->unprepared($statement);
                    }
                } catch (\Throwable $throwable) {
                    return statusCode::ERR(
                        sprintf(
                            '数据库脚本 %s 第 %d 条语句执行失败：%s',
                            basename($file),
                            $index + 1,
                            $throwable->getMessage()
                        )
                    );
                }
            }

            $results[] = [
                'file' => basename($file),
                'statements' => count($statements),
            ];
        }

        return $results;
    }


    /**
     * 从文件名中提取版本号，如 "1.0.11.sql" => [1, 0, 11]
     * 不符合版本号格式的返回 null
     */
    private function extractVersion(string $filename): ?array
    {
        // 去掉 .sql 后缀，要求整体是 数字.数字.数字... 的形式
        $name = preg_replace('/\.sql$/i', '', $filename);
        if ($name === null || !preg_match('/^\d+(?:\.\d+)*$/', $name)) {
            return null;
        }

        return array_map('intval', explode('.', $name));
    }

    /**
     * 逐段比较版本号，段数不同时缺失的段按 0 处理（1.0 == 1.0.0）
     */
    private function compareVersion(array $a, array $b): int
    {
        $len = max(count($a), count($b));
        for ($i = 0; $i < $len; $i++) {
            $numA = $a[$i] ?? 0;
            $numB = $b[$i] ?? 0;
            if ($numA !== $numB) {
                return $numA <=> $numB;
            }
        }

        return 0;
    }

    /**
     * 拆分 SQL 语句，忽略字符串、反引号和注释中的分号。
     */
    private function splitSqlStatements(string $sql): array
    {
        $sql = ltrim($sql, "\xEF\xBB\xBF");
        $statements = [];
        $statement = '';
        $quote = '';
        $escaped = false;
        $lineComment = false;
        $blockComment = false;
        $length = strlen($sql);

        for ($index = 0; $index < $length; $index++) {
            $char = $sql[$index];
            $next = $index + 1 < $length ? $sql[$index + 1] : '';

            if ($lineComment) {
                if ($char === "\n") {
                    $lineComment = false;
                    $statement .= $char;
                }
                continue;
            }

            if ($blockComment) {
                if ($char === '*' && $next === '/') {
                    $blockComment = false;
                    $index++;
                    $statement .= ' ';
                }
                continue;
            }

            if ($quote !== '') {
                $statement .= $char;
                if ($escaped) {
                    $escaped = false;
                    continue;
                }
                if ($char === '\\') {
                    $escaped = true;
                    continue;
                }
                if ($char === $quote) {
                    $quote = '';
                }
                continue;
            }

            if ($char === '-' && $next === '-') {
                $lineComment = true;
                $index++;
                continue;
            }
            if ($char === '#') {
                $lineComment = true;
                continue;
            }
            if ($char === '/' && $next === '*') {
                $blockComment = true;
                $index++;
                continue;
            }
            if ($char === "'" || $char === '"' || $char === '`') {
                $quote = $char;
                $statement .= $char;
                continue;
            }
            if ($char === ';') {
                $statement = trim($statement);
                if ($statement !== '') {
                    $statements[] = $statement;
                }
                $statement = '';
                continue;
            }

            $statement .= $char;
        }

        $statement = trim($statement);
        if ($statement !== '') {
            $statements[] = $statement;
        }

        return $statements;
    }

    /**
     * 复制目录（递归）
     */
    private function copyDir(string $source, string $destination): void
    {
        $dirIterator = new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS);
        $iterator = new \RecursiveIteratorIterator($dirIterator, \RecursiveIteratorIterator::SELF_FIRST);

        $source = rtrim($source, '/');
        foreach ($iterator as $item) {
            $subPath = ltrim(str_replace($source, '', $item->getPathname()), '/');
            $targetPath = rtrim($destination, '/') . '/' . $subPath;

            if ($item->isDir()) {
                if (!is_dir($targetPath)) {
                    mkdir($targetPath, 0755, true);
                }
            } else {
                if (!is_dir(dirname($targetPath))) {
                    mkdir(dirname($targetPath), 0755, true);
                }

                // 先比较2个文件是否存在，是否一样，旧的不存在或者新旧不一样才复制过来
                if (!file_exists($targetPath) || md5_file($item->getPathname()) !== md5_file($targetPath)) {
                    copy($item->getPathname(), $targetPath);
                }
            }
        }
    }


    /**
     * 处理更新文件夹
     */
    public function dealFile($type,$list)
    {
        if($type == 'delete'){

            $list = json_decode($list,true);
            if(empty($list) || !is_array($list)){
                statusCode::ERR('无数据处理');
            }

            foreach($list as $v){
                if(empty($v)){
                    continue;
                }

                $file = BASE_PATH . '/version/' . $v . '/';
                if(file_exists($file)){
                    $this->deleteDir($file);
                }
            }
        }elseif($type == 'deleteall'){
            $dir = BASE_PATH . '/version/';

            // 读取目录下的所有文件，然后循环删除
            if (is_dir($dir)) {
                $this->deleteDirInside($dir);
            }
        }

        return true;
    }
    
    /**
     * 删除目录
     */
    public function deleteDir(string $dir): void
    {
        if (!file_exists($dir) && !is_link($dir)) {
            return;
        }
        if (is_file($dir) || is_link($dir)) {
            if (!@unlink($dir)) {
                StatusCode::ERR('删除文件失败：' . $dir);
            }
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            $path = $item->getPathname();
            if ($item->isLink() || $item->isFile()) {
                if (!@unlink($path)) {
                    StatusCode::ERR('删除文件失败：' . $path);
                }
                continue;
            }
            if ($item->isDir() && !@rmdir($path)) {
                StatusCode::ERR('删除目录失败：' . $path);
            }
        }
        if (!@rmdir($dir)) {
            StatusCode::ERR('删除目录失败：' . $dir);
        }
    }

    private function cleanupUpdateTempDir(string $dir): void
    {
        try {
            $this->deleteDir($dir);
        } catch (\Throwable $e) {
            // 临时目录清理失败不能覆盖已经完成的更新结果。
        }
    }

    /**
     * 删除目录里的内容
     */
    public function deleteDirInside($dir)
    {
        if(is_dir($dir)){
            $files = scandir($dir);
            foreach ($files as $file) {
                if ($file === '.' || $file === '..') {
                    continue;
                }
                $filePath = $dir . '/' . $file;
                if (is_dir($filePath)) {
                    $this->deleteDir($filePath);
                } else {
                    unlink($filePath);
                }
            }
        }
    }

    /**
     * 获取整包版本相对当前程序的待更新文件和待删除文件
     */
    public function getUpdateFile(string $id): array
    {
        $this->checkVersion($id);
        $versionDir = rtrim(BASE_PATH . '/version/' . $id, '/');
        if (!is_dir($versionDir)) {
            StatusCode::ERR('目标版本文件不存在');
        }

        $list = [];
        $deleteList = [];
        foreach ($this->packageUpdateDirectories($id) as $item) {
            $source = $item['source'];
            $target = $item['target'];
            if (!is_dir($source)) {
                continue;
            }

            if ($item['type'] === 'database') {
                $files = glob($source . '/*.sql') ?: [];
                sort($files);
                foreach ($files as $file) {
                    $targetFile = rtrim($target, '/') . '/' . basename($file);
                    if (!is_file($targetFile) || md5_file($file) !== md5_file($targetFile)) {
                        $list[] = 'db/' . basename($file);
                    }
                }
                continue;
            }

            if (!is_dir($target)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::SELF_FIRST
            );
            foreach ($iterator as $file) {
                if (!$file->isFile()) {
                    continue;
                }
                $relative = ltrim(str_replace('\\', '/', substr(
                    $file->getPathname(),
                    strlen(rtrim($source, DIRECTORY_SEPARATOR)) + 1
                )), '/');
                $targetFile = rtrim($target, '/') . '/' . $relative;
                if (!is_file($targetFile) || md5_file($file->getPathname()) !== md5_file($targetFile)) {
                    $list[] = $item['name'] . '/' . $relative;
                }
            }

            if (!empty($item['delete_missing'])) {
                foreach ($this->getDelFiles($target, $source) as $oldFile) {
                    $relative = ltrim(str_replace('\\', '/', substr(
                        $oldFile,
                        strlen(rtrim($target, DIRECTORY_SEPARATOR)) + 1
                    )), '/');
                    $deleteList[] = $item['name'] . '/' . $relative;
                }
            }
        }

        sort($list);
        sort($deleteList);
        return [
            'list' => array_values(array_unique($list)),
            'dellist' => array_values(array_unique($deleteList)),
            'version' => $id,
        ];
    }

    /**
     * 应用本地已经解压的整包版本
     */
    public function updateFile(string $id): array
    {
        $this->checkVersion($id);
        $versionDir = rtrim(BASE_PATH . '/version/' . $id, '/');
        if (!is_dir($versionDir)) {
            StatusCode::ERR('版本文件不存在');
        }
        if (strpos(BASE_PATH, 'hyperf.zofui.cn') !== false) {
            StatusCode::ERR('开发环境不能更新版本');
        }

        $databaseChanged = false;
        foreach ($this->packageUpdateDirectories($id) as $item) {
            $source = $item['source'];
            $target = $item['target'];
            if (!is_dir($source)) {
                continue;
            }

            if ($item['type'] === 'database') {
                $sqlFiles = glob($source . '/*.sql') ?: [];
                if ($sqlFiles !== []) {
                    $this->copyDir($source, $target);
                    $databaseChanged = true;
                }
                continue;
            }

            if ($item['type'] === 'copy') {
                if (is_dir($target)) {
                    $this->deleteDirInside($target);
                }
                $this->copyDir($source, $target);
                continue;
            }

            $this->copyDir($source, $target);
            if (!empty($item['delete_missing'])) {
                $this->deleteMissingFiles($target, $source);
            }
        }

        if ($databaseChanged) {
            $this->updateDatabase();
        }

        return $this->getUpdateFile($id);
    }

    private function packageUpdateDirectories(string $version): array
    {
        $versionDir = BASE_PATH . '/version/' . $version;
        return [
            [
                'name' => 'db',
                'type' => 'database',
                'source' => $versionDir . '/db',
                'target' => BASE_PATH . '/db',
            ],
            [
                'name' => 'config',
                'type' => 'replace',
                'source' => $versionDir . '/config',
                'target' => BASE_PATH . '/config',
                'delete_missing' => true,
            ],
            [
                'name' => 'app',
                'type' => 'replace',
                'source' => $versionDir . '/app',
                'target' => BASE_PATH . '/app',
                'delete_missing' => true,
            ],
            [
                'name' => 'wsocket',
                'type' => 'replace',
                'source' => $versionDir . '/wsocket',
                'target' => BASE_PATH . '/wsocket',
                'delete_missing' => true,
            ],
            [
                'name' => 'template',
                'type' => 'copy',
                'source' => $versionDir . '/template',
                'target' => BASE_PATH . '/template',
            ],
        ];
    }

    private function deleteMissingFiles(string $targetDir, string $sourceDir): void
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($targetDir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $targetFile) {
            $relative = substr($targetFile->getPathname(), strlen(rtrim($targetDir, DIRECTORY_SEPARATOR)));
            $sourceFile = rtrim($sourceDir, '/') . '/' . ltrim($relative, '/');
            if (file_exists($sourceFile)) {
                continue;
            }
            if ($targetFile->isFile()) {
                @unlink($targetFile->getPathname());
            } elseif ($targetFile->isDir()) {
                @rmdir($targetFile->getPathname());
            }
        }
    }

    private function applyPackageUpdate(array $updateData): array
    {
        $release = is_array($updateData['release'] ?? null) ? $updateData['release'] : [];
        $package = is_array($updateData['package'] ?? null) ? $updateData['package'] : [];
        $version = (string) ($release['version'] ?? '');
        $downloadUrl = (string) ($package['download_url'] ?? '');
        $this->checkVersion($version);
        if ($downloadUrl === '') {
            StatusCode::ERR('更新包数据不正确');
        }

        $tempFile = tempnam(sys_get_temp_dir(), 'aivideo_update_');
        if ($tempFile === false) {
            StatusCode::ERR('无法创建更新临时文件');
        }

        $tempDir = sys_get_temp_dir() . '/aivideo_update_' . bin2hex(random_bytes(6));
        try {
            $this->downloadPackage($downloadUrl, $tempFile, $package);
            $this->extractPackage($tempFile, $tempDir);
            $copyInfo = $this->copyPackageToRoot($tempDir, BASE_PATH);
            if ($copyInfo['database']) {
                $this->updateDatabase();
            }
        } finally {
            if (is_dir($tempDir)) {
                $this->cleanupUpdateTempDir($tempDir);
            }
            if (is_file($tempFile)) {
                @unlink($tempFile);
            }
        }

        return [
            'version' => $version,
            'release' => $release,
            'files_updated' => $copyInfo['files'] ?? 0,
            'files_deleted' => $copyInfo['deleted'] ?? 0,
            'message' => '更新完成',
        ];
    }

    private function copyPackageToRoot(string $sourceDir, string $targetDir): array
    {
        $count = 0;
        $deleted = 0;
        $database = false;
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($sourceDir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $item) {
            $relative = ltrim(str_replace('\\', '/', substr(
                $item->getPathname(),
                strlen(rtrim($sourceDir, DIRECTORY_SEPARATOR)) + 1
            )), '/');
            if ($relative === '' || $this->isBlacklistedUpdatePath($relative)) {
                continue;
            }

            $target = rtrim($targetDir, '/') . '/' . $relative;
            if ($item->isDir()) {
                if (!is_dir($target) && !mkdir($target, 0755, true) && !is_dir($target)) {
                    StatusCode::ERR('创建更新目录失败：' . $relative);
                }
                continue;
            }

            $directory = dirname($target);
            if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
                StatusCode::ERR('创建更新目录失败：' . $relative);
            }
            if (!copy($item->getPathname(), $target)) {
                StatusCode::ERR('覆盖更新文件失败：' . $relative);
            }
            $count++;
            if (str_starts_with($relative, 'db/')) {
                $database = true;
            }
        }

        foreach (self::UPDATE_PACKAGE_SYNC_DIRECTORIES as $relativeDir) {
            $source = rtrim($sourceDir, '/') . '/' . $relativeDir;
            if (!is_dir($source)) {
                continue;
            }
            $deleted += $this->deleteMissingPackageFiles(
                rtrim($targetDir, '/') . '/' . $relativeDir,
                $source
            );
        }

        return [
            'files' => $count,
            'deleted' => $deleted,
            'database' => $database,
        ];
    }

    private function deleteMissingPackageFiles(string $targetDir, string $sourceDir): int
    {
        if (!is_dir($targetDir)) {
            return 0;
        }

        $deleted = 0;
        $sourceDir = rtrim($sourceDir, '/');
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($targetDir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            $relative = ltrim(str_replace('\\', '/', substr(
                $item->getPathname(),
                strlen(rtrim($targetDir, DIRECTORY_SEPARATOR)) + 1
            )), '/');
            $source = $sourceDir . '/' . $relative;
            if (file_exists($source) || is_link($source)) {
                continue;
            }

            $path = $item->getPathname();
            if ($item->isDir() && !$item->isLink()) {
                if (!@rmdir($path)) {
                    StatusCode::ERR('删除更新目录中已移除的文件失败：' . $relative);
                }
            } elseif (!@unlink($path)) {
                StatusCode::ERR('删除更新目录中已移除的文件失败：' . $relative);
            } else {
                $deleted++;
            }
        }

        return $deleted;
    }

    private function isBlacklistedUpdatePath(string $path): bool
    {
        $root = strtolower(explode('/', str_replace('\\', '/', ltrim($path, '/')))[0] ?? '');
        return in_array($root, self::UPDATE_BLACKLIST_DIRECTORIES, true);
    }

    
    private function applyFilesUpdate(array $updateData): array
    {
        $appliedFiles = 0;
        $databaseChanged = false;
        $release = is_array($updateData['release'] ?? null) ? $updateData['release'] : [];
        $files = is_array($updateData['files'] ?? null) ? $updateData['files'] : [];
        if ($files === []) {
            StatusCode::ERR('更新中心未返回待更新文件');
        }

        foreach ($files as $file) {
            if (!is_array($file)) {
                continue;
            }
            $path = (string) ($file['path'] ?? '');
            if ($path === '' || $this->isBlacklistedUpdatePath($path)) {
                continue;
            }
            $this->applySingleFile($file);
            $appliedFiles++;
            if (str_starts_with(str_replace('\\', '/', $path), 'db/')) {
                $databaseChanged = true;
            }
        }

        if ($databaseChanged) {
            $this->updateDatabase();
        }
        if ($appliedFiles === 0) {
            StatusCode::ERR('待更新文件均位于受保护目录');
        }

        return [
            'version' => (string) ($release['version'] ?? $this->getLocalVersionInfo()['version']),
            'release' => $release,
            'files_updated' => $appliedFiles,
            'message' => '文件更新完成',
        ];
    }

    private function applySingleFile(array $file): void
    {
        $path = trim((string) ($file['path'] ?? ''));
        $expectedMd5 = strtolower(trim((string) ($file['md5'] ?? '')));
        if (!preg_match('/^[a-f0-9]{32}$/', $expectedMd5)) {
            StatusCode::ERR('更新文件 MD5 不正确：' . $path);
        }
        $target = $this->resolveUpdateTargetPath($path);

        $result = $this->requestUpdateCenter('update/file', [
            'path' => $path,
            'md5' => $expectedMd5,
        ], false);
        if ((int) ($result['status'] ?? 0) !== 200) {
            StatusCode::ERR((string) ($result['message'] ?? '读取更新文件失败：' . $path));
        }

        $data = is_array($result['data'] ?? null) ? $result['data'] : [];
        if ((string) ($data['path'] ?? '') !== $path) {
            StatusCode::ERR('更新文件路径校验失败：' . $path);
        }
        $content = base64_decode((string) ($data['content_base64'] ?? ''), true);
        if ($content === false) {
            StatusCode::ERR('更新文件内容解码失败：' . $path);
        }
        if (!hash_equals($expectedMd5, md5($content))) {
            StatusCode::ERR('更新文件 MD5 校验失败：' . $path);
        }
        $expectedSize = (int) ($file['size'] ?? $data['size'] ?? 0);
        if ($expectedSize > 0 && strlen($content) !== $expectedSize) {
            StatusCode::ERR('更新文件大小校验失败：' . $path);
        }

        $directory = dirname($target);
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            StatusCode::ERR('创建更新文件目录失败：' . $path);
        }
        if (file_put_contents($target, $content, LOCK_EX) === false) {
            StatusCode::ERR('写入更新文件失败：' . $path);
        }
    }

    private function resolveUpdateTargetPath(string $path): string
    {
        $path = str_replace('\\', '/', trim($path));
        $segments = explode('/', $path);
        if ($path === ''
            || str_starts_with($path, '/')
            || str_contains($path, "\0")
            || preg_match('/^[A-Za-z]:/', $path)
            || in_array('.', $segments, true)
            || in_array('..', $segments, true)
            || in_array('', $segments, true)
            || $this->isBlacklistedUpdatePath($path)
        ) {
            StatusCode::ERR('更新文件路径不合法：' . $path);
        }
        return rtrim(BASE_PATH, '/') . '/' . $path;
    }

    private function acquireUpdateLock(): string
    {
        $token = bin2hex(random_bytes(16));
        $locked = $this->redis->set(
            CACHE_PREFIX . self::UPDATE_LOCK_KEY,
            $token,
            ['NX', 'EX' => self::UPDATE_LOCK_TTL]
        );
        if (!$locked) {
            StatusCode::ERR('系统正在更新，请勿重复提交');
        }
        return $token;
    }

    private function releaseUpdateLock(string $token): void
    {
        if ($token === '') {
            return;
        }
        $key = CACHE_PREFIX . self::UPDATE_LOCK_KEY;
        try {
            $current = $this->redis->get($key);
            if ($current !== false && hash_equals((string) $current, $token)) {
                $this->redis->del($key);
            }
        } catch (\Throwable $e) {
            // 锁会在 TTL 到期后自动释放，不能因释放失败覆盖更新结果。
        }
    }



    /**
     * 更新中心授权与版本状态
     */
    public function getUpdateStatus(string $domain): array
    {
        $versionInfo = $this->getLocalVersionInfo();
        $licenseKey = $this->settingServer->getSavedLicenseKey();

        $data = [
            'api_url' => self::API_URL_BASE,
            'authorized' => false,
            'has_license' => $licenseKey !== '',
            'apikey' => $licenseKey !== '' ? $this->maskLicenseKey($licenseKey) : '',
            'status_text' => $licenseKey === '' ? '未设置授权密钥' : '待检查授权',
            'local_version' => $versionInfo['version'],
            'local_date' => $versionInfo['date'],
            'latest_version' => '',
            'latest_date' => '',
            'has_update' => false,
            'can_update' => false,
            'delivery' => '',
            'release' => [],
            'package' => [],
            'files' => [],
            'notices' => [],
            'records' => [],
            'checked_at' => date('Y-m-d H:i:s'),
            'message' => '',
            'version' => [],
        ];

        if (empty($licenseKey)) {
            return $data;
        }

        $result = [];
        $records = [];
        $errors = [];
        $checkLoaded = false;
        try {
            $result = $this->requestUpdateCenter('update/check', []);
            $checkLoaded = true;
        } catch (\Throwable $e) {
            $errors[] = $e->getMessage();
        }

        if ($checkLoaded && (int) ($result['status'] ?? 0) !== 200) {
            $message = $result['message'] ?? '';
            $errors[] = is_string($message) && trim($message) !== ''
                ? trim($message)
                : '更新中心返回异常';
        }

        try {
            $records = $this->requestUpdateCenter('update/updatelog', ['page' => 1, 'pagesize' => 20]);
        } catch (\Throwable $e) {
            $errors[] = $e->getMessage();
        }

        $recordsdata = is_array($records['data'] ?? null) ? $records['data'] : [];
        if(!empty($recordsdata['list'])){
            $data['records'] = $recordsdata['list'];
        }

        $updateData = is_array($result['data'] ?? null) ? $result['data'] : [];
        $release = is_array($updateData['release'] ?? null) ? $updateData['release'] : [];
        $package = is_array($updateData['package'] ?? null) ? $updateData['package'] : [];
        $files = is_array($updateData['files'] ?? null) ? $updateData['files'] : [];
        $version = is_array($updateData['version'] ?? null) ? $updateData['version'] : [];
        $hasUpdate = !empty($updateData['has_update']);
        $delivery = (string) ($updateData['delivery'] ?? '');
        $latestVersion = (string) ($release['version'] ?? '');

        $data['authorized'] = $checkLoaded && (int) ($result['status'] ?? 0) === 200;
        $data['has_update'] = $hasUpdate;
        $data['latest_version'] = $latestVersion !== '' ? $latestVersion : '-';
        $data['latest_date'] = (string) ($release['update_time'] ?? $release['released_at'] ?? '');
        $data['delivery'] = $delivery;
        $data['release'] = $release;
        $data['package'] = $package;
        $data['files'] = $files;
        $data['notices'] = is_array($updateData['notices'] ?? null) ? $updateData['notices'] : [];
        $data['version'] = [
            'name' => $version['name'] ?? '',
            'has_service_fee' => $version['has_service_fee'] ?? 0,
            'service_expire_at' => $version['service_expire_at'] ?? '',
            'service_fee' => $version['service_fee'] ?? 0,
            'can_upgrade' => $version['can_upgrade'] ?? 0,
            'upgrade_button_name' => $version['upgrade_button_name'] ?? '',
            'upgrade_price' => $version['upgrade_price'] ?? 0,
        ];
        $data['can_update'] = $hasUpdate && (
            ($delivery === 'package' && !empty($package['download_url']))
            || ($delivery === 'files' && $files !== [])
        );
        $errors = array_values(array_unique(array_filter($errors)));
        if ($errors !== []) {
            $data['status_text'] = implode('；', $errors);
            $data['message'] = $data['status_text'];
        } else {
            $data['status_text'] = $hasUpdate ? '发现新版本' : '已是最新版本';
            if ($hasUpdate && $delivery === 'files') {
                $data['message'] = '发现需更新的文件';
            }
        }
        return $data;
    }

    /**
     * 生成本地管理员登录官网账户中心的一次性地址
     */
    public function getAccountLoginUrl(): array
    {
        $result = $this->requestUpdateCenter('auth/createtoken', [], false);
        if ((int) ($result['status'] ?? 0) !== 200) {
            StatusCode::ERR((string) ($result['message'] ?? '获取官网登录令牌失败'));
        }
        $token = (string) ($result['data']['token'] ?? '');
        if (empty($result['data']['url'])) {
            StatusCode::ERR('官网登录令牌获取失败');
        }

        return [
            'url' => $result['data']['url'],
            'expires_in' => (int) ($result['data']['expires_in'] ?? 0),
        ];
    }

    /**
     * 设置并验证授权密钥
     */
    public function saveLicenseKey(string $licenseKey): array
    {
        $licenseKey = trim($licenseKey);
        if (strlen($licenseKey) < 8 || strlen($licenseKey) > 256) {
            StatusCode::ERR('授权密钥格式不正确');
        }
        $this->settingServer->saveLicenseKeyValue($licenseKey);

        $result = $this->requestUpdateCenter('update/check',[]);
        if ((int) ($result['status'] ?? 0) !== 200) {
            StatusCode::ERR((string) ($result['message'] ?? '授权无效'));
        }

        return [];
    }

    /**
     * 根据更新中心返回的 delivery 选择整包更新或文件更新
     */
    public function applyUpdate($isreload = false): array
    {
        $licenseKey = $this->settingServer->getSavedLicenseKey();
        if (empty($licenseKey)) {
            StatusCode::ERR('请先设置授权密钥');
        }

        $lockToken = $this->acquireUpdateLock();
        $data = [];
        try {
            $result = $this->requestUpdateCenter('update/check', []);
            if ((int) ($result['status'] ?? 0) !== 200) {
                StatusCode::ERR((string) ($result['message'] ?? '授权无效'));
            }

            $updateData = is_array($result['data'] ?? null) ? $result['data'] : [];
            if (empty($updateData['has_update'])) {
                StatusCode::ERR('当前已是最新版本');
            }

            $delivery = (string) ($updateData['delivery'] ?? '');
            if ($delivery === 'package') {
                $data = $this->applyPackageUpdate($updateData);
            } elseif ($delivery === 'files') {
                $data = $this->applyFilesUpdate($updateData);
            } else {
                StatusCode::ERR('更新中心返回了不支持的更新方式');
            }
            $data['delivery'] = $delivery;
        } finally {
            $this->releaseUpdateLock($lockToken);
        }

        // 检查是否还有更新，有就再更新
        if(!$isreload){
            $result = $this->requestUpdateCenter('update/check', []);
            if (!empty($result['data']['has_update'])) {
                $data = $this->applyUpdate(true);
                return $data;
            }
        }

        $this->writeRestartFlag();
        $data['restarting'] = true;
        $data['message'] = ($data['message'] ?? '更新完成') . '，服务正在重启';

        return $data;
    }

    private function getLocalVersionInfo(): array
    {
        $versionFile = BASE_PATH . '/app/Version/Version.php';
        $info = is_file($versionFile) ? include $versionFile : [];
        if (!is_array($info)) {
            $info = [];
        }
        $date = (string) ($info['update_at'] ?? $info['update'] ?? '');
        if ($date === '' && is_file($versionFile)) {
            $versionMtime = filemtime($versionFile);
            $date = $versionMtime ? date('Y-m-d H:i:s', $versionMtime) : '无';
        }
        return [
            'family' => (string) ($info['family'] ?? '未知'),
            'version' => (string) ($info['version'] ?? '0.0.1'),
            'date' => $date !== '' ? $date : '无',
            'tips' => (string) ($info['desc'] ?? $info['tips'] ?? ''),
        ];
    }


    private function requestUpdateCenter(string $path, array $data, bool $includeFiles = true): array
    {
        $licenseKey = $this->settingServer->getSavedLicenseKey();
        if(empty($licenseKey)){
            StatusCode::ERR('请先设置授权密钥');
        }

        $domain = $this->util->requestUrl()['host'] ?? '';
        if (empty($domain)) {
            StatusCode::ERR('无法获取当前站点域名');
        }
        $currentVersion = $this->getLocalVersionInfo();
        if (!preg_match('/^\d+\.\d+\.\d+$/', $currentVersion['version'])) {
            StatusCode::ERR('本地版本号格式不正确');
        }
        if(empty($currentVersion['family'])){
            StatusCode::ERR('本地应用名不正确');
        }

        try {
            $client = $this->clientFactory->create([
                'timeout' => 30,
                'connect_timeout' => 10,
                'http_errors' => false,
            ]);
            $params = array_merge($data, [
                'license_key' => $licenseKey,
                'domain' => $domain,
                'app_key' => $currentVersion['family'],
                'channel' => 'stable',
                'platform' => 'linux',
                'arch' => 'x64',
                'current_version' => $currentVersion['version'],
            ]);
            if ($includeFiles && !array_key_exists('files', $params)) {
                $params['files'] = $this->buildLocalFileManifest();
            }
            $response = $client->post(self::API_URL . $path, [
                'json' => $params,
            ]);
        } catch (\Throwable $e) {
            StatusCode::ERR('连接更新中心失败：' . $e->getMessage());
        }

        $body = (string) $response->getBody();
        $data = json_decode($body, true);
        if (!is_array($data)) {
            StatusCode::ERR('更新中心返回数据格式错误'.$body);
        }
        return $data;
    }

    private function buildLocalFileManifest(): array
    {
        $manifest = [];
        foreach (['config', 'app', 'db', 'wsocket'] as $root) {
            $directory = BASE_PATH . '/' . $root;
            if (!is_dir($directory)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($iterator as $file) {
                if (!$file->isFile()) {
                    continue;
                }
                $path = ltrim(str_replace('\\', '/', substr(
                    $file->getPathname(),
                    strlen(rtrim(BASE_PATH, DIRECTORY_SEPARATOR)) + 1
                )), '/');
                $md5 = md5_file($file->getPathname());
                if ($md5 === false) {
                    StatusCode::ERR('读取本地文件失败：' . $path);
                }
                $manifest[] = [
                    'path' => $path,
                    'md5' => $md5,
                ];
            }
        }

        usort($manifest, static fn(array $a, array $b): int => strcmp($a['path'], $b['path']));
        return $manifest;
    }


    private function maskLicenseKey(string $licenseKey): string
    {
        $prefix = substr($licenseKey, 0, min(4, strlen($licenseKey)));
        return $prefix . '****';
    }

    private function downloadPackage(string $url, string $tempFile, array $package): void
    {
        try {
            $client = $this->clientFactory->create([
                'timeout' => 300,
                'connect_timeout' => 10,
                'allow_redirects' => true,
                'http_errors' => true,
            ]);
            $client->get($url, ['sink' => $tempFile]);
        } catch (\Throwable $e) {
            StatusCode::ERR('下载更新包失败：' . $e->getMessage());
        }

        $size = filesize($tempFile);
        $expectedSize = (int) ($package['size'] ?? 0);
        if ($size === false || $size <= 0) {
            StatusCode::ERR('下载的更新包为空');
        }
        if ($expectedSize > 0 && $size !== $expectedSize) {
            StatusCode::ERR('更新包大小校验失败');
        }

        $expectedHash = strtolower(trim((string) ($package['hash'] ?? '')));
        if (str_starts_with($expectedHash, 'sha256:')) {
            $expectedHash = substr($expectedHash, 7);
        }
        if (!preg_match('/^[a-f0-9]{64}$/', $expectedHash)) {
            StatusCode::ERR('更新中心未返回有效的 SHA-256');
        }
        $actualHash = hash_file('sha256', $tempFile);
        if ($actualHash === false || !hash_equals($expectedHash, $actualHash)) {
            StatusCode::ERR('更新包 SHA-256 校验失败');
        }
    }

    private function extractPackage(string $zipFile, string $targetDir): void
    {
        $zip = new \ZipArchive();
        if ($zip->open($zipFile) !== true) {
            StatusCode::ERR('更新包无法解压');
        }

        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = str_replace('\\', '/', (string) $zip->getNameIndex($i));
                if ($name === ''
                    || str_starts_with($name, '/')
                    || preg_match('#(^|/)\.\.(/|$)#', $name)
                    || preg_match('/^[A-Za-z]:/', $name)
                ) {
                    StatusCode::ERR('更新包包含非法文件路径');
                }
            }
            if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
                StatusCode::ERR('创建更新临时目录失败');
            }
            if (!$zip->extractTo($targetDir)) {
                StatusCode::ERR('解压更新包失败');
            }
        } finally {
            $zip->close();
        }
    }

    private function writeRestartFlag(): void
    {
        $dir = BASE_PATH . '/restart/';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        file_put_contents($dir . 'restart.txt', (string) time());
    }

    public function checkVersion($version)
    {
        if(empty($version)){
            StatusCode::ERR('版本号不能为空');
        }
        if (!preg_match('/^\d+\.\d+\.\d+$/', $version)) {
            StatusCode::ERR('版本号格式不正确');
        }
        return true;
    }

}
