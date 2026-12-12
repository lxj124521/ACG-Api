<?php

declare(strict_types=1);

require __DIR__ . '/app.php';

/**
 * 读取查询参数并强制为字符串。
 * 数组型参数（?img[]=x）会被视为空值，避免类型错误与告警。
 */
function ih_query_string(string $key, bool $trim = true): string
{
    $value = $_GET[$key] ?? '';
    if (!is_string($value)) {
        return '';
    }
    return $trim ? trim($value) : $value;
}

/**
 * 读取 POST 字段并强制为字符串；数组、对象等异常类型一律视为空值。
 */
function ih_post_string(string $key, bool $trim = true): string
{
    $value = $_POST[$key] ?? '';
    if (!is_string($value)) {
        return '';
    }
    return $trim ? trim($value) : $value;
}

/** 整数参数：非法类型回退到默认值，避免 "Array to int conversion" 告警。 */
function ih_query_int(string $key, int $default): int
{
    $value = $_GET[$key] ?? null;
    return is_scalar($value) ? (int)$value : $default;
}

/**
 * 统一请求参数入口：GET 从 URL 读取，POST 优先从表单读取，未提供表单字段时回退到 URL。
 */
function ih_request_string(string $key, bool $trim = true): string
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && array_key_exists($key, $_POST)) {
        return ih_post_string($key, $trim);
    }
    return ih_query_string($key, $trim);
}

function ih_request_int(string $key, int $default): int
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && array_key_exists($key, $_POST)) {
        $value = $_POST[$key];
        return is_scalar($value) ? (int)$value : $default;
    }
    return ih_query_int($key, $default);
}

/** ids 字段支持 GET/POST 的 JSON 数组字符串，也兼容已解析的数组形式。 */
function ih_request_ids(): array
{
    $raw = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && array_key_exists('ids', $_POST)
        ? $_POST['ids']
        : ($_GET['ids'] ?? '[]');
    if (is_array($raw)) {
        $decoded = $raw;
    } elseif (is_string($raw)) {
        $decoded = json_decode(trim($raw), true);
    } else {
        $decoded = [];
    }
    if (!is_array($decoded)) {
        return [];
    }
    $ids = [];
    foreach ($decoded as $value) {
        if (is_scalar($value)) {
            $ids[] = (string)$value;
        }
    }
    return $ids;
}

$action = strtolower(ih_request_string('action'));
$quoteActions = ['quote', 'hitokoto', 'daily', 'yiyan'];

// 随机图片地址：/api.php?img={分组ID}
// 随机诗句：/api.php?hitokoto 等价于 /api.php?action=quote，每次请求重新随机
$query = (string)(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY) ?? '');
$shortQuery = explode('&', $query)[0];
$legacyGroup = '';
if ($action === '' && $shortQuery !== '' && strpos($shortQuery, '=') === false) {
    $shortQuery = rawurldecode($shortQuery);
    if (in_array($shortQuery, $quoteActions, true)) {
        $action = 'quote';
    } elseif (ImageHost::validGroupId($shortQuery)) {
        $legacyGroup = $shortQuery;
    }
}

// 子系统选择：带 video 参数 → 视频子系统；其余（含 img 参数、裸分组、历史 action）→ 图片子系统。
// 严格隔离：视频子系统只实例化 VideoHost，图片子系统只实例化 ImageHost，互不返回对方数据。
$videoRequested = array_key_exists('video', $_GET) || array_key_exists('video', $_POST);
$imageRequested = array_key_exists('img', $_GET) || array_key_exists('img', $_POST);

/* ── 跨域策略 ─────────────────────────────────────────────── */
// 公开接口（帮助、随机图片/视频、诗句）默认允许任意来源读取；
// 管理接口默认只允许同源，需跨域时通过 config.php 的 cors_origins 白名单开启。
$isPublicCall = ($videoRequested || $imageRequested)
    ? ($action === '' || $action === 'random')
    : ($action === '' || in_array($action, $quoteActions, true));

$allowedOrigins = array_values(array_filter(
    array_map('strval', (array)ih_config('cors_origins')),
    static function (string $origin): bool { return $origin !== ''; }
));
$requestOrigin = trim((string)($_SERVER['HTTP_ORIGIN'] ?? ''));
$allowOrigin = null;
if ($isPublicCall && !$allowedOrigins) {
    $allowOrigin = '*';
} elseif ($requestOrigin !== '' && in_array($requestOrigin, $allowedOrigins, true)) {
    $allowOrigin = $requestOrigin;
}
if ($allowOrigin !== null) {
    header('Access-Control-Allow-Origin: ' . $allowOrigin);
    header('Access-Control-Allow-Headers: X-Token, Authorization, X-CSRF-Token, Content-Type');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    if ($allowOrigin !== '*') {
        header('Vary: Origin');
    }
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

/* ── 帮助信息 ─────────────────────────────────────────────── */

function ih_general_help(): void
{
    ih_json(200, 0, '图床 API 运行正常', [
        'version' => '20261213-get-post',
        'image' => '图片子系统：在接口前加 ?img=（随机图直接用 ?img={分组ID}；?action=random 与裸分组短链已移除）',
        'video' => '视频子系统：在接口前加 ?video=（随机视频直接用 ?video={分组ID}）',
        'methods' => '除文件上传外，所有接口同时支持 GET 与 POST；GET 参数放 URL，POST 参数放表单',
        'quote' => 'GET/POST /api.php?action=quote（或 /api.php?hitokoto）',
        'login' => 'GET/POST /api.php?action=login（字段 password；建议使用 POST，避免密码出现在 URL 中）',
        'logout' => 'GET/POST /api.php?action=logout',
    ]);
}

function ih_image_help(): void
{
    ih_json(200, 0, '图床 API（图片）运行正常', [
        'upload'        => 'POST /api.php?img=&action=upload（字段：group、file；Header：X-Token）',
        'list'          => 'GET/POST /api.php?img=&action=list（group/page/per_page/q，GET 走 URL，POST 走表单）',
        'random'        => 'GET/POST /api.php?img={分组ID}（302 跳转随机图片，支持 exclude；POST 时参数放表单）',
        'groups'        => 'GET/POST /api.php?img=&action=groups',
        'create_group'  => 'GET/POST /api.php?img=&action=create_group（字段：id、name）',
        'rename_group'  => 'GET/POST /api.php?img=&action=rename_group（字段：id、new_id、name）',
        'delete_group'  => 'GET/POST /api.php?img=&action=delete_group（字段：id）',
        'delete_images' => 'GET/POST /api.php?img=&action=delete_images（字段：group、ids）',
        'rename_media' => 'POST /api.php?img=&action=rename_media（字段：group、id、name；同时修改文件名与链接）',
    ]);
}

function ih_video_help(): void
{
    ih_json(200, 0, '图床 API（视频）运行正常', [
        'upload'       => 'POST /api.php?video=&action=upload（字段：group、file；Header：X-Token）',
        'list'         => 'GET/POST /api.php?video=&action=list（group/page/per_page/q，GET 走 URL，POST 走表单）',
        'random'       => 'GET/POST /api.php?video={分组ID}（302 跳转随机视频；redirect=0 返回 JSON）',
        'groups'       => 'GET/POST /api.php?video=&action=groups',
        'create_group' => 'GET/POST /api.php?video=&action=create_group（字段：id、name）',
        'rename_group' => 'GET/POST /api.php?video=&action=rename_group（字段：id、new_id、name）',
        'delete_group' => 'GET/POST /api.php?video=&action=delete_group（字段：id）',
        'delete'       => 'GET/POST /api.php?video=&action=delete（字段：group、ids）',
        'rename_media' => 'POST /api.php?video=&action=rename_media（字段：group、id、name；同时修改文件名与链接）',
    ]);
}

/* ── 图片子系统 ───────────────────────────────────────────── */

function ih_handle_image(string $action, bool $imageRequested): void
{
    if ($action === '') {
        $candidate = ih_request_string('img');
        if ($candidate !== '' && ImageHost::validGroupId($candidate)) {
            $store = new ImageHost();
            $exclude = ih_request_string('exclude');
            $image = $store->randomImage($candidate, $exclude);
            header('Location: ' . $image['url'], true, 302);
            header('Cache-Control: no-store');
            exit;
        }
        $imageRequested ? ih_image_help() : ih_general_help();
    }

    if ($action === 'random') {
        ih_json(404, 1, '该接口已移除，请使用 /api.php?img={分组ID} 获取随机图片');
    }

    $store = new ImageHost();
    $writeActions = ['create_group', 'rename_group', 'delete_group', 'upload', 'delete_images', 'rename_media'];
    ih_require_auth(in_array($action, $writeActions, true));

    switch ($action) {
        case 'groups':
            ih_json(200, 0, 'ok', $store->summaries());

        case 'create_group':
            $group = $store->createGroup(ih_request_string('id'), ih_request_string('name'));
            ih_json(201, 0, '分组创建成功', $group);

        case 'rename_group':
            $group = $store->renameGroup(
                ih_request_string('id'),
                ih_request_string('new_id'),
                ih_request_string('name')
            );
            ih_json(200, 0, '分组已重命名', $group);

        case 'delete_group':
            $store->deleteGroup(ih_request_string('id'));
            ih_json(200, 0, '分组及其图片已删除');

        case 'upload':
            ih_require_method('POST');
            ih_check_post_limit();
            if (!isset($_FILES['file'])) {
                ih_json(422, 1, '缺少图片字段 file');
            }
            $record = $store->upload(ih_post_string('group'), $_FILES['file']);
            ih_json(201, 0, '上传成功', $record);

        case 'list':
            $result = $store->listImages(
                ih_request_string('group'),
                ih_request_int('page', 1),
                ih_request_int('per_page', 30),
                ih_request_string('q')
            );
            ih_json(200, 0, 'ok', $result);

        case 'delete_images':
            $ids = ih_request_ids();
            if (!$ids) {
                ih_json(422, 1, '请选择要删除的图片');
            }
            $removed = $store->deleteImages(ih_request_string('group'), $ids);
            ih_json(200, 0, '已删除 ' . count($removed) . ' 张图片', $removed);

        case 'rename_media':
            $record = $store->renameMedia(
                ih_request_string('group'),
                ih_request_string('id'),
                ih_request_string('name')
            );
            ih_json(200, 0, '图片已重命名', $record);

        default:
            ih_json(404, 1, '未知图片接口');
    }
}

/* ── 视频子系统 ───────────────────────────────────────────── */

function ih_handle_video(string $action): void
{
    if ($action === '') {
        $candidate = ih_request_string('video');
        if ($candidate !== '' && VideoHost::validGroupId($candidate)) {
            $videos = new VideoHost();
            $exclude = ih_request_string('exclude');
            $video = $videos->randomVideo($candidate, $exclude);
            if (ih_request_string('redirect') !== '0') {
                header('Location: ' . $video['url'], true, 302);
                header('Cache-Control: no-store');
                exit;
            }
            ih_json(200, 0, 'ok', $video);
        }
        ih_video_help();
    }

    $videos = new VideoHost();
    $writeActions = ['create_group', 'rename_group', 'delete_group', 'upload', 'delete', 'rename_media'];
    ih_require_auth(in_array($action, $writeActions, true));

    switch ($action) {
        case 'groups':
            ih_json(200, 0, 'ok', $videos->summaries());

        case 'create_group':
            $group = $videos->createGroup(ih_request_string('id'), ih_request_string('name'));
            ih_json(201, 0, '视频分组创建成功', $group);

        case 'rename_group':
            $group = $videos->renameGroup(
                ih_request_string('id'),
                ih_request_string('new_id'),
                ih_request_string('name')
            );
            ih_json(200, 0, '视频分组已重命名', $group);

        case 'delete_group':
            $videos->deleteGroup(ih_request_string('id'));
            ih_json(200, 0, '视频分组已删除');

        case 'upload':
            ih_require_method('POST');
            ih_check_post_limit();
            if (!isset($_FILES['file'])) {
                ih_json(422, 1, '缺少视频字段 file');
            }
            $record = $videos->upload(ih_post_string('group'), $_FILES['file']);
            ih_json(201, 0, '上传成功', $record);

        case 'list':
            $result = $videos->listVideos(
                ih_request_string('group'),
                ih_request_int('page', 1),
                ih_request_int('per_page', 30),
                ih_request_string('q')
            );
            ih_json(200, 0, 'ok', $result);

        case 'delete':
            $ids = ih_request_ids();
            if (!$ids) {
                ih_json(422, 1, '请选择要删除的视频');
            }
            $removed = $videos->deleteVideos(ih_request_string('group'), $ids);
            ih_json(200, 0, '已删除 ' . count($removed) . ' 个视频', $removed);

        case 'rename_media':
            $record = $videos->renameMedia(
                ih_request_string('group'),
                ih_request_string('id'),
                ih_request_string('name')
            );
            ih_json(200, 0, '视频已重命名', $record);

        default:
            ih_json(404, 1, '未知视频接口');
    }
}

/* ── 主分发 ───────────────────────────────────────────────── */

try {
    // 随机诗句为公开接口，不区分图片/视频子系统。
    if (in_array($action, $quoteActions, true)) {
        ih_start_session();
        $poem = ih_random_quote();
        if ($poem === null) {
            ih_json(404, 1, 'ShiJu 目录暂无可用诗词');
        }
        ih_json_raw($poem, true);
    }

    // 中性鉴权接口：两个子系统共用同一后台登录态。
    if ($action === 'login') {
        $retry = ih_login_throttle('check');
        if ($retry > 0) {
            header('Retry-After: ' . $retry);
            ih_json(429, 1, '尝试次数过多，请 ' . $retry . ' 秒后再试');
        }
        $password = ih_request_string('password', false);
        if (!hash_equals((string)ih_config('admin_password'), $password)) {
            ih_login_throttle('fail');
            usleep(300000);
            ih_json(401, 1, '管理员密码错误');
        }
        ih_login_throttle('reset');
        ih_start_session();
        session_regenerate_id(true);
        $_SESSION['imagehost_admin'] = true;
        $_SESSION['imagehost_csrf'] = bin2hex(random_bytes(24));
        ih_json(200, 0, '登录成功', ['csrf' => $_SESSION['imagehost_csrf']]);
    }

    if ($action === 'session') {
        ih_start_session();
        ih_json(200, 0, 'ok', [
            'logged_in' => ih_is_admin(),
            'csrf' => ih_is_admin() ? ih_csrf_token() : '',
            'max_upload_size' => ih_config('max_upload_size'),
            'max_video_size' => ih_config('max_video_size'),
            'max_side' => ih_config('max_side'),
            'parallel' => ih_config('upload_parallel'),
        ]);
    }

    if ($action === 'logout') {
        ih_start_session();
        if (ih_is_admin()) {
            ih_check_csrf();
        }
        $_SESSION = [];
        session_destroy();
        ih_json(200, 0, '已退出登录');
    }

    if ($videoRequested) {
        ih_handle_video($action);
    } elseif ($legacyGroup !== '') {
        ih_json(404, 1, '该接口已移除，请使用 /api.php?img={分组ID} 获取随机图片');
    } elseif ($action === '' && !$imageRequested) {
        ih_general_help();
    } else {
        ih_handle_image($action, $imageRequested);
    }
} catch (InvalidArgumentException $exception) {
    ih_json(422, 1, $exception->getMessage());
} catch (Throwable $exception) {
    error_log('[ImageHost] ' . $exception->getMessage()
        . ' @ ' . $exception->getFile() . ':' . $exception->getLine());
    ih_json(500, 1, '服务器处理失败，请稍后重试');
}
