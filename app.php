<?php

declare(strict_types=1);

$appConfig = require __DIR__ . '/config.php';

function ih_config(?string $key = null)
{
    global $appConfig;
    return $key === null ? $appConfig : ($appConfig[$key] ?? null);
}

/** 统一 JSON 编码：非法 UTF-8 自动替换，极端失败时返回可解析的错误响应。 */
function ih_json_encode($data, bool $pretty = false): string
{
    $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE;
    if ($pretty) {
        $flags |= JSON_PRETTY_PRINT;
    }
    $json = json_encode($data, $flags);
    return $json === false ? '{"code":1,"msg":"响应数据编码失败","data":null}' : $json;
}

function ih_send_json(string $json, int $http): void
{
    http_response_code($http);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header("Content-Security-Policy: default-src 'none'");
    header('Content-Length: ' . strlen($json));
    echo $json;
    exit;
}

function ih_json(int $http, int $code, string $message, $data = null): void
{
    ih_send_json(ih_json_encode(['code' => $code, 'msg' => $message, 'data' => $data]), $http);
}

function ih_json_raw($data, bool $pretty = false): void
{
    ih_send_json(ih_json_encode($data, $pretty), 200);
}

function ih_escape($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function ih_site_title(): string
{
    $title = trim((string)ih_config('site_title'));
    return $title !== '' ? $title : '动漫图床';
}

/** 仅接受合法主机名或 IP（可带端口），避免 Host 头注入污染直链。 */
function ih_valid_http_host(string $host): bool
{
    if ($host === '' || strlen($host) > 253 || strpos($host, "\0") !== false) {
        return false;
    }
    return (bool)preg_match('/^\[[0-9A-Fa-f:.]+\](?::[0-9]{1,5})?$/', $host)
        || (bool)preg_match('/^[A-Za-z0-9](?:[A-Za-z0-9.-]*[A-Za-z0-9])?(?::[0-9]{1,5})?$/', $host);
}

function ih_request_host(): string
{
    $host = trim((string)($_SERVER['HTTP_HOST'] ?? ''));
    if (ih_valid_http_host($host)) {
        return $host;
    }
    $serverName = trim((string)($_SERVER['SERVER_NAME'] ?? ''));
    return ih_valid_http_host($serverName) ? $serverName : 'localhost';
}

/**
 * 首页设备筛选：仅读取显式传入的 device 参数（pc/mobile）。
 * 未传、device=all 或非法值一律返回空字符串，表示不限设备、在全部图片里随机。
 */
function ih_request_device_filter(): string
{
    $value = $_GET['device'] ?? $_POST['device'] ?? '';
    $device = is_scalar($value) ? strtolower(trim((string)$value)) : '';
    return ($device === 'pc' || $device === 'mobile') ? $device : '';
}

function ih_base_url(): string
{
    $configured = trim((string)ih_config('base_url'));
    if ($configured !== '') {
        return rtrim($configured, '/');
    }

    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    return ($https ? 'https://' : 'http://') . ih_request_host();
}

function ih_session_name(): string
{
    return 'IMAGEHOST_SESSION';
}

function ih_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name(ih_session_name());
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function ih_is_admin(): bool
{
    return !empty($_SESSION['imagehost_admin']);
}

function ih_csrf_token(): string
{
    if (empty($_SESSION['imagehost_csrf'])) {
        $_SESSION['imagehost_csrf'] = bin2hex(random_bytes(24));
    }
    return $_SESSION['imagehost_csrf'];
}

function ih_check_csrf(): void
{
    $token = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if ($token === '' || !hash_equals(ih_csrf_token(), $token)) {
        ih_json(419, 1, '页面已过期，请刷新后重试');
    }
}

function ih_api_token(): string
{
    if (!empty($_SERVER['HTTP_X_TOKEN'])) {
        return trim((string)$_SERVER['HTTP_X_TOKEN']);
    }
    $authorization = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    if (preg_match('/^Bearer\s+(.+)$/i', $authorization, $matches)) {
        return trim($matches[1]);
    }
    return '';
}

function ih_require_auth(bool $write = false): void
{
    // 只有在浏览器带后台 Cookie 时才启动会话；Token 客户端无需创建 session 文件。
    if (isset($_COOKIE[ih_session_name()])) {
        ih_start_session();
    }
    if (ih_is_admin()) {
        if ($write) {
            ih_check_csrf();
        }
        return;
    }

    $configured = (string)ih_config('api_token');
    $provided = ih_api_token();
    if ($configured === '' || $provided === '' || !hash_equals($configured, $provided)) {
        ih_json(401, 1, '未登录或 API Token 无效');
    }
}

/**
 * 登录失败限流：按 REMOTE_ADDR（不采纳可伪造的代理头）记录失败次数。
 * 10 分钟内失败 5 次后返回剩余秒数；data 目录不可写时安全降级为不限流。
 */
function ih_login_throttle(string $mode): int
{
    $dataDir = rtrim(str_replace('\\', '/', (string)ih_config('data_dir')), '/');
    $file = $dataDir . '/login_attempts.json';
    if ($dataDir === '' || (!is_dir($dataDir) && !mkdir($dataDir, 0755, true) && !is_dir($dataDir))) {
        return 0;
    }
    if (!is_writable($dataDir) && !(is_file($file) && is_writable($file))) {
        return 0;
    }

    $key = hash('sha256', (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
    $now = time();
    $window = 600;
    $max = 5;
    try {
        return (int)ih_mutate_json_file($file, [], static function (&$data) use ($mode, $key, $now, $window, $max): int {
            foreach ($data as $storedKey => $entry) {
                if (!is_array($entry) || (int)($entry['last'] ?? 0) < $now - $window) {
                    unset($data[$storedKey]);
                }
            }
            if ($mode === 'reset') {
                unset($data[$key]);
                return 0;
            }
            $entry = $data[$key] ?? ['count' => 0, 'last' => $now];
            if ($mode === 'check') {
                if ((int)($entry['count'] ?? 0) >= $max) {
                    $data[$key] = $entry;
                    return max(1, (int)($entry['last'] + $window - $now));
                }
                return 0;
            }
            $entry['count'] = (int)($entry['count'] ?? 0) + 1;
            $entry['last'] = $now;
            $data[$key] = $entry;
            return 0;
        });
    } catch (Throwable $exception) {
        error_log('[ImageHost] 登录限流不可用：' . $exception->getMessage());
        return 0;
    }
}

function ih_require_method(string $method): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== $method) {
        ih_json(405, 1, '请求方法应为 ' . $method);
    }
}

function ih_check_post_limit(): void
{
    $length = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($length < 1 || !empty($_POST) || !empty($_FILES)) {
        return;
    }
    $units = ['k' => 1024, 'm' => 1048576, 'g' => 1073741824];
    foreach (['upload_max_filesize', 'post_max_size'] as $setting) {
        $value = trim((string)ini_get($setting));
        if ($value === '') {
            continue;
        }
        $unit = strtolower(substr($value, -1));
        $limit = (int)$value * ($units[$unit] ?? 1);
        if ($limit > 0 && $length > $limit) {
            ih_json(413, 1, '请求超过 PHP ' . $setting . '（' . $value . '），请调大 PHP 上传限制');
        }
    }
}

function ih_quote_candidates(): array
{
    $directory = __DIR__ . '/ShiJu';
    if (!is_dir($directory)) {
        return [];
    }
    $files = glob($directory . '/*.txt');
    if (!is_array($files) || !$files) {
        return [];
    }
    sort($files, SORT_STRING);

    // 以文件名、修改时间和体积作为签名：数据不变时直接复用解析结果。
    $signatureParts = [];
    foreach ($files as $file) {
        $signatureParts[] = basename($file) . ':' . (int)@filemtime($file) . ':' . (int)@filesize($file);
    }
    $signature = md5(implode('|', $signatureParts));
    $cacheDir = rtrim(str_replace('\\', '/', (string)ih_config('data_dir')), '/');
    $cacheFile = $cacheDir !== '' ? $cacheDir . '/quote_cache.json' : '';
    if ($cacheFile !== '' && is_file($cacheFile)) {
        $cached = json_decode((string)@file_get_contents($cacheFile), true);
        if (is_array($cached) && ($cached['signature'] ?? '') === $signature
            && is_array($cached['records'] ?? null)) {
            return $cached['records'];
        }
    }

    $records = [];
    foreach ($files as $file) {
        if (!is_file($file)) {
            continue;
        }
        $category = pathinfo($file, PATHINFO_FILENAME);
        if (strncmp($category, "\xEF\xBB\xBF", 3) === 0) {
            $category = substr($category, 3);
        }
        $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            continue;
        }
        foreach ($lines as $line) {
            $line = trim($line);
            if (strncmp($line, "\xEF\xBB\xBF", 3) === 0) {
                $line = substr($line, 3);
            }
            if ($line === '' || strpos($line, '#') === 0) {
                continue;
            }
            $parts = array_map('trim', explode('|', $line, 3));
            if (count($parts) !== 3) {
                continue;
            }
            [$origin, $author, $content] = $parts;
            if ($origin === '' || $author === '' || $content === '') {
                continue;
            }
            $records[] = [
                'content'  => $content,
                'origin'   => $origin,
                'author'   => $author,
                'category' => $category,
            ];
        }
    }
    if ($cacheFile !== '' && $records && is_dir($cacheDir)) {
        @file_put_contents($cacheFile, ih_json_encode(['signature' => $signature, 'records' => $records]), LOCK_EX);
    }
    return $records;
}

function ih_random_quote(): ?array
{
    $quotes = ih_quote_candidates();
    $count = count($quotes);
    if ($count === 0) {
        return null;
    }
    $index = random_int(0, $count - 1);

    if ($count > 1 && session_status() === PHP_SESSION_ACTIVE && isset($_SESSION['imagehost_quote_index'])) {
        if ((int)$_SESSION['imagehost_quote_index'] === $index) {
            $index = ($index + random_int(1, $count - 1)) % $count;
        }
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['imagehost_quote_index'] = $index;
    }

    return $quotes[$index];
}

/** 从根目录 yulu.txt 读取动漫语录，每行为「语录|出处」。 */
function ih_anime_quote_candidates(): array
{
    $file = __DIR__ . '/yulu.txt';
    if (!is_file($file)) {
        return [];
    }
    $signature = md5((string)@filemtime($file) . ':' . (int)@filesize($file));
    $cacheDir = rtrim(str_replace('\\', '/', (string)ih_config('data_dir')), '/');
    $cacheFile = $cacheDir !== '' ? $cacheDir . '/anime_quote_cache.json' : '';
    if ($cacheFile !== '' && is_file($cacheFile)) {
        $cached = json_decode((string)@file_get_contents($cacheFile), true);
        if (is_array($cached) && ($cached['signature'] ?? '') === $signature
            && is_array($cached['records'] ?? null)) {
            return $cached['records'];
        }
    }

    $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return [];
    }
    $records = [];
    foreach ($lines as $line) {
        $line = trim($line);
        if (strncmp($line, "\xEF\xBB\xBF", 3) === 0) {
            $line = substr($line, 3);
        }
        if ($line === '' || strpos($line, '#') === 0) {
            continue;
        }
        $parts = array_map('trim', explode('|', $line, 2));
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            continue;
        }
        [$content, $source] = $parts;
        $records[] = [
            'content'  => $content,
            'source'   => $source,
            'category' => '动漫语录',
        ];
    }
    if ($cacheFile !== '' && $records && is_dir($cacheDir)) {
        @file_put_contents($cacheFile, ih_json_encode(['signature' => $signature, 'records' => $records]), LOCK_EX);
    }
    return $records;
}

function ih_random_anime_quote(): ?array
{
    $quotes = ih_anime_quote_candidates();
    $count = count($quotes);
    if ($count === 0) {
        return null;
    }
    $index = random_int(0, $count - 1);
    if ($count > 1 && session_status() === PHP_SESSION_ACTIVE && isset($_SESSION['imagehost_anime_quote_index'])) {
        if ((int)$_SESSION['imagehost_anime_quote_index'] === $index) {
            $index = ($index + random_int(1, $count - 1)) % $count;
        }
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['imagehost_anime_quote_index'] = $index;
    }
    return $quotes[$index];
}

/**
 * 读取 JSON 索引文件，返回数组；文件不存在或内容损坏时返回默认值。
 */
function ih_read_json_file(string $file, array $default): array
{
    if (!is_file($file)) {
        return $default;
    }
    $handle = fopen($file, 'rb');
    if ($handle === false) {
        throw new RuntimeException('无法读取数据索引');
    }
    try {
        flock($handle, LOCK_SH);
        $raw = stream_get_contents($handle);
        flock($handle, LOCK_UN);
    } finally {
        fclose($handle);
    }
    $decoded = json_decode((string)$raw, true);
    return is_array($decoded) ? $decoded : $default;
}

/**
 * 同一个索引文件的读取、修改、写入处于同一把排他锁内。
 */
function ih_mutate_json_file(string $file, array $default, callable $callback)
{
    $handle = fopen($file, 'c+');
    if ($handle === false) {
        throw new RuntimeException('无法写入数据索引，请检查目录权限');
    }
    try {
        if (!flock($handle, LOCK_EX)) {
            throw new RuntimeException('无法锁定数据索引');
        }
        $raw = stream_get_contents($handle);
        $data = json_decode((string)$raw, true);
        if (!is_array($data)) {
            $data = $default;
        }
        $result = $callback($data);
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if ($json === false) {
            throw new RuntimeException('数据索引编码失败');
        }
        rewind($handle);
        if (!ftruncate($handle, 0) || fwrite($handle, $json) === false) {
            throw new RuntimeException('数据索引保存失败');
        }
        fflush($handle);
        flock($handle, LOCK_UN);
        return $result;
    } finally {
        fclose($handle);
    }
}

/**
 * 通过 fileinfo 探测文件真实 MIME；探测失败时回退到扩展名映射。
 */
function ih_detect_mime(string $path, string $fallback = ''): string
{
    if (function_exists('finfo_open')) {
        $finfo = @finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo !== false) {
            $mime = @finfo_file($finfo, $path);
            finfo_close($finfo);
            if (is_string($mime) && $mime !== '' && $mime !== 'application/octet-stream') {
                return strtolower($mime);
            }
        }
    }
    return $fallback !== '' ? strtolower($fallback) : '';
}

/**
 * 将组内相对路径解析为存储目录下的真实文件，拒绝越界与非法路径。
 * $extensions 为空时不校验扩展名。
 */
function ih_safe_media_path(string $directory, string $relative, array $extensions = []): ?string
{
    $relative = str_replace('\\', '/', trim($relative));
    if ($relative === '' || strpos($relative, "\0") !== false || strpos($relative, '/') === 0
        || preg_match('#(^|/)\.\.(/|$)#', $relative)) {
        return null;
    }
    if ($extensions && !in_array(strtolower(pathinfo($relative, PATHINFO_EXTENSION)), $extensions, true)) {
        return null;
    }
    $root = realpath($directory);
    if ($root === false) {
        return null;
    }
    $path = realpath($directory . '/' . $relative);
    if ($path === false || ($path !== $root && strpos($path, $root . DIRECTORY_SEPARATOR) !== 0)) {
        return null;
    }
    return is_file($path) ? $path : null;
}

/** 由绝对路径计算组内相对路径（统一使用 /）。 */
function ih_relative_media_path(string $directory, string $path): string
{
    return str_replace('\\', '/', substr($path, strlen($directory) + 1));
}

/**
 * 按宽高判定图片适用设备：横图归 PC，竖图归手机，正方形两边都能用。
 * 宽高未知（如索引缺失）时返回 square，调用方按“不限设备”处理。
 */
function ih_media_device($width, $height): string
{
    $width = (int)$width;
    $height = (int)$height;
    if ($width > 0 && $height > 0) {
        if ($width > $height) {
            return 'pc';
        }
        if ($height > $width) {
            return 'mobile';
        }
    }
    return 'square';
}

/** 清理用户输入的文件名（不含路径），移除分隔符、控制字符与 Windows 非法字符。 */
function ih_clean_media_basename(string $name): string
{
    $name = str_replace(["\r", "\n", "\0", '\\', '/'], '', $name);
    $name = preg_replace('/[<>:"|?*\x00-\x1f]/', '', $name) ?? '';
    return trim($name, ". \t");
}

/**
 * 索引元数据只有在文件大小与修改时间仍匹配时才可复用。
 */
function ih_cached_media_matches(array $cached, SplFileInfo $item): bool
{
    $mtime = $item->getMTime();
    $indexedTime = (int)($cached['created'] ?? 0);
    // 索引记录的 created 在文件落盘后写入；上传处理（如 ffprobe）可能耗时数秒。
    return (int)($cached['size'] ?? -1) === $item->getSize()
        && $indexedTime >= $mtime - 2 && $indexedTime <= $mtime + 3600;
}

final class ImageHost
{
    private string $uploadDir;
    private string $dataDir;
    private string $registryFile;

    public function __construct()
    {
        $this->uploadDir = rtrim(str_replace('\\', '/', (string)ih_config('upload_dir')), '/');
        $this->dataDir = rtrim(str_replace('\\', '/', (string)ih_config('data_dir')), '/');
        $this->registryFile = $this->dataDir . '/groups.json';

        foreach ([$this->uploadDir, $this->dataDir, $this->dataDir . '/indexes'] as $directory) {
            if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
                throw new RuntimeException('无法创建目录：' . $directory);
            }
        }

        if (!is_file($this->registryFile)) {
            $this->mutateJson($this->registryFile, ['groups' => []], static function (&$data): void {
                $data['groups'][] = [
                    'id' => 'default',
                    'name' => '默认分组',
                    'created' => time(),
                ];
            });
        }
    }

    public static function validGroupId(string $id): bool
    {
        return (bool)preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_-]{0,31}$/', $id);
    }

    private function readJson(string $file, array $default): array
    {
        return ih_read_json_file($file, $default);
    }

    /**
     * 同一个索引文件的读取、修改、写入处于同一把排他锁内。
     */
    private function mutateJson(string $file, array $default, callable $callback)
    {
        return ih_mutate_json_file($file, $default, $callback);
    }

    private function indexFile(string $groupId): string
    {
        return $this->dataDir . '/indexes/' . $groupId . '.json';
    }

    private function groupDirectory(string $groupId): string
    {
        return $this->uploadDir . '/' . $groupId;
    }

    /** 索引按组内相对路径建映射，供列表/随机/删除复用已探测的元数据。 */
    private function indexedImages(string $groupId): array
    {
        $index = $this->readJson($this->indexFile($groupId), ['images' => []]);
        $map = [];
        foreach ($index['images'] ?? [] as $record) {
            if (is_array($record) && isset($record['file'])) {
                $map[(string)$record['file']] = $record;
            }
        }
        return $map;
    }

    /**
     * 生成公开记录。索引中大小与修改时间一致的条目直接复用宽高和 MIME，
     * 其余文件（如 FTP 手动放入）才调用 getimagesize 验证。
     */
    private function describeImage(string $groupId, SplFileInfo $item, array $indexed): ?array
    {
        $path = $item->getPathname();
        $relative = ih_relative_media_path($this->groupDirectory($groupId), $path);
        $size = $item->getSize();
        $created = $item->getMTime();
        $allowed = (array)ih_config('allowed_mime');
        $cached = $indexed[$relative] ?? null;
        if (is_array($cached) && ih_cached_media_matches($cached, $item)) {
            $mime = (string)($cached['mime'] ?? '');
            if (isset($allowed[$mime])) {
                return [
                    'id' => $relative,
                    'group' => $groupId,
                    'file' => $relative,
                    'original' => (string)($cached['original'] ?? $item->getBasename()),
                    'name' => (string)($cached['name'] ?? ''),
                    'size' => $size,
                    'width' => (int)($cached['width'] ?? 0),
                    'height' => (int)($cached['height'] ?? 0),
                    'mime' => $mime,
                    'created' => $created,
                ];
            }
        }

        $info = @getimagesize($path);
        if ($info === false || !isset($allowed[$info['mime'] ?? ''])) {
            return null;
        }
        return [
            'id' => $relative,
            'group' => $groupId,
            'file' => $relative,
            'original' => $item->getBasename(),
            'size' => $size,
            'width' => (int)$info[0],
            'height' => (int)$info[1],
            'mime' => (string)$info['mime'],
            'created' => $created,
        ];
    }

    public function groups(): array
    {
        // 分组以 imgs 下的实际目录为准，配置文件仅用于保留自定义显示名称。
        $registry = $this->readJson($this->registryFile, ['groups' => []]);
        $displayNames = [];
        foreach ($registry['groups'] ?? [] as $group) {
            $displayNames[(string)$group['id']] = (string)$group['name'];
        }

        $groups = [];
        foreach (glob($this->uploadDir . '/*', GLOB_ONLYDIR) ?: [] as $directory) {
            $id = basename($directory);
            if (!self::validGroupId($id)) {
                continue;
            }
            $groups[] = [
                'id' => $id,
                'name' => $displayNames[$id] ?? $id,
                'created' => filemtime($directory) ?: time(),
            ];
        }
        usort($groups, static function (array $a, array $b): int {
            return strcasecmp((string)$a['name'], (string)$b['name']);
        });
        return $groups;
    }

    public function group(string $id): ?array
    {
        foreach ($this->groups() as $group) {
            if ((string)$group['id'] === $id) {
                return $group;
            }
        }
        return null;
    }

    public function requireGroup(string $id): array
    {
        $group = $this->group($id);
        if ($group === null) {
            throw new InvalidArgumentException('分组不存在');
        }
        return $group;
    }

    public function createGroup(string $id, string $name): array
    {
        $id = trim($id);
        $name = trim($name);
        if (!self::validGroupId($id)) {
            throw new InvalidArgumentException('分组标识需为 1~32 位字母、数字、下划线或短横线，且以字母或数字开头');
        }
        if ($name === '') {
            $name = $id;
        }
        if (strlen($name) > 120) {
            throw new InvalidArgumentException('分组名称过长');
        }
        if ($this->group($id) !== null) {
            throw new InvalidArgumentException('分组标识已存在');
        }

        $group = ['id' => $id, 'name' => $name, 'created' => time()];
        $this->mutateJson($this->registryFile, ['groups' => []], static function (&$data) use ($group): void {
            $data['groups'][] = $group;
        });
        $directory = $this->groupDirectory($id);
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new RuntimeException('无法创建分组目录');
        }
        return $group;
    }

    /**
     * 重命名分组。
     * 当 $newId 非空且不同于旧标识时，会同步重命名存储目录 imgs/{id} 与索引文件
     * data/indexes/{id}.json，并刷新索引内每条记录的 group 字段，使图片链接自动切换。
     */
    public function renameGroup(string $id, string $newId, string $name): array
    {
        $this->requireGroup($id);
        $newId = trim($newId);
        $name = trim($name);
        $changingId = $newId !== '' && $newId !== $id;

        if ($changingId && !self::validGroupId($newId)) {
            throw new InvalidArgumentException('分组标识需为 1~32 位字母、数字、下划线或短横线，且以字母或数字开头');
        }
        if ($changingId && $this->group($newId) !== null) {
            throw new InvalidArgumentException('分组标识已存在');
        }
        if ($name === '') {
            if ($changingId) {
                $name = $newId;
            } else {
                throw new InvalidArgumentException('请输入有效的分组名称');
            }
        }
        if (strlen($name) > 120) {
            throw new InvalidArgumentException('分组名称过长');
        }

        $targetId = $changingId ? $newId : $id;

        if ($changingId) {
            $root = realpath($this->uploadDir);
            $oldDir = $this->groupDirectory($id);
            $newDir = $this->groupDirectory($newId);
            $oldReal = realpath($oldDir);
            if ($root === false || $oldReal === false || strpos($oldReal, $root . DIRECTORY_SEPARATOR) !== 0) {
                throw new RuntimeException('分组目录越界，已停止重命名');
            }
            if (is_dir($newDir)) {
                throw new RuntimeException('目标目录已存在');
            }
            if (!rename($oldDir, $newDir)) {
                throw new RuntimeException('分组目录重命名失败，请检查目录权限');
            }

            // 索引文件跟随分组标识重命名。
            $oldIndex = $this->indexFile($id);
            if (is_file($oldIndex)) {
                $newIndex = $this->indexFile($newId);
                if (is_file($newIndex) || !rename($oldIndex, $newIndex)) {
                    @rename($newDir, $oldDir);
                    throw new RuntimeException('索引文件重命名失败');
                }
            }
        }

        // 刷新索引内每条记录的 group 字段，确保基于索引生成的链接使用新标识。
        $indexFile = $this->indexFile($targetId);
        if (is_file($indexFile)) {
            $this->mutateJson($indexFile, ['images' => []], static function (&$data) use ($targetId): void {
                if (!empty($data['images']) && is_array($data['images'])) {
                    foreach ($data['images'] as &$record) {
                        $record['group'] = $targetId;
                    }
                    unset($record);
                }
            });
        }

        $this->mutateJson($this->registryFile, ['groups' => []], static function (&$data) use ($id, $changingId, $newId, $name, $targetId): void {
            $found = false;
            foreach ($data['groups'] as &$group) {
                if ((string)$group['id'] === $id) {
                    if ($changingId) {
                        $group['id'] = $newId;
                    }
                    $group['name'] = $name;
                    $found = true;
                    break;
                }
            }
            unset($group);
            if (!$found) {
                // 目录存在但 registry 无记录（如 FTP 手动建目录），补一条，避免改名静默无效。
                $data['groups'][] = ['id' => $targetId, 'name' => $name, 'created' => time()];
            }
        });

        return $this->requireGroup($targetId);
    }

    public function deleteGroup(string $id): void
    {
        $this->requireGroup($id);
        $this->removeGroupDirectory($id);
        $index = $this->indexFile($id);
        if (is_file($index)) {
            unlink($index);
        }
        $this->mutateJson($this->registryFile, ['groups' => []], static function (&$data) use ($id): void {
            $data['groups'] = array_values(array_filter(
                $data['groups'],
                static function (array $group) use ($id): bool {
                    return (string)$group['id'] !== $id;
                }
            ));
        });
    }

    private function removeGroupDirectory(string $id): void
    {
        $root = realpath($this->uploadDir);
        $directory = realpath($this->groupDirectory($id));
        if ($directory === false) {
            return;
        }
        if ($root === false || strpos($directory, $root . DIRECTORY_SEPARATOR) !== 0) {
            throw new RuntimeException('分组目录越界，已停止删除');
        }
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($directory);
    }

    private function publicRecord(array $record): array
    {
        $segments = explode('/', (string)$record['file']);
        $encoded = implode('/', array_map('rawurlencode', $segments));
        $record['url'] = ih_base_url() . '/imgs/' . rawurlencode((string)$record['group']) . '/' . $encoded;
        $record['device'] = ih_media_device($record['width'] ?? 0, $record['height'] ?? 0);
        return $record;
    }

    private function scanGroupImages(string $groupId): array
    {
        $directory = $this->groupDirectory($groupId);
        if (!is_dir($directory)) {
            return [];
        }
        $extensions = array_values((array)ih_config('allowed_mime'));
        $extensions[] = 'jpeg';
        $indexed = $this->indexedImages($groupId);
        $images = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $item) {
            if (!$item->isFile() || !in_array(strtolower($item->getExtension()), $extensions, true)) {
                continue;
            }
            // 使用相对路径作为 ID，避免不同子目录中的同名文件互相影响。
            $record = $this->describeImage($groupId, $item, $indexed);
            if ($record !== null) {
                $images[] = $record;
            }
        }
        usort($images, static function (array $a, array $b): int {
            return $b['created'] <=> $a['created'];
        });
        return $images;
    }

    /** $device 为 pc/mobile 时，首页预览优先挑选对应方向的图片，与随机接口保持一致。 */
    public function summaries(string $device = ''): array
    {
        $result = [];
        foreach ($this->groups() as $group) {
            $id = (string)$group['id'];
            $images = $this->scanGroupImages($id);
            $previews = [];
            if ($images) {
                $candidates = [];
                if ($device === 'pc' || $device === 'mobile') {
                    $candidates = array_values(array_filter($images, static function (array $record) use ($device): bool {
                        return ih_media_device($record['width'] ?? 0, $record['height'] ?? 0) === $device;
                    }));
                }
                if (!$candidates) {
                    $candidates = $images;
                }
                $record = $candidates[random_int(0, count($candidates) - 1)];
                $previews[] = $this->publicRecord($record);
            }
            $group['count'] = count($images);
            $group['previews'] = $previews;
            $group['random_url'] = ih_base_url() . '/api.php?img=' . rawurlencode($id);
            $result[] = $group;
        }
        return $result;
    }

    public function listImages(string $groupId, int $page, int $perPage, string $query = '', string $device = ''): array
    {
        $this->requireGroup($groupId);
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $query = trim($query);
        $images = $this->scanGroupImages($groupId);
        if ($query !== '') {
            $images = array_values(array_filter($images, static function (array $record) use ($query): bool {
                return stripos((string)$record['original'], $query) !== false
                    || stripos((string)($record['name'] ?? ''), $query) !== false
                    || stripos((string)$record['file'], $query) !== false;
            }));
        }
        if ($device === 'pc' || $device === 'mobile') {
            $images = array_values(array_filter($images, static function (array $record) use ($device): bool {
                return ih_media_device($record['width'] ?? 0, $record['height'] ?? 0) === $device;
            }));
        }
        $total = count($images);
        $records = array_slice($images, ($page - 1) * $perPage, $perPage);
        return [
            'items' => array_map(function (array $record): array {
                return $this->publicRecord($record);
            }, $records),
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'pages' => max(1, (int)ceil($total / $perPage)),
        ];
    }

    /**
     * 随机取一张图。$device 为 pc 时优先返回横图，mobile 时优先返回竖图；
     * 分组内没有匹配方向的图片时回退为任意一张，保证接口始终有结果。
     */
    public function randomImage(string $groupId, string $exclude = '', string $device = ''): array
    {
        $this->requireGroup($groupId);
        $directory = $this->groupDirectory($groupId);
        if (!is_dir($directory)) {
            throw new InvalidArgumentException('该分组暂无图片');
        }

        // 随机图片以实际文件夹为准，FTP 或手动放入的图片无需上传、无需重建索引。
        $exclude = str_replace('\\', '/', trim($exclude));
        $wanted = ($device === 'pc' || $device === 'mobile') ? $device : '';
        $extensions = array_values((array)ih_config('allowed_mime'));
        $extensions[] = 'jpeg';
        $indexed = $this->indexedImages($groupId);
        $files = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $item) {
            if (!$item->isFile() || !in_array(strtolower($item->getExtension()), $extensions, true)) {
                continue;
            }
            if ($exclude !== ''
                && ih_relative_media_path($directory, $item->getPathname()) === $exclude) {
                continue;
            }
            $files[] = $item;
        }

        $fallback = null;
        while ($files) {
            $key = random_int(0, count($files) - 1);
            $item = $files[$key];
            array_splice($files, $key, 1);
            $record = $this->describeImage($groupId, $item, $indexed);
            if ($record === null) {
                continue;
            }
            $filename = $item->getBasename();
            $record['id'] = pathinfo($filename, PATHINFO_FILENAME);
            $record['original'] = $filename;
            if ($wanted !== '' && ih_media_device($record['width'] ?? 0, $record['height'] ?? 0) !== $wanted) {
                if ($fallback === null) {
                    $fallback = $record;
                }
                continue;
            }
            return $this->publicRecord($record);
        }
        if ($fallback !== null) {
            return $this->publicRecord($fallback);
        }
        throw new InvalidArgumentException('该分组暂无图片');
    }

    public function deleteImages(string $groupId, array $ids): array
    {
        $this->requireGroup($groupId);
        $directory = $this->groupDirectory($groupId);
        $extensions = array_values((array)ih_config('allowed_mime'));
        $extensions[] = 'jpeg';
        $indexed = $this->indexedImages($groupId);
        $removed = [];
        foreach ($ids as $id) {
            if (!is_scalar($id) || (string)$id === '') {
                continue;
            }
            $id = (string)$id;
            $path = ih_safe_media_path($directory, $id, $extensions);
            if ($path === null) {
                continue;
            }
            $record = $this->describeImage($groupId, new SplFileInfo($path), $indexed);
            if ($record === null || !unlink($path)) {
                continue;
            }
            $record['id'] = $id;
            $removed[] = $this->publicRecord($record);
        }
        usort($removed, static function (array $a, array $b): int {
            return ($b['created'] ?? 0) <=> ($a['created'] ?? 0);
        });
        return $removed;
    }

    /** 重命名存储文件本身，并同步更新索引；文件名变化后原链接随之改变。 */
    public function renameMedia(string $groupId, string $id, string $name): array
    {
        $this->requireGroup($groupId);
        $directory = $this->groupDirectory($groupId);
        $extensions = array_values((array)ih_config('allowed_mime'));
        $extensions[] = 'jpeg';
        $path = ih_safe_media_path($directory, $id, $extensions);
        if ($path === null) {
            throw new InvalidArgumentException('图片不存在');
        }
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $base = ih_clean_media_basename($name);
        // 名称里携带的扩展名一律剥离，文件类型始终沿用原文件，不允许在重命名时修改。
        $base = ih_clean_media_basename((string)preg_replace('/\.[a-z0-9]{1,10}$/i', '', $base));
        if ($base === '') {
            throw new InvalidArgumentException('请输入有效的文件名');
        }
        if (strlen($base) > 200) {
            throw new InvalidArgumentException('文件名过长');
        }
        $filename = $extension !== '' ? $base . '.' . $extension : $base;
        if (!in_array(strtolower(pathinfo($filename, PATHINFO_EXTENSION)), $extensions, true)) {
            throw new InvalidArgumentException('不支持的文件类型');
        }
        $target = dirname($path) . '/' . $filename;
        $changed = str_replace('\\', '/', $target) !== str_replace('\\', '/', $path);
        if ($changed && file_exists($target)) {
            throw new InvalidArgumentException('同名文件已存在');
        }
        $oldRelative = ih_relative_media_path($directory, $path);
        $newRelative = ih_relative_media_path($directory, $target);
        $record = $this->describeImage($groupId, new SplFileInfo($path), $this->indexedImages($groupId));
        if ($record === null) {
            throw new RuntimeException('无法读取图片信息');
        }
        if ($changed && !@rename($path, $target)) {
            throw new RuntimeException('重命名失败，请检查目录权限');
        }
        $record['id'] = $newRelative;
        $record['file'] = $newRelative;
        $record['original'] = $filename;
        $record['name'] = $filename;
        unset($record['url']);
        $this->mutateJson($this->indexFile($groupId), ['images' => []], static function (&$data) use ($oldRelative, $record): void {
            $images = is_array($data['images'] ?? null) ? $data['images'] : [];
            foreach ($images as $index => $item) {
                if (is_array($item) && (string)($item['file'] ?? '') === $oldRelative) {
                    $data['images'][$index] = $record;
                    return;
                }
            }
            array_unshift($images, $record);
            $data['images'] = $images;
        });
        return $this->publicRecord($record);
    }

    public function rebuildIndex(string $groupId): array
    {
        $this->requireGroup($groupId);
        $directory = $this->groupDirectory($groupId);
        if (!is_dir($directory)) {
            mkdir($directory, 0755, true);
        }
        $images = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)
        );
        $extensions = array_values(ih_config('allowed_mime'));
        foreach ($iterator as $item) {
            if (!$item->isFile()) {
                continue;
            }
            $extension = strtolower($item->getExtension());
            if (!in_array($extension, $extensions, true)) {
                continue;
            }
            $path = $item->getPathname();
            $relative = str_replace('\\', '/', substr($path, strlen($directory) + 1));
            $info = @getimagesize($path);
            $images[] = [
                'id' => $item->getBasename('.' . $item->getExtension()),
                'group' => $groupId,
                'file' => $relative,
                'original' => $item->getBasename(),
                'size' => $item->getSize(),
                'width' => $info[0] ?? 0,
                'height' => $info[1] ?? 0,
                'mime' => $info['mime'] ?? '',
                'created' => $item->getMTime(),
            ];
        }
        usort($images, static function (array $a, array $b): int {
            return $b['created'] <=> $a['created'];
        });
        $this->mutateJson($this->indexFile($groupId), ['images' => []], static function (&$data) use ($images): void {
            $data['images'] = $images;
        });
        return ['count' => count($images)];
    }

    public function upload(string $groupId, array $file): array
    {
        $this->requireGroup($groupId);
        $error = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error !== UPLOAD_ERR_OK) {
            $messages = [
                UPLOAD_ERR_INI_SIZE => '图片超过 upload_max_filesize 限制',
                UPLOAD_ERR_FORM_SIZE => '图片超过表单大小限制',
                UPLOAD_ERR_PARTIAL => '图片仅上传了一部分',
                UPLOAD_ERR_NO_FILE => '请选择图片',
                UPLOAD_ERR_NO_TMP_DIR => '服务器缺少临时目录',
                UPLOAD_ERR_CANT_WRITE => '服务器无法写入图片',
                UPLOAD_ERR_EXTENSION => '上传被 PHP 扩展中止',
            ];
            throw new InvalidArgumentException($messages[$error] ?? '上传失败，错误码：' . $error);
        }

        $tmp = (string)($file['tmp_name'] ?? '');
        $size = (int)($file['size'] ?? 0);
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            throw new InvalidArgumentException('无效的上传文件');
        }
        if ($size < 1 || $size > (int)ih_config('max_upload_size')) {
            throw new InvalidArgumentException('单张图片不能超过 ' . round((int)ih_config('max_upload_size') / 1048576) . 'MB');
        }

        $info = @getimagesize($tmp);
        if ($info === false || empty($info['mime'])) {
            throw new InvalidArgumentException('文件不是有效图片');
        }
        $mime = strtolower((string)$info['mime']);
        $allowed = ih_config('allowed_mime');
        if (!isset($allowed[$mime])) {
            throw new InvalidArgumentException('仅支持 JPG、PNG、GIF、WebP、BMP 图片');
        }
        if ((int)$info[0] < 1 || (int)$info[1] < 1 || (int)$info[0] * (int)$info[1] > (int)ih_config('max_pixels')) {
            throw new InvalidArgumentException('图片尺寸无效或像素总量过大');
        }

        // 浏览器声明的 MIME 仅作辅助检查，真实类型以 getimagesize 为准。
        $declared = strtolower(trim((string)($file['type'] ?? '')));
        if ($declared !== '' && $declared !== 'application/octet-stream' && strpos($declared, 'image/') !== 0) {
            throw new InvalidArgumentException('上传类型与图片内容不符');
        }

        $optimized = $this->optimizeImage($tmp, $mime, $info, $size);
        $extension = $allowed[$optimized['mime']] ?? $allowed[$mime];
        $subDirectory = date('Ym');
        $directory = $this->groupDirectory($groupId) . '/' . $subDirectory;
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new RuntimeException('无法创建图片存储目录');
        }

        $id = date('YmdHis') . substr((string)microtime(), 2, 3) . bin2hex(random_bytes(3));
        $filename = $id . '.' . $extension;
        $destination = $directory . '/' . $filename;

        if ($optimized['temporary']) {
            if (!rename($optimized['path'], $destination)) {
                if (!copy($optimized['path'], $destination)) {
                    @unlink($optimized['path']);
                    throw new RuntimeException('图片保存失败');
                }
                @unlink($optimized['path']);
            }
        } elseif (!move_uploaded_file($tmp, $destination)) {
            throw new RuntimeException('图片保存失败，请检查 imgs 目录权限');
        }
        @chmod($destination, 0644);

        $original = trim((string)($file['name'] ?? $filename));
        $original = str_replace(["\r", "\n", "\0"], '', $original);
        if (strlen($original) > 240) {
            $original = substr($original, -240);
        }
        $record = [
            'id' => $id,
            'group' => $groupId,
            'file' => $subDirectory . '/' . $filename,
            'original' => $original !== '' ? $original : $filename,
            'size' => filesize($destination),
            'width' => $optimized['width'],
            'height' => $optimized['height'],
            'mime' => $optimized['mime'],
            'created' => time(),
            'optimized' => $optimized['optimized'],
        ];

        try {
            $this->mutateJson($this->indexFile($groupId), ['images' => []], static function (&$data) use ($record): void {
                array_unshift($data['images'], $record);
            });
        } catch (Throwable $exception) {
            @unlink($destination);
            throw $exception;
        }
        return $this->publicRecord($record);
    }

    /**
     * 扫描库中所有图片，压缩超出阈值的历史图片（如手动上传未压缩的图）。
     * $dryRun=true 仅统计不修改文件。仅在确实能减小体积时替换原图，GIF 跳过以保留动画。
     * 返回 ['items'=>超限图片明细, 'totals'=>汇总统计]。
     */
    public function compressLibrary(bool $dryRun = true): array
    {
        $threshold = (int)ih_config('compress_threshold');
        $maxSide = (int)ih_config('max_side');
        $allowed = ih_config('allowed_mime');
        $items = [];
        $totals = ['scanned' => 0, 'oversized' => 0, 'compressed' => 0, 'failed' => 0, 'saved' => 0];
        $touched = [];

        foreach ($this->groups() as $group) {
            $groupId = (string)$group['id'];
            $directory = $this->groupDirectory($groupId);
            if (!is_dir($directory)) {
                continue;
            }
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)
            );
            foreach ($iterator as $item) {
                if (!$item->isFile()) {
                    continue;
                }
                $path = $item->getPathname();
                $info = @getimagesize($path);
                if ($info === false || empty($info['mime'])) {
                    continue;
                }
                $mime = strtolower((string)$info['mime']);
                if (!isset($allowed[$mime])) {
                    continue;
                }
                $totals['scanned']++;

                $size = (int)$item->getSize();
                $width = (int)$info[0];
                $height = (int)$info[1];
                // GIF 跳过保留动画；WebP 跳过重编码——GD 重编码生成的 WebP 常带 VP8X/alpha，
                // 宝塔等旧图像库无法生成缩略图，故仅压缩 JPG/PNG/BMP，WebP 保持原标准格式。
                if ($mime === 'image/gif' || $mime === 'image/webp' || ($size <= $threshold && max($width, $height) <= $maxSide)) {
                    continue;
                }
                $totals['oversized']++;

                $record = [
                    'group' => $groupId,
                    'file' => str_replace('\\', '/', substr($path, strlen($directory) + 1)),
                    'size' => $size,
                    'width' => $width,
                    'height' => $height,
                    'new_size' => 0,
                    'status' => 'pending',
                ];
                if ($dryRun) {
                    $items[] = $record;
                    continue;
                }

                $result = $this->optimizeImage($path, $mime, $info, $size);
                if (empty($result['optimized']) || empty($result['temporary'])) {
                    $record['status'] = 'skip'; // 重编码后无体积优势，保持原图
                    $items[] = $record;
                    continue;
                }

                // 输出扩展名可能变化（如 BMP 转 PNG）。
                $newExt = $allowed[$result['mime']] ?? $allowed[$mime];
                $targetPath = $path;
                if (strtolower($item->getExtension()) !== $newExt) {
                    $targetPath = $item->getPath() . DIRECTORY_SEPARATOR . $item->getBasename('.' . $item->getExtension()) . '.' . $newExt;
                }
                $newSize = (int)@filesize($result['path']);
                if ($newSize > 0 && @rename($result['path'], $targetPath)) {
                    if ($targetPath !== $path && is_file($path)) {
                        @unlink($path);
                    }
                    @chmod($targetPath, 0644);
                    $record['status'] = 'done';
                    $record['new_size'] = $newSize;
                    $record['file'] = str_replace('\\', '/', substr($targetPath, strlen($directory) + 1));
                    $totals['compressed']++;
                    $totals['saved'] += max(0, $size - $newSize);
                    $touched[$groupId] = true;
                } else {
                    @unlink($result['path']);
                    $record['status'] = 'failed';
                    $totals['failed']++;
                }
                $items[] = $record;
            }
        }

        // 重建受影响分组的索引，保持索引与磁盘一致（前台列表本就实时扫描目录，失败不影响展示）。
        if (!$dryRun) {
            foreach (array_keys($touched) as $groupId) {
                try {
                    $this->rebuildIndex($groupId);
                } catch (Throwable $exception) {
                    // 索引重建异常不阻断压缩流程
                }
            }
        }

        return ['items' => $items, 'totals' => $totals];
    }

    /**
     * 按前端下发的清单分批压缩指定图片（每批少量，避免长请求卡死）。
     * $files 元素为 ['group'=>分组, 'rel'=>组内相对路径]。返回每张处理结果与统计。
     */
    public function compressFiles(array $files): array
    {
        $allowed = ih_config('allowed_mime');
        $results = [];
        $stats = ['compressed' => 0, 'failed' => 0, 'skipped' => 0, 'saved' => 0];
        $touched = [];

        foreach ($files as $f) {
            $groupId = (string)($f['group'] ?? '');
            $rel = (string)($f['rel'] ?? '');
            $row = ['group' => $groupId, 'file' => $rel, 'size' => 0, 'new_size' => 0, 'status' => 'failed'];

            if (!self::validGroupId($groupId) || $rel === '' || strpos($rel, '..') !== false) {
                $results[] = $row;
                $stats['failed']++;
                continue;
            }
            $base = $this->groupDirectory($groupId);
            $real = realpath($base . '/' . $rel);
            $root = realpath($base);
            if ($real === false || $root === false || strpos($real, $root . DIRECTORY_SEPARATOR) !== 0 || !is_file($real)) {
                $row['status'] = 'skip';
                $results[] = $row;
                $stats['skipped']++;
                continue;
            }

            $size = (int)@filesize($real);
            $row['size'] = $size;
            $info = @getimagesize($real);
            if ($info === false || empty($info['mime'])) {
                $row['status'] = 'skip';
                $results[] = $row;
                $stats['skipped']++;
                continue;
            }
            $mime = strtolower((string)$info['mime']);
            if (!isset($allowed[$mime]) || $mime === 'image/gif' || $mime === 'image/webp') {
                $row['status'] = 'skip';
                $results[] = $row;
                $stats['skipped']++;
                continue;
            }

            // 像素过大直接跳过，避免 GD 解码超大图内存溢出导致整批中断。
            if ((int)$info[0] * (int)$info[1] > (int)ih_config('max_pixels')) {
                $row['status'] = 'skip';
                $results[] = $row;
                $stats['skipped']++;
                continue;
            }

            $opt = $this->optimizeImage($real, $mime, $info, $size);
            if (empty($opt['optimized']) || empty($opt['temporary'])) {
                $row['status'] = 'skip';
                $results[] = $row;
                $stats['skipped']++;
                continue;
            }

            $newExt = $allowed[$opt['mime']] ?? $allowed[$mime];
            $target = $real;
            if (strtolower(pathinfo($real, PATHINFO_EXTENSION)) !== $newExt) {
                $target = dirname($real) . DIRECTORY_SEPARATOR . pathinfo($real, PATHINFO_FILENAME) . '.' . $newExt;
            }
            $newSize = (int)@filesize($opt['path']);
            if ($newSize > 0 && @rename($opt['path'], $target)) {
                if ($target !== $real && is_file($real)) {
                    @unlink($real);
                }
                @chmod($target, 0644);
                $row['status'] = 'done';
                $row['new_size'] = $newSize;
                $stats['compressed']++;
                $stats['saved'] += max(0, $size - $newSize);
                $touched[$groupId] = true;
            } else {
                @unlink($opt['path']);
                $stats['failed']++;
            }
            $results[] = $row;
        }

        // 重建本批受影响分组的索引（幂等，跨批重复重建无害）。
        foreach (array_keys($touched) as $groupId) {
            try {
                $this->rebuildIndex($groupId);
            } catch (Throwable $exception) {
                // 索引重建异常不阻断
            }
        }

        return ['results' => $results, 'stats' => $stats];
    }

    private function optimizeImage(string $sourcePath, string $mime, array $info, int $size): array
    {
        $width = (int)$info[0];
        $height = (int)$info[1];
        $result = [
            'path' => $sourcePath,
            'temporary' => false,
            'mime' => $mime,
            'width' => $width,
            'height' => $height,
            'optimized' => false,
        ];

        // GIF 保留动画；小图不重复编码，上传时直接落盘。
        $mustConvert = $mime === 'image/bmp';
        $needsResize = max($width, $height) > (int)ih_config('max_side');
        $needsCompression = $size > (int)ih_config('compress_threshold');
        if ($mime === 'image/gif' || (!extension_loaded('gd') && !$mustConvert) || (!$mustConvert && !$needsResize && !$needsCompression)) {
            return $result;
        }
        if (!extension_loaded('gd')) {
            return $result;
        }

        $loaders = [
            'image/jpeg' => 'imagecreatefromjpeg',
            'image/png' => 'imagecreatefrompng',
            'image/webp' => 'imagecreatefromwebp',
            'image/bmp' => 'imagecreatefrombmp',
        ];
        $loader = $loaders[$mime] ?? '';
        if ($loader === '' || !function_exists($loader)) {
            return $result;
        }
        $image = @$loader($sourcePath);
        if (!$image) {
            return $result;
        }

        $newWidth = $width;
        $newHeight = $height;
        if ($needsResize) {
            $ratio = (int)ih_config('max_side') / max($width, $height);
            $newWidth = max(1, (int)round($width * $ratio));
            $newHeight = max(1, (int)round($height * $ratio));
            $scaled = imagescale($image, $newWidth, $newHeight, IMG_BILINEAR_FIXED);
            if ($scaled !== false) {
                imagedestroy($image);
                $image = $scaled;
            } else {
                $newWidth = $width;
                $newHeight = $height;
            }
        }

        $outputMime = $mustConvert ? 'image/png' : $mime;
        if ($outputMime === 'image/png' && function_exists('imageistruecolor') && !imageistruecolor($image)) {
            $trueColor = imagecreatetruecolor($newWidth, $newHeight);
            imagealphablending($trueColor, false);
            imagesavealpha($trueColor, true);
            $transparent = imagecolorallocatealpha($trueColor, 0, 0, 0, 127);
            imagefill($trueColor, 0, 0, $transparent);
            imagecopy($trueColor, $image, 0, 0, 0, 0, $newWidth, $newHeight);
            imagedestroy($image);
            $image = $trueColor;
        }
        // WebP 统一铺白底、去除透明通道：带 alpha 的 WebP 为 VP8X 扩展格式，
        // 宝塔等 GD 环境常无法生成缩略图；转为标准 VP8 后即可正常显示缩略图。
        if ($outputMime === 'image/webp') {
            $flat = imagecreatetruecolor($newWidth, $newHeight);
            if ($flat !== false) {
                imagealphablending($flat, true);
                imagesavealpha($flat, false);
                $white = imagecolorallocate($flat, 255, 255, 255);
                imagefill($flat, 0, 0, $white);
                imagecopy($flat, $image, 0, 0, 0, 0, $newWidth, $newHeight);
                imagedestroy($image);
                $image = $flat;
            }
        }

        $temporary = tempnam(sys_get_temp_dir(), 'imagehost_');
        if ($temporary === false) {
            imagedestroy($image);
            return $result;
        }

        switch ($outputMime) {
            case 'image/jpeg':
                imageinterlace($image, true);
                $saved = imagejpeg($image, $temporary, (int)ih_config('jpeg_quality'));
                break;
            case 'image/png':
                $saved = imagepng($image, $temporary, max(0, min(9, (int)ih_config('png_compression'))));
                break;
            case 'image/webp':
                $saved = function_exists('imagewebp')
                    ? imagewebp($image, $temporary, (int)ih_config('webp_quality'))
                    : false;
                break;
            default:
                $saved = false;
        }
        imagedestroy($image);

        $compressedSize = $saved && is_file($temporary) ? (int)filesize($temporary) : 0;
        // 尺寸缩小时采用新图；仅重编码时，只有体积确实变小才替换。
        if ($compressedSize > 0 && ($needsResize || $mustConvert || $compressedSize < $size)) {
            $result['path'] = $temporary;
            $result['temporary'] = true;
            $result['mime'] = $outputMime;
            $result['width'] = $newWidth;
            $result['height'] = $newHeight;
            $result['optimized'] = true;
            return $result;
        }

        @unlink($temporary);
        return $result;
    }
}

/**
 * 视频存储。
 * 视频不做转码，保留原文件以避免服务器 CPU 开销；
 * 分组目录、索引结构与 ImageHost 保持一致，便于统一管理。
 */
final class VideoHost
{
    private string $videoDir;
    private string $dataDir;
    private string $registryFile;

    public function __construct()
    {
        $this->videoDir = rtrim(str_replace('\\', '/', (string)ih_config('video_dir')), '/');
        $this->dataDir = rtrim(str_replace('\\', '/', (string)ih_config('data_dir')), '/');
        $this->registryFile = $this->dataDir . '/video_groups.json';

        foreach ([$this->videoDir, $this->dataDir, $this->dataDir . '/video_indexes'] as $directory) {
            if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
                throw new RuntimeException('无法创建目录：' . $directory);
            }
        }

        // 默认分组只在首次初始化时创建；删除后不应在后续请求中重新出现。
        if (!is_file($this->registryFile)) {
            $this->mutateJson($this->registryFile, ['groups' => []], static function (&$data): void {
                $data['groups'][] = [
                    'id' => 'default',
                    'name' => '默认视频分组',
                    'created' => time(),
                ];
            });
            $defaultDirectory = $this->groupDirectory('default');
            if (!is_dir($defaultDirectory) && !mkdir($defaultDirectory, 0755, true) && !is_dir($defaultDirectory)) {
                throw new RuntimeException('无法创建默认视频分组目录');
            }
        }
    }

    private function readJson(string $file, array $default): array
    {
        return ih_read_json_file($file, $default);
    }

    private function mutateJson(string $file, array $default, callable $callback)
    {
        return ih_mutate_json_file($file, $default, $callback);
    }

    public static function validGroupId(string $id): bool
    {
        return ImageHost::validGroupId($id);
    }

    private function indexFile(string $groupId): string
    {
        return $this->dataDir . '/video_indexes/' . $groupId . '.json';
    }

    private function groupDirectory(string $groupId): string
    {
        return $this->videoDir . '/' . $groupId;
    }

    /** 视频索引按组内相对路径建映射，避免每次列表/随机都执行 ffprobe。 */
    private function indexedVideos(string $groupId): array
    {
        $index = $this->readJson($this->indexFile($groupId), ['videos' => []]);
        $map = [];
        foreach ($index['videos'] ?? [] as $record) {
            if (is_array($record) && isset($record['file'])) {
                $map[(string)$record['file']] = $record;
            }
        }
        return $map;
    }

    /**
     * 生成视频公开记录。索引元数据与文件大小、修改时间一致时直接复用，
     * 新文件（如 FTP 放入）才做容器头检查和 ffprobe 探测。
     */
    private function describeVideo(string $groupId, SplFileInfo $item, array $indexed): ?array
    {
        $path = $item->getPathname();
        $relative = ih_relative_media_path($this->groupDirectory($groupId), $path);
        $allowed = (array)ih_config('allowed_video_mime');
        $cached = $indexed[$relative] ?? null;
        if (is_array($cached) && ih_cached_media_matches($cached, $item)) {
            $mime = (string)($cached['mime'] ?? '');
            if (isset($allowed[$mime])) {
                $duration = (int)($cached['duration'] ?? 0);
                return [
                    'id' => $relative,
                    'group' => $groupId,
                    'file' => $relative,
                    'original' => (string)($cached['original'] ?? $item->getBasename()),
                    'name' => (string)($cached['name'] ?? ''),
                    'size' => $item->getSize(),
                    'mime' => $mime,
                    'width' => (int)($cached['width'] ?? 0),
                    'height' => (int)($cached['height'] ?? 0),
                    'duration' => $duration,
                    'created' => $item->getMTime(),
                ];
            }
        }

        $containerMime = $this->normalizeVideoMime($this->containerVideoMime($path));
        if ($containerMime === '' || !isset($allowed[$containerMime])) {
            return null;
        }
        $meta = $this->probeVideo($path);
        return [
            'id' => $relative,
            'group' => $groupId,
            'file' => $relative,
            'original' => $item->getBasename(),
            'size' => $item->getSize(),
            'mime' => $meta['mime'],
            'width' => $meta['width'],
            'height' => $meta['height'],
            'duration' => $meta['duration'],
            'created' => $item->getMTime(),
        ];
    }

    public function groups(): array
    {
        $registry = $this->readJson($this->registryFile, ['groups' => []]);
        $displayNames = [];
        foreach ($registry['groups'] ?? [] as $group) {
            $displayNames[(string)$group['id']] = (string)$group['name'];
        }

        $groups = [];
        foreach (glob($this->videoDir . '/*', GLOB_ONLYDIR) ?: [] as $directory) {
            $id = basename($directory);
            if (!self::validGroupId($id)) {
                continue;
            }
            $groups[] = [
                'id' => $id,
                'name' => $displayNames[$id] ?? $id,
                'created' => filemtime($directory) ?: time(),
            ];
        }
        usort($groups, static function (array $a, array $b): int {
            return strcasecmp((string)$a['name'], (string)$b['name']);
        });
        return $groups;
    }

    public function group(string $id): ?array
    {
        foreach ($this->groups() as $group) {
            if ((string)$group['id'] === $id) {
                return $group;
            }
        }
        return null;
    }

    public function requireGroup(string $id): array
    {
        $group = $this->group($id);
        if ($group === null) {
            throw new InvalidArgumentException('视频分组不存在');
        }
        return $group;
    }

    public function createGroup(string $id, string $name): array
    {
        $id = trim($id);
        $name = trim($name);
        if (!self::validGroupId($id)) {
            throw new InvalidArgumentException('分组标识需为 1~32 位字母、数字、下划线或短横线，且以字母或数字开头');
        }
        if ($name === '') {
            $name = $id;
        }
        if (strlen($name) > 120) {
            throw new InvalidArgumentException('分组名称过长');
        }
        if ($this->group($id) !== null) {
            throw new InvalidArgumentException('分组标识已存在');
        }

        $group = ['id' => $id, 'name' => $name, 'created' => time()];
        $this->mutateJson($this->registryFile, ['groups' => []], static function (&$data) use ($group): void {
            $data['groups'][] = $group;
        });
        $directory = $this->groupDirectory($id);
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new RuntimeException('无法创建视频分组目录');
        }
        return $group;
    }

    public function deleteGroup(string $id): void
    {
        $this->requireGroup($id);
        $this->removeGroupDirectory($id);
        $index = $this->indexFile($id);
        if (is_file($index)) {
            unlink($index);
        }
        $this->mutateJson($this->registryFile, ['groups' => []], static function (&$data) use ($id): void {
            $data['groups'] = array_values(array_filter(
                $data['groups'],
                static function (array $group) use ($id): bool {
                    return (string)$group['id'] !== $id;
                }
            ));
        });
    }

    private function removeGroupDirectory(string $id): void
    {
        $root = realpath($this->videoDir);
        $directory = realpath($this->groupDirectory($id));
        if ($directory === false) {
            return;
        }
        if ($root === false || strpos($directory, $root . DIRECTORY_SEPARATOR) !== 0) {
            throw new RuntimeException('视频分组目录越界，已停止删除');
        }
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($directory);
    }

    private function publicRecord(array $record): array
    {
        $segments = explode('/', (string)$record['file']);
        $encoded = implode('/', array_map('rawurlencode', $segments));
        $record['url'] = ih_base_url() . '/videos/' . rawurlencode((string)$record['group']) . '/' . $encoded;
        $record['device'] = ih_media_device($record['width'] ?? 0, $record['height'] ?? 0);
        return $record;
    }

    /**
     * 递归扫描视频分组目录。已入库且未变动的文件复用索引元数据，
     * 未入库文件才做容器检查与 ffprobe 探测。
     */
    private function scanGroupVideos(string $groupId): array
    {
        $directory = $this->groupDirectory($groupId);
        if (!is_dir($directory)) {
            return [];
        }
        $extensions = array_values((array)ih_config('allowed_video_mime'));
        $indexed = $this->indexedVideos($groupId);
        $videos = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $item) {
            if (!$item->isFile() || !in_array(strtolower($item->getExtension()), $extensions, true)) {
                continue;
            }
            $record = $this->describeVideo($groupId, $item, $indexed);
            if ($record !== null) {
                $videos[] = $record;
            }
        }
        usort($videos, static function (array $a, array $b): int {
            return $b['created'] <=> $a['created'];
        });
        return $videos;
    }

    private function normalizeVideoMime(string $mime): string
    {
        $mime = strtolower(trim(explode(';', $mime)[0]));
        $aliases = [
            'application/ogg' => 'video/ogg',
            'video/x-ogg' => 'video/ogg',
            'application/x-matroska' => 'video/x-matroska',
            'video/mkv' => 'video/x-matroska',
            'video/avi' => 'video/x-msvideo',
            'video/msvideo' => 'video/x-msvideo',
            'video/x-msvideo' => 'video/x-msvideo',
            'video/x-quicktime' => 'video/quicktime',
            'video/x-m4v' => 'video/mp4',
            'application/mp4' => 'video/mp4',
            'video/x-mpeg' => 'video/mpeg',
        ];
        return $aliases[$mime] ?? $mime;
    }

    /**
     * 通过容器头识别真实视频类型，避免依赖客户端 MIME 或仅凭扩展名放行。
     */
    private function containerVideoMime(string $path): string
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return '';
        }
        $header = fread($handle, 16);
        fclose($handle);
        if (!is_string($header) || strlen($header) < 12) {
            return '';
        }
        if (substr($header, 4, 4) === 'ftyp') {
            $brand = substr($header, 8, 4);
            return $brand === 'qt  ' ? 'video/quicktime' : 'video/mp4';
        }
        if (substr($header, 0, 4) === "\x1A\x45\xDF\xA3") {
            $handle = @fopen($path, 'rb');
            $prefix = $handle === false ? '' : (string)fread($handle, 65536);
            if ($handle !== false) {
                fclose($handle);
            }
            return stripos($prefix, 'webm') !== false ? 'video/webm' : 'video/x-matroska';
        }
        if (substr($header, 0, 4) === 'OggS') {
            return 'video/ogg';
        }
        if (substr($header, 0, 4) === 'RIFF' && substr($header, 8, 4) === 'AVI ') {
            return 'video/x-msvideo';
        }
        if (substr($header, 0, 3) === 'FLV') {
            return 'video/x-flv';
        }
        if (substr($header, 0, 4) === "\x00\x00\x01\xBA" || substr($header, 0, 4) === "\x00\x00\x01\xB3") {
            return 'video/mpeg';
        }
        return '';
    }

    /**
     * 探测视频信息：优先使用 ffprobe，其次回退到 getimagesize（部分 mp4 可解析出分辨率）。
     */
    private function probeVideo(string $path): array
    {
        $meta = [
            'mime' => $this->normalizeVideoMime(ih_detect_mime($path, '')),
            'width' => 0,
            'height' => 0,
            'duration' => 0,
        ];
        if ($meta['mime'] === '') {
            $meta['mime'] = $this->containerVideoMime($path);
        }

        $ffprobe = trim((string)ih_config('video_ffprobe'));
        if ($ffprobe === '') {
            $ffprobe = 'ffprobe';
        }
        if (is_callable('exec')) {
            $command = escapeshellarg($ffprobe) . ' -v quiet -print_format json -show_format -show_streams '
                . escapeshellarg($path) . (DIRECTORY_SEPARATOR === '\\' ? ' 2>NUL' : ' 2>/dev/null');
            $lines = @exec($command, $outputLines, $status);
            $output = is_array($lines) ? implode("\n", $lines) : '';
            if ($status === 0 && $output !== '') {
                $decoded = json_decode($output, true);
                if (is_array($decoded)) {
                    foreach ($decoded['streams'] ?? [] as $stream) {
                        if (($stream['codec_type'] ?? '') !== 'video') {
                            continue;
                        }
                        $meta['width'] = (int)($stream['width'] ?? 0);
                        $meta['height'] = (int)($stream['height'] ?? 0);
                        $streamDuration = (float)($stream['duration'] ?? 0);
                        if ($streamDuration > 0) {
                            $meta['duration'] = (int)round($streamDuration);
                        }
                        break;
                    }
                    $duration = (float)($decoded['format']['duration'] ?? 0);
                    if ($duration > 0) {
                        $meta['duration'] = (int)round($duration);
                    }
                }
            }
        }

        if ($meta['width'] < 1 || $meta['height'] < 1) {
            $info = @getimagesize($path);
            if ($info !== false) {
                $meta['width'] = (int)($info[0] ?? 0);
                $meta['height'] = (int)($info[1] ?? 0);
            }
        }
        return $meta;
    }

    /** $device 为 pc/mobile 时，首页视频预览优先挑选横屏/竖屏视频，与随机接口保持一致。 */
    public function summaries(string $device = ''): array
    {
        $result = [];
        foreach ($this->groups() as $group) {
            $id = (string)$group['id'];
            $videos = $this->scanGroupVideos($id);
            $group['count'] = count($videos);
            $group['random_url'] = ih_base_url() . '/api.php?video=' . rawurlencode($id);
            $sample = null;
            if ($videos) {
                $candidates = $videos;
                if ($device === 'pc' || $device === 'mobile') {
                    $matching = array_values(array_filter($videos, static function (array $record) use ($device): bool {
                        return ih_media_device($record['width'] ?? 0, $record['height'] ?? 0) === $device;
                    }));
                    if ($matching) {
                        $candidates = $matching;
                    }
                }
                $sample = $this->publicRecord($candidates[0]);
            }
            $group['sample'] = $sample;
            $result[] = $group;
        }
        return $result;
    }

    /**
     * 重命名视频分组。
     * 当 $newId 非空且不同于旧标识时，同步重命名存储目录 videos/{id} 与索引文件
     * data/video_indexes/{id}.json，并刷新索引内每条记录的 group 字段；任一步失败则回滚。
     */
    public function renameGroup(string $id, string $newId, string $name): array
    {
        $this->requireGroup($id);
        $newId = trim($newId);
        $name = trim($name);
        $changingId = $newId !== '' && $newId !== $id;

        if ($changingId && !self::validGroupId($newId)) {
            throw new InvalidArgumentException('分组标识需为 1~32 位字母、数字、下划线或短横线，且以字母或数字开头');
        }
        if ($changingId && $this->group($newId) !== null) {
            throw new InvalidArgumentException('分组标识已存在');
        }
        if ($name === '') {
            if ($changingId) {
                $name = $newId;
            } else {
                throw new InvalidArgumentException('请输入有效的分组名称');
            }
        }
        if (strlen($name) > 120) {
            throw new InvalidArgumentException('分组名称过长');
        }

        $targetId = $changingId ? $newId : $id;

        if ($changingId) {
            $root = realpath($this->videoDir);
            $oldDir = $this->groupDirectory($id);
            $newDir = $this->groupDirectory($newId);
            $oldReal = realpath($oldDir);
            if ($root === false || $oldReal === false || strpos($oldReal, $root . DIRECTORY_SEPARATOR) !== 0) {
                throw new RuntimeException('分组目录越界，已停止重命名');
            }
            if (is_dir($newDir)) {
                throw new RuntimeException('目标目录已存在');
            }
            if (!rename($oldDir, $newDir)) {
                throw new RuntimeException('分组目录重命名失败，请检查目录权限');
            }

            // 索引文件跟随分组标识重命名；失败时回滚目录。
            $oldIndex = $this->indexFile($id);
            if (is_file($oldIndex)) {
                $newIndex = $this->indexFile($newId);
                if (is_file($newIndex) || !rename($oldIndex, $newIndex)) {
                    @rename($newDir, $oldDir);
                    throw new RuntimeException('索引文件重命名失败');
                }
            }
        }

        // 刷新索引内每条记录的 group 字段，确保基于索引生成的链接使用新标识。
        $indexFile = $this->indexFile($targetId);
        if (is_file($indexFile)) {
            $this->mutateJson($indexFile, ['videos' => []], static function (&$data) use ($targetId): void {
                if (!empty($data['videos']) && is_array($data['videos'])) {
                    foreach ($data['videos'] as &$record) {
                        $record['group'] = $targetId;
                    }
                    unset($record);
                }
            });
        }

        $this->mutateJson($this->registryFile, ['groups' => []], static function (&$data) use ($id, $changingId, $newId, $name, $targetId): void {
            $found = false;
            foreach ($data['groups'] as &$group) {
                if ((string)$group['id'] === $id) {
                    if ($changingId) {
                        $group['id'] = $newId;
                    }
                    $group['name'] = $name;
                    $found = true;
                    break;
                }
            }
            unset($group);
            if (!$found) {
                // 目录存在但 registry 无记录（如手动建目录），补一条，避免改名静默无效。
                $data['groups'][] = ['id' => $targetId, 'name' => $name, 'created' => time()];
            }
        });

        return $this->requireGroup($targetId);
    }

    public function listVideos(string $groupId, int $page, int $perPage, string $query = '', string $device = ''): array
    {
        $this->requireGroup($groupId);
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $query = trim($query);
        $videos = $this->scanGroupVideos($groupId);
        if ($query !== '') {
            $videos = array_values(array_filter($videos, static function (array $record) use ($query): bool {
                return stripos((string)$record['original'], $query) !== false
                    || stripos((string)($record['name'] ?? ''), $query) !== false
                    || stripos((string)$record['file'], $query) !== false;
            }));
        }
        if ($device === 'pc' || $device === 'mobile') {
            $videos = array_values(array_filter($videos, static function (array $record) use ($device): bool {
                return ih_media_device($record['width'] ?? 0, $record['height'] ?? 0) === $device;
            }));
        }
        $total = count($videos);
        $records = array_slice($videos, ($page - 1) * $perPage, $perPage);
        return [
            'items' => array_map(function (array $record): array {
                return $this->publicRecord($record);
            }, $records),
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'pages' => max(1, (int)ceil($total / $perPage)),
        ];
    }

    /**
     * 随机取一个视频，返回公开记录。
     * $device 为 pc 时优先横屏视频，mobile 时优先竖屏视频；没有匹配时回退任意一个。
     */
    public function randomVideo(string $groupId, string $exclude = '', string $device = ''): array
    {
        $this->requireGroup($groupId);
        $directory = $this->groupDirectory($groupId);
        if (!is_dir($directory)) {
            throw new InvalidArgumentException('该分组暂无视频');
        }
        $exclude = str_replace('\\', '/', trim($exclude));
        $wanted = ($device === 'pc' || $device === 'mobile') ? $device : '';
        $extensions = array_values((array)ih_config('allowed_video_mime'));
        $indexed = $this->indexedVideos($groupId);
        $candidates = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $item) {
            if (!$item->isFile() || !in_array(strtolower($item->getExtension()), $extensions, true)) {
                continue;
            }
            if ($exclude !== ''
                && ih_relative_media_path($directory, $item->getPathname()) === $exclude) {
                continue;
            }
            $candidates[] = ['item' => $item];
        }

        // 未入库文件按需探测，抽到有效文件即返回，避免为一次随机请求跑满 ffprobe。
        $fallback = null;
        while ($candidates) {
            $key = random_int(0, count($candidates) - 1);
            $candidate = $candidates[$key];
            array_splice($candidates, $key, 1);
            $record = $this->describeVideo($groupId, $candidate['item'], $indexed);
            if ($record === null) {
                continue;
            }
            if ($wanted !== '' && ih_media_device($record['width'] ?? 0, $record['height'] ?? 0) !== $wanted) {
                if ($fallback === null) {
                    $fallback = $record;
                }
                continue;
            }
            return $this->publicRecord($record);
        }
        if ($fallback !== null) {
            return $this->publicRecord($fallback);
        }
        throw new InvalidArgumentException('该分组暂无视频');
    }

    public function upload(string $groupId, array $file): array
    {
        $this->requireGroup($groupId);
        $error = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error !== UPLOAD_ERR_OK) {
            $messages = [
                UPLOAD_ERR_INI_SIZE => '视频超过 upload_max_filesize 限制',
                UPLOAD_ERR_FORM_SIZE => '视频超过表单大小限制',
                UPLOAD_ERR_PARTIAL => '视频仅上传了一部分',
                UPLOAD_ERR_NO_FILE => '请选择视频',
                UPLOAD_ERR_NO_TMP_DIR => '服务器缺少临时目录',
                UPLOAD_ERR_CANT_WRITE => '服务器无法写入视频',
                UPLOAD_ERR_EXTENSION => '上传被 PHP 扩展中止',
            ];
            throw new InvalidArgumentException($messages[$error] ?? '上传失败，错误码：' . $error);
        }

        $tmp = (string)($file['tmp_name'] ?? '');
        $size = (int)($file['size'] ?? 0);
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            throw new InvalidArgumentException('无效的上传文件');
        }
        $maxSize = (int)ih_config('max_video_size');
        if ($size < 1 || $size > $maxSize) {
            throw new InvalidArgumentException('单个视频不能超过 ' . round($maxSize / 1048576) . 'MB');
        }

        $allowed = ih_config('allowed_video_mime');
        $extension = strtolower((string)pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
        $detectedMime = $this->normalizeVideoMime(ih_detect_mime($tmp, ''));
        $containerMime = $this->containerVideoMime($tmp);
        // 容器头是最终依据；finfo 与浏览器对 MKV/OGV/AVI 的类型标记经常不一致。
        $mime = $containerMime !== '' && isset($allowed[$containerMime]) ? $containerMime : '';
        if ($mime === '') {
            throw new InvalidArgumentException(
                '无法识别视频格式（扩展名：' . ($extension !== '' ? $extension : '无')
                . '，检测类型：' . ($detectedMime !== '' ? $detectedMime : '未知')
                . '）。仅支持 MP4、WebM、OGG、MOV、AVI、MKV、FLV、MPEG'
            );
        }
        $declared = $this->normalizeVideoMime(strtolower(trim((string)($file['type'] ?? ''))));
        if ($declared !== '' && isset($allowed[$declared]) && $declared !== $mime) {
            throw new InvalidArgumentException('上传类型（' . $declared . '）与视频内容（' . $mime . '）不符');
        }

        $subDirectory = date('Ym');
        $directory = $this->groupDirectory($groupId) . '/' . $subDirectory;
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new RuntimeException('无法创建视频存储目录');
        }

        $id = date('YmdHis') . substr((string)microtime(), 2, 3) . bin2hex(random_bytes(3));
        $extension = $allowed[$mime];
        $filename = $id . '.' . $extension;
        $destination = $directory . '/' . $filename;

        if (!move_uploaded_file($tmp, $destination)) {
            throw new RuntimeException('视频保存失败，请检查 videos 目录权限');
        }
        @chmod($destination, 0644);

        $original = trim((string)($file['name'] ?? $filename));
        $original = str_replace(["\r", "\n", "\0"], '', $original);
        if (strlen($original) > 240) {
            $original = substr($original, -240);
        }

        $meta = $this->probeVideo($destination);
        $record = [
            'id' => $subDirectory . '/' . $filename,
            'group' => $groupId,
            'file' => $subDirectory . '/' . $filename,
            'original' => $original !== '' ? $original : $filename,
            'size' => (int)filesize($destination),
            'mime' => $mime,
            'width' => $meta['width'],
            'height' => $meta['height'],
            'duration' => $meta['duration'],
            'created' => time(),
        ];

        try {
            $this->mutateJson($this->indexFile($groupId), ['videos' => []], static function (&$data) use ($record): void {
                array_unshift($data['videos'], $record);
            });
        } catch (Throwable $exception) {
            @unlink($destination);
            throw $exception;
        }
        return $this->publicRecord($record);
    }

    public function deleteVideos(string $groupId, array $ids): array
    {
        $this->requireGroup($groupId);
        $directory = $this->groupDirectory($groupId);
        $extensions = array_values((array)ih_config('allowed_video_mime'));
        $indexed = $this->indexedVideos($groupId);
        $removed = [];
        foreach ($ids as $id) {
            if (!is_scalar($id) || (string)$id === '') {
                continue;
            }
            $id = (string)$id;
            $path = ih_safe_media_path($directory, $id, $extensions);
            if ($path === null) {
                continue;
            }
            $record = $this->describeVideo($groupId, new SplFileInfo($path), $indexed);
            if ($record === null || !unlink($path)) {
                continue;
            }
            $record['id'] = $id;
            $removed[] = $this->publicRecord($record);
        }
        usort($removed, static function (array $a, array $b): int {
            return ($b['created'] ?? 0) <=> ($a['created'] ?? 0);
        });
        return $removed;
    }

    /** 重命名存储文件本身，并同步更新索引；文件名变化后原链接随之改变。 */
    public function renameMedia(string $groupId, string $id, string $name): array
    {
        $this->requireGroup($groupId);
        $directory = $this->groupDirectory($groupId);
        $extensions = array_values((array)ih_config('allowed_video_mime'));
        $path = ih_safe_media_path($directory, $id, $extensions);
        if ($path === null) {
            throw new InvalidArgumentException('视频不存在');
        }
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $base = ih_clean_media_basename($name);
        // 名称里携带的扩展名一律剥离，文件类型始终沿用原文件，不允许在重命名时修改。
        $base = ih_clean_media_basename((string)preg_replace('/\.[a-z0-9]{1,10}$/i', '', $base));
        if ($base === '') {
            throw new InvalidArgumentException('请输入有效的文件名');
        }
        if (strlen($base) > 200) {
            throw new InvalidArgumentException('文件名过长');
        }
        $filename = $extension !== '' ? $base . '.' . $extension : $base;
        if (!in_array(strtolower(pathinfo($filename, PATHINFO_EXTENSION)), $extensions, true)) {
            throw new InvalidArgumentException('不支持的文件类型');
        }
        $target = dirname($path) . '/' . $filename;
        $changed = str_replace('\\', '/', $target) !== str_replace('\\', '/', $path);
        if ($changed && file_exists($target)) {
            throw new InvalidArgumentException('同名文件已存在');
        }
        $oldRelative = ih_relative_media_path($directory, $path);
        $newRelative = ih_relative_media_path($directory, $target);
        $record = $this->describeVideo($groupId, new SplFileInfo($path), $this->indexedVideos($groupId));
        if ($record === null) {
            throw new RuntimeException('无法读取视频信息');
        }
        if ($changed && !@rename($path, $target)) {
            throw new RuntimeException('重命名失败，请检查目录权限');
        }
        $record['id'] = $newRelative;
        $record['file'] = $newRelative;
        $record['original'] = $filename;
        $record['name'] = $filename;
        unset($record['url']);
        $this->mutateJson($this->indexFile($groupId), ['videos' => []], static function (&$data) use ($oldRelative, $record): void {
            $videos = is_array($data['videos'] ?? null) ? $data['videos'] : [];
            foreach ($videos as $index => $item) {
                if (is_array($item) && (string)($item['file'] ?? '') === $oldRelative) {
                    $data['videos'][$index] = $record;
                    return;
                }
            }
            array_unshift($videos, $record);
            $data['videos'] = $videos;
        });
        return $this->publicRecord($record);
    }
}
