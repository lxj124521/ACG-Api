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

/** 解析 device 参数：仅 pc/mobile 定向；all、未传或非法值均不限设备，不做 User-Agent 自动识别。 */
function ih_resolve_device(): string
{
    $device = strtolower(ih_request_string('device'));
    return ($device === 'pc' || $device === 'mobile') ? $device : '';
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
$animeQuoteActions = ['yulu', 'anime', 'animequote', 'anime_quote', 'dongman', '动漫语录', '语录'];
$hsrActions = ['hsr', 'starrail', 'star-rail', 'star_rail', 'hsr_character', '崩坏星穹铁道', '星穹铁道'];
$genshinActions = ['genshin', 'genshin_character', 'ys', '原神'];
$hoyoActions = array_merge($hsrActions, $genshinActions);
$musicActions = ['music', 'netease', 'wangyi', '网易云', '点歌'];
$beianActions = ['beian', 'icp', 'cpbeian', 'cp备案', '备案查询', '备案'];
$wzryActions = ['wzry', 'wzry_power', 'wzrypower', 'wangzhe', 'wangzhezhanli', '王者战力', '战力查询'];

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
    : ($action === '' || in_array($action, $quoteActions, true) || in_array($action, $animeQuoteActions, true) || in_array($action, $hoyoActions, true) || in_array($action, $musicActions, true) || in_array($action, $beianActions, true) || in_array($action, $wzryActions, true));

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
        'yulu'  => 'GET/POST /api.php?action=yulu（动漫语录，或 /api.php?anime）',
        'hsr' => 'GET/POST /api.php?action=hsr（崩坏：星穹铁道角色图鉴；msg=角色名查询，不传 msg 随机）',
        'genshin' => 'GET/POST /api.php?action=genshin（原神角色图鉴；msg=角色名查询，不传 msg 随机）',
        'music' => 'GET/POST /api.php?action=music（网易云点歌；msg=歌名查询，不传 msg 随机热歌）',
        'beian' => 'GET/POST /api.php?action=beian（域名备案查询；domain=域名，refresh=1 强制更新本地缓存）',
        'wzry' => 'GET/POST /api.php?action=wzry（查询王者英雄国服/省榜/市榜/县榜上榜战力；msg=英雄名，refresh=1 强制更新本地缓存）',
        'login' => 'GET/POST /api.php?action=login（字段 password；建议使用 POST，避免密码出现在 URL 中）',
        'logout' => 'GET/POST /api.php?action=logout',
    ]);
}

function ih_image_help(): void
{
    ih_json(200, 0, '图床 API（图片）运行正常', [
        'upload'        => 'POST /api.php?img=&action=upload（字段：group、file；Header：X-Token）',
        'list'          => 'GET/POST /api.php?img=&action=list（group/page/per_page/q/device，GET 走 URL，POST 走表单；device=pc|mobile 按横竖图筛选）',
        'random'        => 'GET/POST /api.php?img={分组ID}（302 跳转随机图片，redirect=0 返回 JSON；支持 exclude 与 device=pc|mobile|all；不传 device 时不识别设备、在全部图片里随机，all 表示不限设备）',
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
        'list'         => 'GET/POST /api.php?video=&action=list（group/page/per_page/q/device，GET 走 URL，POST 走表单；device=pc/mobile 按横竖屏筛选）',
        'random'       => 'GET/POST /api.php?video={分组ID}（302 跳转随机视频；redirect=0 返回 JSON；支持 exclude 与 device=pc/mobile/all，不传 device 时不识别设备、在全部视频里随机）',
        'groups'       => 'GET/POST /api.php?video=&action=groups',
        'create_group' => 'GET/POST /api.php?video=&action=create_group（字段：id、name）',
        'rename_group' => 'GET/POST /api.php?video=&action=rename_group（字段：id、new_id、name）',
        'delete_group' => 'GET/POST /api.php?video=&action=delete_group（字段：id）',
        'delete'       => 'GET/POST /api.php?video=&action=delete（字段：group、ids）',
        'rename_media' => 'POST /api.php?video=&action=rename_media（字段：group、id、name；同时修改文件名与链接）',
    ]);
}

/* ── 米游社观测枢角色图鉴 ─────────────────────────────────── */

function ih_hoyo_source(string $game): array
{
    if ($game === 'hsr') {
        return [
            'name'       => '崩坏：星穹铁道',
            'url'        => 'https://api-static.mihoyo.com/common/blackboard/sr_wiki/v1/home/content/list?app_sn=sr_wiki&channel_id=18',
            'entry'      => 'https://wiki.hoyolab.com/pc/hsr/entry/{id}?lang=zh-cn',
            'detail_url' => 'https://api.yaohud.cn/api/v5/mihoyou/xingqiong.php?msg=',
            'cache'      => 'hoyowiki_hsr_characters.json',
        ];
    }
    return [
        'name'       => '原神',
        'url'        => 'https://api-static.mihoyo.com/common/blackboard/ys_obc/v1/home/content/list?app_sn=ys_obc&channel_id=25',
        'entry'      => 'https://baike.mihoyo.com/ys/obc/content/{id}/detail',
        'detail_url' => 'https://wanghun.top/api/v5/mihoyo/yaohu.php?msg=',
        'cache'      => 'hoyowiki_genshin_characters.json',
    ];
}

/** 频道接口返回的是频道树，卡片可能挂在父节点或子节点上，递归收集全部卡片。 */
function ih_hoyo_collect_cards(array $nodes): array
{
    $cards = [];
    foreach ($nodes as $node) {
        if (!is_array($node)) {
            continue;
        }
        $list = $node['list'] ?? null;
        if (is_array($list)) {
            foreach ($list as $item) {
                if (is_array($item) && isset($item['content_id'])) {
                    $cards[] = $item;
                }
            }
        }
        $children = $node['children'] ?? null;
        if (is_array($children)) {
            $cards = array_merge($cards, ih_hoyo_collect_cards($children));
        }
    }
    return $cards;
}

function ih_hoyo_normalize_card(array $card, array $source): array
{
    $id = trim((string)($card['content_id'] ?? ''));
    $name = trim((string)($card['title'] ?? ''));
    $summary = trim((string)($card['summary'] ?? ''));
    $icon = trim((string)($card['icon'] ?? ''));
    $alias = trim((string)($card['alias_name'] ?? ''));
    $image = $icon;
    $filters = [];

    $ext = $card['ext'] ?? '';
    if (is_string($ext) && $ext !== '') {
        $decoded = json_decode($ext, true);
        if (is_array($decoded)) {
            foreach ($decoded as $section) {
                if (!is_array($section)) {
                    continue;
                }
                $filterText = $section['filter']['text'] ?? '';
                if (is_string($filterText) && $filterText !== '') {
                    $tags = json_decode($filterText, true);
                    if (is_array($tags)) {
                        foreach ($tags as $tag) {
                            if (is_scalar($tag)) {
                                $filters[] = trim((string)$tag);
                            }
                        }
                    } else {
                        $filters[] = $filterText;
                    }
                }
                $pictures = $section['picture']['list'] ?? null;
                if (is_array($pictures)) {
                    foreach ($pictures as $picture) {
                        if (is_string($picture) && $picture !== '') {
                            $image = $picture;
                            break 2;
                        }
                    }
                }
            }
        }
    }

    return [
        'id'      => $id,
        'name'    => $name,
        'summary' => $summary,
        'alias'   => $alias,
        'icon'    => $icon,
        'image'   => $image,
        'filters' => array_values(array_unique(array_filter($filters, 'strlen'))),
        'url'     => str_replace('{id}', rawurlencode($id), $source['entry']),
    ];
}

function ih_remote_http_get(string $url, int $timeout, string $referer = 'https://baike.mihoyo.com/'): string
{
    $userAgent = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 '
        . '(KHTML, like Gecko) Chrome/120.0 Safari/537.36';
    $headers = [
        'User-Agent: ' . $userAgent,
        'Referer: ' . $referer,
        'Accept: application/json, text/plain, */*',
    ];

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        if ($ch !== false) {
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_CONNECTTIMEOUT => $timeout,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 3,
                CURLOPT_ENCODING       => '',
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HTTPHEADER     => $headers,
            ]);
            $body = curl_exec($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($body !== false && $status >= 200 && $status < 300) {
                return (string)$body;
            }
        }
    }

    $context = stream_context_create([
        'http' => [
            'method'          => 'GET',
            'header'          => implode("\r\n", $headers),
            'timeout'         => $timeout,
            'ignore_errors'   => true,
            'follow_location' => 1,
            'max_redirects'   => 3,
        ],
        'ssl'  => ['verify_peer' => true, 'verify_peer_name' => true],
    ]);
    $body = @file_get_contents($url, false, $context);
    return $body === false ? '' : $body;
}

function ih_hoyo_read_cache(string $file): array
{
    if ($file === '' || !is_file($file)) {
        return [];
    }
    $cached = json_decode((string)@file_get_contents($file), true);
    return (is_array($cached) && is_array($cached['records'] ?? null)) ? $cached : [];
}

function ih_hoyo_records(array $source): array
{
    $dataDir = rtrim(str_replace('\\', '/', (string)ih_config('data_dir')), '/');
    $cacheFile = $dataDir !== '' ? $dataDir . '/' . $source['cache'] : '';
    $ttl = max(0, (int)ih_config('hoyowiki_cache_ttl'));
    $cached = ih_hoyo_read_cache($cacheFile);
    if ($cached && ($ttl === 0 || (time() - (int)($cached['cached_at'] ?? 0)) < $ttl)) {
        return $cached['records'];
    }

    $timeout = max(1, min(30, (int)ih_config('hoyowiki_timeout')));
    $raw = ih_remote_http_get($source['url'], $timeout);
    $payload = $raw !== '' ? json_decode($raw, true) : null;
    $nodes = (is_array($payload) && (int)($payload['retcode'] ?? -1) === 0)
        ? ($payload['data']['list'] ?? null)
        : null;

    $records = [];
    if (is_array($nodes)) {
        foreach (ih_hoyo_collect_cards($nodes) as $card) {
            $record = ih_hoyo_normalize_card($card, $source);
            if ($record['id'] !== '' && $record['name'] !== '') {
                $records[] = $record;
            }
        }
    }

    if (!$records) {
        if ($cached) {
            return $cached['records'];
        }
        ih_json(502, 1, '观测枢数据获取失败，且无可用缓存');
    }

    if ($cacheFile !== '') {
        if (!is_dir($dataDir)) {
            @mkdir($dataDir, 0775, true);
        }
        if (is_dir($dataDir)) {
            @file_put_contents(
                $cacheFile,
                ih_json_encode(['cached_at' => time(), 'records' => $records]),
                LOCK_EX
            );
        }
    }
    return $records;
}

/** msg 为空随机；否则按别名/名称精确 > 名称前缀 > 名称包含 > 简介包含择一返回。 */
function ih_hoyo_pick_record(array $records, string $msg): ?array
{
    if ($msg === '') {
        return $records[random_int(0, count($records) - 1)] ?? null;
    }

    $lower = static function (string $value): string {
        return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
    };
    $needle = $lower($msg);
    $best = null;
    $bestScore = -1;
    foreach ($records as $record) {
        $name = $lower($record['name']);
        $alias = $lower($record['alias']);
        $summary = $lower($record['summary']);
        if ($name === $needle || $alias === $needle) {
            $score = 4;
        } elseif (strpos($name, $needle) === 0) {
            $score = 3;
        } elseif (strpos($name, $needle) !== false) {
            $score = 2;
        } elseif (strpos($alias, $needle) !== false || strpos($summary, $needle) !== false) {
            $score = 1;
        } else {
            continue;
        }
        if ($score > $bestScore) {
            $best = $record;
            $bestScore = $score;
            if ($score === 4) {
                break;
            }
        }
    }
    return $best;
}

/** 移除上游响应中的推广、联系方式等引流字段，包括历史缓存中的同名字段。 */
function ih_hoyo_strip_promo($value)
{
    if (!is_array($value)) {
        return $value;
    }
    unset($value['tips'], $value['yaohu']);
    foreach ($value as $key => $item) {
        $value[$key] = ih_hoyo_strip_promo($item);
    }
    return $value;
}

function ih_hoyo_fetch_detail(string $game, string $name, array $source): ?array
{
    $name = trim($name);
    if ($name === '') {
        return null;
    }
    $dataDir = rtrim(str_replace('\\', '/', (string)ih_config('data_dir')), '/');
    $cacheFile = $dataDir !== ''
        ? $dataDir . '/hoyowiki_' . $game . '_detail_' . md5($name) . '.json'
        : '';
    $ttl = max(0, (int)ih_config('hoyowiki_cache_ttl'));
    $cached = [];
    if ($cacheFile !== '' && is_file($cacheFile)) {
        $decoded = json_decode((string)@file_get_contents($cacheFile), true);
        if (is_array($decoded) && is_array($decoded['payload'] ?? null)) {
            $cached = $decoded;
            if ($ttl === 0 || (time() - (int)($decoded['cached_at'] ?? 0)) < $ttl) {
                return ih_hoyo_strip_promo($decoded['payload']);
            }
        }
    }

    $timeout = max(1, min(30, (int)ih_config('hoyowiki_timeout')));
    $raw = ih_remote_http_get($source['detail_url'] . rawurlencode($name), $timeout);
    $payload = $raw !== '' ? json_decode($raw, true) : null;
    if (!is_array($payload) || (int)($payload['code'] ?? 0) !== 200) {
        return isset($cached['payload']) ? ih_hoyo_strip_promo($cached['payload']) : null;
    }
    $payload = ih_hoyo_strip_promo($payload);

    if ($cacheFile !== '') {
        if (!is_dir($dataDir)) {
            @mkdir($dataDir, 0775, true);
        }
        if (is_dir($dataDir)) {
            @file_put_contents(
                $cacheFile,
                ih_json_encode(['cached_at' => time(), 'payload' => $payload]),
                LOCK_EX
            );
        }
    }
    return $payload;
}

/** 妖狐上游对星穹铁道会把 picture/favicon 写死，改用观测枢列表中的角色图。 */
function ih_hoyo_apply_official_images(array $payload, ?array $record): array
{
    if (!is_array($payload) || $record === null) {
        return $payload;
    }
    $oldPicture = trim((string)($payload['picture'] ?? ''));
    if (!empty($record['image'])) {
        $payload['picture'] = $record['image'];
    }
    if (!empty($record['icon'])) {
        $payload['favicon'] = $record['icon'];
    }
    // 上游 text 内嵌了写死的图片链接，随 picture 一起替换为角色官方图。
    $newPicture = trim((string)($payload['picture'] ?? ''));
    if ($oldPicture !== '' && $newPicture !== '' && isset($payload['text']) && is_string($payload['text'])) {
        $payload['text'] = str_replace($oldPicture, $newPicture, $payload['text']);
    }
    return $payload;
}

function ih_handle_hoyowiki(string $game): void
{
    $source = ih_hoyo_source($game);
    $records = ih_hoyo_records($source);
    $msg = ih_request_string('msg');

    if ($msg === '') {
        $candidates = $records;
        shuffle($candidates);
        $payload = null;
        $matched = null;
        foreach (array_slice($candidates, 0, 5) as $candidate) {
            $payload = ih_hoyo_fetch_detail($game, $candidate['name'], $source);
            if ($payload !== null) {
                $matched = $candidate;
                break;
            }
        }
        if ($payload === null) {
            ih_json(502, 1, '随机角色详情获取失败，请稍后重试');
        }
        if ($game === 'hsr') {
            $payload = ih_hoyo_apply_official_images($payload, $matched);
        }
        ih_json_raw($payload, true);
    }

    $record = ih_hoyo_pick_record($records, $msg);
    $query = $record !== null ? $record['name'] : $msg;
    if ($query === '') {
        ih_json(404, 1, '暂无可查询的角色数据');
    }
    $payload = ih_hoyo_fetch_detail($game, $query, $source);
    if ($payload === null) {
        ih_json(502, 1, '角色详情获取失败：' . $query);
    }
    if ($game === 'hsr') {
        $payload = ih_hoyo_apply_official_images($payload, $record);
    }
    ih_json_raw($payload, true);
}

/* ── 网易云点歌 ───────────────────────────────────────────── */

function ih_music_normalize_song(array $song): array
{
    $id = trim((string)($song['id'] ?? ''));
    $artists = [];
    foreach ((array)($song['artists'] ?? []) as $artist) {
        if (is_array($artist) && isset($artist['name'])) {
            $artists[] = trim((string)$artist['name']);
        } elseif (is_string($artist)) {
            $artists[] = trim($artist);
        }
    }
    $album = is_array($song['album'] ?? null) ? $song['album'] : [];
    $cover = trim((string)($album['picUrl'] ?? ''));
    if ($cover === '') {
        $firstArtist = is_array($song['artists'][0] ?? null) ? $song['artists'][0] : [];
        $cover = trim((string)($firstArtist['picUrl'] ?? ''));
    }
    $duration = max(0, (int)($song['duration'] ?? 0));
    $fee = (int)($song['fee'] ?? 0);
    return [
        'id'          => $id,
        'name'        => trim((string)($song['name'] ?? '')),
        'artists'     => array_values(array_filter($artists, 'strlen')),
        'album'       => trim((string)($album['name'] ?? '')),
        'duration_ms' => $duration,
        'duration'    => intdiv($duration, 1000),
        'cover'       => $cover,
        'url'         => 'https://music.163.com/#/song?id=' . rawurlencode($id),
        'play_url'    => 'https://music.163.com/song/media/outer/url?id=' . rawurlencode($id) . '.mp3',
        'fee'         => $fee,
        'vip'         => $fee > 0,
        'source'      => '网易云音乐',
    ];
}

function ih_music_song_detail(string $id): ?array
{
    $id = trim($id);
    if ($id === '' || !preg_match('/^\d+$/', $id)) {
        return null;
    }
    $dataDir = rtrim(str_replace('\\', '/', (string)ih_config('data_dir')), '/');
    $cacheFile = $dataDir !== '' ? $dataDir . '/netease_song_' . $id . '.json' : '';
    $ttl = max(0, (int)ih_config('netease_cache_ttl'));
    $cached = [];
    if ($cacheFile !== '' && is_file($cacheFile)) {
        $decoded = json_decode((string)@file_get_contents($cacheFile), true);
        if (is_array($decoded) && is_array($decoded['song'] ?? null)) {
            $cached = $decoded;
            if ($ttl === 0 || (time() - (int)($decoded['cached_at'] ?? 0)) < $ttl) {
                return $decoded['song'];
            }
        }
    }

    $timeout = max(1, min(30, (int)ih_config('netease_timeout')));
    $url = 'https://music.163.com/api/song/detail?ids=' . rawurlencode('[' . $id . ']');
    $raw = ih_remote_http_get($url, $timeout, 'https://music.163.com/');
    $payload = $raw !== '' ? json_decode($raw, true) : null;
    $song = is_array($payload) ? ($payload['songs'][0] ?? null) : null;
    if (!is_array($song)) {
        return $cached['song'] ?? null;
    }
    $song = ih_music_normalize_song($song);

    if ($cacheFile !== '') {
        if (!is_dir($dataDir)) {
            @mkdir($dataDir, 0775, true);
        }
        if (is_dir($dataDir)) {
            @file_put_contents(
                $cacheFile,
                ih_json_encode(['cached_at' => time(), 'song' => $song]),
                LOCK_EX
            );
        }
    }
    return $song;
}

function ih_music_search(string $msg): ?array
{
    $msg = trim($msg);
    if ($msg === '') {
        return null;
    }
    $timeout = max(1, min(30, (int)ih_config('netease_timeout')));
    $keyword = rawurlencode($msg);
    $urls = [
        'https://music.163.com/api/search/get/web?s=' . $keyword . '&type=1&limit=5&offset=0',
        'https://music.163.com/api/search/get?s=' . $keyword . '&type=1&limit=5&offset=0',
        'https://music.163.com/api/cloudsearch/pc?s=' . $keyword . '&type=1&offset=0&limit=5',
    ];
    $song = null;
    foreach ($urls as $url) {
        $raw = ih_remote_http_get($url, $timeout, 'https://music.163.com/');
        $payload = $raw !== '' ? json_decode($raw, true) : null;
        $songs = is_array($payload) ? ($payload['result']['songs'] ?? null) : null;
        if (is_array($songs) && $songs && is_array($songs[0])) {
            $song = $songs[0];
            break;
        }
    }
    if ($song === null) {
        return null;
    }
    $detail = ih_music_song_detail((string)($song['id'] ?? ''));
    return $detail ?? ih_music_normalize_song($song);
}

function ih_music_hot_songs(): array
{
    $dataDir = rtrim(str_replace('\\', '/', (string)ih_config('data_dir')), '/');
    $cacheFile = $dataDir !== '' ? $dataDir . '/netease_hot_songs.json' : '';
    $ttl = max(0, (int)ih_config('netease_cache_ttl'));
    $cached = ih_hoyo_read_cache($cacheFile);
    if ($cached && ($ttl === 0 || (time() - (int)($cached['cached_at'] ?? 0)) < $ttl)) {
        return $cached['records'];
    }

    $timeout = max(1, min(30, (int)ih_config('netease_timeout')));
    $raw = ih_remote_http_get(
        'https://music.163.com/api/playlist/detail?id=3778678&n=1000',
        $timeout,
        'https://music.163.com/'
    );
    $payload = $raw !== '' ? json_decode($raw, true) : null;
    $tracks = is_array($payload) ? ($payload['result']['tracks'] ?? null) : null;
    $records = [];
    if (is_array($tracks)) {
        foreach (array_slice($tracks, 0, 100) as $track) {
            if (is_array($track)) {
                $records[] = ih_music_normalize_song($track);
            }
        }
    }
    if (!$records) {
        return $cached['records'] ?? [];
    }
    if ($cacheFile !== '') {
        if (!is_dir($dataDir)) {
            @mkdir($dataDir, 0775, true);
        }
        if (is_dir($dataDir)) {
            @file_put_contents(
                $cacheFile,
                ih_json_encode(['cached_at' => time(), 'records' => $records]),
                LOCK_EX
            );
        }
    }
    return $records;
}

function ih_music_random_song(): ?array
{
    $songs = ih_music_hot_songs();
    if (!$songs) {
        return null;
    }
    $song = $songs[random_int(0, count($songs) - 1)];
    return ih_music_song_detail($song['id']) ?? $song;
}

function ih_handle_music(): void
{
    $msg = ih_request_string('msg');
    $song = $msg !== '' ? ih_music_search($msg) : ih_music_random_song();
    if ($song === null) {
        ih_json(404, 1, $msg !== '' ? '未找到歌曲：' . $msg : '暂无可用歌曲');
    }
    if ($msg !== '') {
        $song['query'] = $msg;
    }
    ih_json(200, 0, 'ok', $song);
}

/* ── 域名备案查询 ───────────────────────────────────────────── */

function ih_beian_normalize_domain(string $domain): string
{
    $domain = trim($domain);
    if ($domain === '') {
        return '';
    }
    if (preg_match('~^https?://~i', $domain)) {
        $host = parse_url($domain, PHP_URL_HOST);
        if (is_string($host) && $host !== '') {
            $domain = $host;
        }
    }
    if (strpos($domain, '/') !== false) {
        $domain = explode('/', $domain)[0];
    }
    $domain = strtolower(trim($domain));
    $domain = preg_replace('/:\d+$/', '', $domain);
    $domain = preg_replace('/^www\./', '', $domain);
    $domain = rtrim($domain, '.');
    if (strlen($domain) > 253 || !preg_match('/^(?=.{1,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/i', $domain)) {
        return '';
    }
    return $domain;
}

function ih_beian_query(string $domain, bool $refresh = false): ?array
{
    $dataDir = rtrim(str_replace('\\', '/', (string)ih_config('data_dir')), '/');
    $cacheFile = $dataDir !== '' ? $dataDir . '/beian_' . md5($domain) . '.json' : '';
    $ttl = max(0, (int)ih_config('beian_cache_ttl'));
    $cached = [];
    if (!$refresh && $cacheFile !== '' && is_file($cacheFile)) {
        $decoded = json_decode((string)@file_get_contents($cacheFile), true);
        if (is_array($decoded) && is_array($decoded['payload'] ?? null)) {
            $cached = $decoded;
            if ($ttl === 0 || (time() - (int)($decoded['cached_at'] ?? 0)) < $ttl) {
                return $decoded['payload'];
            }
        }
    }

    $timeout = max(1, min(30, (int)ih_config('beian_timeout')));
    $raw = ih_remote_http_get(
        'https://tcp.lc/api/v2/icp/query?domain=' . rawurlencode($domain),
        $timeout,
        'https://tcp.lc/'
    );
    $payload = $raw !== '' ? json_decode($raw, true) : null;
    $data = is_array($payload) && (int)($payload['code'] ?? -1) === 200
        ? ($payload['data'] ?? null)
        : null;
    if (!is_array($data)) {
        return $cached['payload'] ?? null;
    }
    $data['queried_at'] = date('c');
    $data['local_refreshed'] = $refresh;

    if ($cacheFile !== '') {
        if (!is_dir($dataDir)) {
            @mkdir($dataDir, 0775, true);
        }
        if (is_dir($dataDir)) {
            @file_put_contents(
                $cacheFile,
                ih_json_encode(['cached_at' => time(), 'payload' => $data]),
                LOCK_EX
            );
        }
    }
    return $data;
}

function ih_handle_beian(): void
{
    $domain = ih_request_string('domain');
    if ($domain === '') {
        $domain = ih_request_string('msg');
    }
    $domain = ih_beian_normalize_domain($domain);
    if ($domain === '') {
        ih_json(422, 1, '域名格式不正确，请输入如 baidu.com 的域名');
    }
    $refresh = ih_request_string('refresh') === '1';
    $data = ih_beian_query($domain, $refresh);
    if ($data === null) {
        ih_json(502, 1, '备案查询失败，请稍后重试');
    }
    ih_json(200, 0, 'ok', $data);
}

/* ── 王者荣耀英雄战力查询 ─────────────────────────────────── */

function ih_wzry_normalize_platform(string $platform): string
{
    $platform = strtolower(trim($platform));
    $map = [
        'qq' => 'qq', 'aqq' => 'qq', 'androidqq' => 'qq', '3' => 'qq',
        'wx' => 'wx', 'awx' => 'wx', 'androidwx' => 'wx', '4' => 'wx',
        'ios_qq' => 'ios_qq', 'iqq' => 'ios_qq', 'iosqq' => 'ios_qq', 'pqq' => 'ios_qq', '1' => 'ios_qq',
        'ios_wx' => 'ios_wx', 'iwx' => 'ios_wx', 'ioswx' => 'ios_wx', 'pwx' => 'ios_wx', '2' => 'ios_wx',
    ];
    return $map[$platform] ?? 'qq';
}

function ih_wzry_query(string $hero, string $platform, bool $refresh): array
{
    $dataDir = rtrim(str_replace('\\', '/', (string)ih_config('data_dir')), '/');
    $cacheFile = $dataDir !== '' ? $dataDir . '/wzry_v4_' . md5($hero . '|' . $platform) . '.json' : '';
    $ttl = max(0, (int)ih_config('wzry_cache_ttl'));
    if (!$refresh && $cacheFile !== '' && is_file($cacheFile)) {
        $decoded = json_decode((string)@file_get_contents($cacheFile), true);
        if (is_array($decoded) && is_array($decoded['payload'] ?? null)) {
            if ($ttl === 0 || (time() - (int)($decoded['cached_at'] ?? 0)) < $ttl) {
                $cached = $decoded['payload'];
                $cached['cached'] = true;
                return ['ok' => true, 'data' => $cached];
            }
        }
    }

    $timeout = max(1, min(30, (int)ih_config('wzry_timeout')));
    $url = 'https://www.sapi.run/hero/select.php?hero=' . rawurlencode($hero)
        . '&type=' . rawurlencode($platform);
    $raw = ih_remote_http_get($url, $timeout, 'https://www.sapi.run/');
    $payload = $raw !== '' ? json_decode($raw, true) : null;
    if (!is_array($payload)) {
        return ['ok' => false, 'status' => 502, 'msg' => '战力接口响应异常，请稍后重试'];
    }
    $code = (int)($payload['code'] ?? -1);
    if ($code !== 200 || !is_array($payload['data'] ?? null)) {
        return [
            'ok' => false,
            'status' => $code === 404 ? 404 : 502,
            'msg' => (string)($payload['msg'] ?? '战力查询失败'),
        ];
    }

    $source = $payload['data'];
    $candidates = [
        ['level' => '国服榜', 'region' => '全国', 'power' => (int)($source['guobiao'] ?? 0)],
        ['level' => '省榜', 'region' => (string)($source['province'] ?? ''), 'power' => (int)($source['provincePower'] ?? 0)],
        ['level' => '市榜', 'region' => (string)($source['city'] ?? ''), 'power' => (int)($source['cityPower'] ?? 0)],
        ['level' => '县榜', 'region' => (string)($source['area'] ?? ''), 'power' => (int)($source['areaPower'] ?? 0)],
    ];
    $lowest = null;
    foreach ($candidates as $candidate) {
        if ($candidate['power'] <= 0) {
            continue;
        }
        if ($lowest === null || $candidate['power'] < $lowest['power']) {
            $lowest = $candidate;
        }
    }
    $data = [
        'uid' => (string)($source['uid'] ?? ''),
        'hero' => (string)($source['name'] ?? $hero),
        'alias' => (string)($source['alias'] ?? ''),
        'platform' => (string)($source['platform'] ?? ''),
        'photo' => (string)($source['photo'] ?? ''),
        'province' => (string)($source['province'] ?? ''),
        'provincePower' => (int)($source['provincePower'] ?? 0),
        'city' => (string)($source['city'] ?? ''),
        'cityPower' => (int)($source['cityPower'] ?? 0),
        'area' => (string)($source['area'] ?? ''),
        'areaPower' => (int)($source['areaPower'] ?? 0),
        'guobiao' => (int)($source['guobiao'] ?? 0),
        'minPower' => $lowest ? $lowest['power'] : 0,
        'minLevel' => $lowest ? $lowest['level'] : '',
        'minRegion' => $lowest ? $lowest['region'] : '',
        'updatetime' => (string)($source['updatetime'] ?? ''),
        'platform_code' => $platform,
        'queried_at' => date('c'),
        'cached' => false,
    ];

    if ($cacheFile !== '') {
        if (!is_dir($dataDir)) {
            @mkdir($dataDir, 0775, true);
        }
        if (is_dir($dataDir)) {
            @file_put_contents(
                $cacheFile,
                ih_json_encode(['cached_at' => time(), 'payload' => $data]),
                LOCK_EX
            );
        }
    }
    return ['ok' => true, 'data' => $data];
}

function ih_handle_wzry(): void
{
    $hero = ih_request_string('msg');
    if ($hero === '') {
        $hero = ih_request_string('hero');
    }
    $hero = trim($hero);
    if ($hero === '' || strlen($hero) > 60) {
        ih_json(422, 1, '请输入王者英雄名，如：赵云');
    }
    $platform = ih_wzry_normalize_platform(ih_request_string('type'));
    $pt = ih_request_string('pt');
    if ($pt !== '') {
        $platform = ih_wzry_normalize_platform($pt);
    }
    $refresh = ih_request_string('refresh') === '1';

    $result = ih_wzry_query($hero, $platform, $refresh);
    if (!$result['ok']) {
        ih_json((int)$result['status'], 1, (string)$result['msg']);
    }
    ih_json(200, 0, 'ok', $result['data']);
}

/* ── 图片子系统 ───────────────────────────────────────────── */

function ih_handle_image(string $action, bool $imageRequested): void
{
    if ($action === '') {
        $candidate = ih_request_string('img');
        if ($candidate !== '' && ImageHost::validGroupId($candidate)) {
            $store = new ImageHost();
            $exclude = ih_request_string('exclude');
            $device = ih_resolve_device();
            $image = $store->randomImage($candidate, $exclude, $device);
            if (ih_request_string('redirect') !== '0') {
                header('Vary: User-Agent', false);
                header('Location: ' . $image['url'], true, 302);
                header('Cache-Control: no-store');
                exit;
            }
            ih_json(200, 0, 'ok', $image);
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
                ih_request_string('q'),
                strtolower(ih_request_string('device'))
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
            $device = ih_resolve_device();
            $video = $videos->randomVideo($candidate, $exclude, $device);
            if (ih_request_string('redirect') !== '0') {
                header('Vary: User-Agent', false);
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
                ih_request_string('q'),
                strtolower(ih_request_string('device'))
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

    // 动漫语录为公开接口，数据来自根目录 yulu.txt。
    if (in_array($action, $animeQuoteActions, true)) {
        ih_start_session();
        $animeQuote = ih_random_anime_quote();
        if ($animeQuote === null) {
            ih_json(404, 1, 'yulu.txt 暂无可用语录');
        }
        ih_json_raw($animeQuote, true);
    }

    // 米游社观测枢角色图鉴为公开接口；msg 为空随机，msg 有值时按名称查询。
    if (in_array($action, $hoyoActions, true)) {
        ih_handle_hoyowiki(in_array($action, $hsrActions, true) ? 'hsr' : 'genshin');
    }

    // 网易云点歌为公开接口；msg 为空随机热歌，msg 有值时按歌名查询。
    if (in_array($action, $musicActions, true)) {
        ih_handle_music();
    }

    // 域名备案查询为公开接口；refresh=1 时绕过本地缓存重新查询。
    if (in_array($action, $beianActions, true)) {
        ih_handle_beian();
    }

    // 王者荣耀英雄战力查询为公开接口；msg/hero 传英雄名，refresh=1 绕过本地缓存。
    if (in_array($action, $wzryActions, true)) {
        ih_handle_wzry();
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
