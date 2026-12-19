<?php

declare(strict_types=1);

require __DIR__ . '/app.php';
ih_start_session();
header('Cache-Control: no-store');

$deviceFilter = ih_request_device_filter();
$groups = [];
$error = '';
try {
    $store = new ImageHost();
    $groups = $store->summaries($deviceFilter);
} catch (Throwable $exception) {
    $error = $exception->getMessage();
}

$totalImages = array_sum(array_map(static function (array $group): int {
    return (int)$group['count'];
}, $groups));

$videoGroups = [];
$videoError = '';
try {
    $videoStore = new VideoHost();
    $videoGroups = $videoStore->summaries($deviceFilter);
} catch (Throwable $exception) {
    $videoError = $exception->getMessage();
}
$formatVideoDuration = static function (int $seconds): string {
    $seconds = max(0, $seconds);
    $hours = intdiv($seconds, 3600);
    $minutes = intdiv($seconds % 3600, 60);
    return ($hours ? $hours . ':' . str_pad((string)$minutes, 2, '0', STR_PAD_LEFT) : (string)$minutes)
        . ':' . str_pad((string)($seconds % 60), 2, '0', STR_PAD_LEFT);
};

$heroImages = [];
foreach ($groups as $group) {
    if ((int)$group['count'] < 2 || empty($group['previews'][0])) {
        continue;
    }
    $preview = $group['previews'][0];
    $heroImages[] = [
        'url' => $group['random_url'] . '&exclude=' . rawurlencode((string)$preview['file']),
        'original' => $group['name'] . '随机封面',
        'group_name' => $group['name'],
    ];
    if (count($heroImages) === 3) {
        break;
    }
}
$siteTitle = ih_site_title();
$quotePath = '/api.php?action=quote';
$apiUrl = ih_base_url() . '/api.php';
$quoteApi = $apiUrl . '?action=quote';
$animeQuotePath = '/api.php?action=yulu';
$animeQuoteApi = $apiUrl . '?action=yulu';
$hsrPath = '/api.php?action=hsr';
$hsrApi = $apiUrl . '?action=hsr';
$genshinPath = '/api.php?action=genshin';
$genshinApi = $apiUrl . '?action=genshin';
$musicPath = '/api.php?action=music';
$musicApi = $apiUrl . '?action=music';
$beianPath = '/api.php?action=beian';
$beianApi = $apiUrl . '?action=beian';
$wzryPath = '/api.php?action=wzry';
$wzryApi = $apiUrl . '?action=wzry';
$randomQuote = ih_random_quote();
if ($randomQuote === null) {
    $randomQuote = [
        'content'  => 'ShiJu 目录暂无诗词数据，上传 txt 后即可随机展示。',
        'origin'   => '等待数据',
        'author'   => '系统提示',
        'category' => '古诗文-待补充',
    ];
}
$randomAnimeQuote = ih_random_anime_quote();
if ($randomAnimeQuote === null) {
    $randomAnimeQuote = [
        'content'  => 'yulu.txt 暂无语录数据，添加后即可随机展示。',
        'source'   => '等待数据',
        'category' => '动漫语录',
    ];
}
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<link rel="icon" href="favicon.ico" type="image/x-icon">
<meta name="description" content="简洁、快速的随机图片、随机视频与随机诗句 API，一个接口取图、看视频、读诗句">
<meta name="theme-color" content="#0a0b0f">
<title><?= ih_escape($siteTitle) ?> · 随机图片 / 随机视频 / 随机诗句 API</title>
<style>
:root {
  color-scheme: dark;
  --bg: #090a0e;
  --surface: #12151b;
  --text: #f2f4ee;
  --muted: #949aa6;
  --faint: #6b7180;
  --line: rgba(255,255,255,.1);
  --accent: #d9f57a;
  --accent-2: #a99cff;
  --cyan: #68c7ff;
  --shadow: 0 24px 70px rgba(0,0,0,.4);
}
* { box-sizing: border-box; }
html { scroll-behavior: smooth; scroll-padding-top: 28px; }
body {
  margin: 0; min-height: 100vh; overflow-x: hidden;
  background: radial-gradient(900px 520px at 78% -8%, rgba(169,156,255,.1), transparent 60%), radial-gradient(760px 520px at 4% 8%, rgba(217,245,122,.055), transparent 58%), var(--bg);
  color: var(--text); font-family: Inter, "PingFang SC", "Microsoft YaHei", system-ui, -apple-system, sans-serif; font-size: 14px; line-height: 1.6;
  -webkit-font-smoothing: antialiased;
}
::selection { background: var(--accent); color: #171a0e; }
button, input { font: inherit; }
a { color: inherit; }
button, a, summary { -webkit-tap-highlight-color: transparent; }
button:focus-visible, a:focus-visible, input:focus-visible, summary:focus-visible { outline: 2px solid var(--accent); outline-offset: 4px; }
.ambient { position: fixed; z-index: 0; inset: 0; overflow: hidden; pointer-events: none; }
.ambient span { position: absolute; border-radius: 50%; filter: blur(110px); opacity: .1; animation: drift 16s ease-in-out infinite alternate; }
.ambient span:nth-child(1) { top: -180px; left: -120px; width: 480px; height: 480px; background: var(--accent); }
.ambient span:nth-child(2) { top: 18%; right: -180px; width: 540px; height: 540px; background: #7964e8; animation-delay: -5s; }
.ambient span:nth-child(3) { bottom: -250px; left: 30%; width: 520px; height: 520px; background: #357b93; animation-delay: -10s; }
.wrap { position: relative; z-index: 1; width: min(1240px, calc(100% - 64px)); margin: 0 auto; padding: 30px 0 42px; }

/* header */
.top { display: flex; align-items: center; justify-content: space-between; gap: 24px; margin-bottom: 30px; padding-bottom: 20px; border-bottom: 1px solid rgba(255,255,255,.06); }
.brand { display: flex; align-items: center; gap: 14px; }
.logo { display: grid; place-items: center; flex: none; width: 48px; height: 48px; border-radius: 15px; background: linear-gradient(145deg, #e8ffa4, #b5df5c); box-shadow: 0 10px 28px rgba(181,223,92,.18); }
.logo img { display: block; width: 100%; height: 100%; object-fit: cover; border-radius: inherit; }
.brand h1 { margin: 0 0 3px; font-size: 20px; font-weight: 700; letter-spacing: -.5px; }
.sub { margin: 0; font-size: 10px; letter-spacing: 1.4px; font-weight: 600; background: linear-gradient(90deg, #ff8ec7, #c39cff 50%, #68c7ff); -webkit-background-clip: text; background-clip: text; -webkit-text-fill-color: transparent; color: #c39cff; }
.top-nav { display: flex; align-items: center; gap: 22px; color: var(--muted); font-size: 12px; }
.top-nav a { text-decoration: none; transition: color .2s; }
.top-nav a:hover, .top-nav a.is-active { color: var(--accent); }
.nav-status { display: inline-flex; align-items: center; gap: 7px; padding: 7px 11px; border: 1px solid var(--line); border-radius: 999px; background: rgba(255,255,255,.02); font-size: 10px; letter-spacing: 1px; }
.nav-status i { width: 6px; height: 6px; border-radius: 50%; background: var(--accent); box-shadow: 0 0 10px rgba(217,245,122,.6); animation: pulse 2.4s infinite; }

/* hero */
.hero { position: relative; isolation: isolate; display: grid; grid-template-columns: minmax(0,1.02fr) minmax(320px,.98fr); align-items: center; gap: 34px; min-height: 288px; padding: 40px 44px; overflow: hidden; border: 1px solid var(--line); border-radius: 30px; background: radial-gradient(circle at 78% 18%, rgba(169,156,255,.14), transparent 32%), radial-gradient(circle at 8% 96%, rgba(217,245,122,.09), transparent 38%), linear-gradient(135deg, rgba(255,255,255,.045), rgba(255,255,255,.012)); box-shadow: var(--shadow), inset 0 1px 0 rgba(255,255,255,.035); animation: enter .65s ease backwards; }
.hero::before { content: ""; position: absolute; z-index: -1; inset: 0; background-image: linear-gradient(rgba(255,255,255,.025) 1px, transparent 1px), linear-gradient(90deg, rgba(255,255,255,.025) 1px, transparent 1px); background-size: 42px 42px; -webkit-mask-image: linear-gradient(110deg, #000, transparent 67%); mask-image: linear-gradient(110deg, #000, transparent 67%); }
.hero::after { content: "RANDOM"; position: absolute; z-index: -1; bottom: -52px; left: 28px; color: rgba(255,255,255,.022); font-size: 158px; font-weight: 800; line-height: 1; letter-spacing: -9px; pointer-events: none; }
.hero-content { position: relative; z-index: 2; min-width: 0; }
.eyebrow { display: flex; align-items: center; gap: 8px; color: var(--muted); font-size: 10px; font-weight: 600; letter-spacing: 1.8px; }
.eyebrow i { width: 5px; height: 5px; border-radius: 50%; background: var(--accent); box-shadow: 0 0 10px rgba(217,245,122,.45); }
.eyebrow::after { content: ""; width: 32px; height: 1px; background: linear-gradient(90deg, rgba(217,245,122,.35), transparent); }
.hero h2 { margin: 16px 0 14px; font-family: "Noto Serif SC", "Songti SC", Georgia, serif; font-size: clamp(28px, 3vw, 40px); font-weight: 600; line-height: 1.32; letter-spacing: -1px; }
.hero h2 span { color: var(--accent); }
.hero-visual { position: relative; min-height: 190px; transform: translate3d(var(--move-x,0), var(--move-y,0), 0); transition: transform .35s ease-out; animation: reveal .8s .12s ease backwards; }
.hero-visual::before { content: ""; position: absolute; top: 20px; right: 10%; left: 12%; height: 150px; border: 1px dashed rgba(216,255,112,.16); border-radius: 50%; transform: rotate(-8deg); pointer-events: none; }
.hero-visual::after { content: ""; position: absolute; z-index: 8; top: 5px; right: 5px; width: 6px; height: 6px; border-radius: 50%; background: var(--accent); box-shadow: 0 0 14px rgba(216,255,112,.7); pointer-events: none; }
.hero-shot { position: absolute; margin: 0; overflow: hidden; border: 1px solid rgba(255,255,255,.22); border-radius: 16px; background: #1a1c22; box-shadow: 0 16px 38px rgba(0,0,0,.36); transition: transform .35s cubic-bezier(.2,.7,.2,1), border-color .3s, box-shadow .35s; }
.shot-1 { z-index: 1; top: 28px; left: 2%; width: 52%; height: 112px; transform: rotate(-10deg); }
.shot-2 { z-index: 3; top: 4px; left: 26%; width: 56%; height: 142px; transform: rotate(2deg); }
.shot-3 { z-index: 2; top: 24px; right: 1%; width: 50%; height: 116px; transform: rotate(11deg); }
.hero-count-1 .shot-1 { top: 12px; left: 14%; width: 72%; height: 150px; transform: rotate(-3deg); }
.hero-count-2 .shot-1 { top: 20px; left: 3%; width: 58%; height: 128px; transform: rotate(-8deg); }
.hero-count-2 .shot-2 { top: 8px; right: 3%; left: auto; width: 58%; height: 138px; transform: rotate(7deg); }
.hero-visual .hero-shot:hover { z-index: 10; transform: translateY(-7px) rotate(0) scale(1.08); border-color: rgba(216,255,112,.5); box-shadow: 0 20px 45px rgba(0,0,0,.45); }
.hero-shot img { display: block; width: 100%; height: 100%; object-fit: cover; filter: saturate(.88) brightness(.88); transition: filter .35s, transform .6s cubic-bezier(.2,.7,.2,1); }
.hero-shot:hover img { filter: saturate(1.08) brightness(1); transform: scale(1.045); }
.hero-shot figcaption { position: absolute; z-index: 3; right: 8px; bottom: 8px; left: 8px; display: flex; align-items: center; gap: 6px; overflow: hidden; padding: 5px 8px; border-radius: 8px; background: rgba(10,12,15,.6); color: #e8eae4; font-size: 10px; white-space: nowrap; text-overflow: ellipsis; backdrop-filter: blur(8px); opacity: 0; transform: translateY(5px); transition: opacity .25s, transform .25s; }
.hero-shot figcaption i { flex: none; width: 5px; height: 5px; border-radius: 50%; background: var(--accent); }
.hero-shot:hover figcaption { opacity: 1; transform: translateY(0); }
.random-seal { position: absolute; z-index: 12; bottom: 0; left: 50%; display: grid; place-items: center; width: 42px; height: 42px; border: 1px solid rgba(216,255,112,.35); border-radius: 50%; background: rgba(16,19,13,.92); box-shadow: 0 8px 24px rgba(0,0,0,.4); backdrop-filter: blur(12px); transform: translateX(-50%); }
.seal-text { display: none; }
.seal-center { width: 20px; height: 20px; color: var(--accent); }
.hero-placeholder { display: flex; align-items: center; justify-content: center; gap: 12px; min-height: 130px; padding: 15px; border: 1px dashed rgba(255,255,255,.12); border-radius: 18px; background: rgba(255,255,255,.018); color: var(--faint); font-size: 12px; }
.hero-placeholder svg { flex: none; width: 28px; height: 28px; color: var(--accent); opacity: .65; }

/* api entry */
.api-entry-row { display: grid; grid-template-columns: repeat(4, minmax(0,1fr)); gap: 14px; margin-top: 18px; }
.api-entry-card { position: relative; display: flex; align-items: center; justify-content: space-between; gap: 16px; min-height: 78px; padding: 15px 20px; overflow: hidden; border: 1px solid rgba(255,255,255,.09); border-radius: 20px; background: linear-gradient(135deg, rgba(255,255,255,.045), rgba(255,255,255,.012)); box-shadow: 0 14px 36px rgba(0,0,0,.16), inset 0 1px 0 rgba(255,255,255,.035); color: inherit; text-decoration: none; transition: transform .28s, border-color .28s, box-shadow .28s; animation: enter .6s .05s ease backwards; }
.api-entry-card:hover { transform: translateY(-3px); border-color: rgba(217,245,122,.28); box-shadow: 0 20px 44px rgba(0,0,0,.24); }
.api-entry-main { position: relative; z-index: 1; display: flex; align-items: center; gap: 14px; min-width: 0; }
.api-entry-icon { display: grid; place-items: center; flex: none; width: 44px; height: 44px; border: 1px solid rgba(217,245,122,.22); border-radius: 13px; background: rgba(217,245,122,.1); color: var(--accent); }
.api-entry-card[data-api-view="quote"] .api-entry-icon { border-color: rgba(169,156,255,.28); background: rgba(169,156,255,.1); color: var(--accent-2); }
.api-entry-card[data-api-view="video"] .api-entry-icon { border-color: rgba(104,199,255,.28); background: rgba(104,199,255,.1); color: var(--cyan); }
.api-entry-copy { min-width: 0; }
.api-entry-copy strong { display: block; margin-bottom: 4px; font-size: 15px; font-weight: 700; letter-spacing: -.2px; }
.api-entry-copy > span { display: block; color: var(--muted); font-size: 11px; line-height: 1.5; }
.api-entry-arrow { position: relative; z-index: 1; display: grid; place-items: center; flex: none; width: 30px; height: 30px; border-radius: 50%; background: rgba(255,255,255,.05); color: var(--muted); transition: transform .25s, color .25s, background .25s; }
.api-entry-card:hover .api-entry-arrow { transform: translateX(3px); color: var(--accent); background: rgba(217,245,122,.1); }
.api-entry-card.is-active { border-color: rgba(217,245,122,.42); background: linear-gradient(135deg, rgba(217,245,122,.1), rgba(217,245,122,.025)); box-shadow: 0 18px 40px rgba(0,0,0,.24), inset 0 1px 0 rgba(255,255,255,.06); }
.api-entry-card.is-active .api-entry-arrow { color: var(--accent); background: rgba(217,245,122,.12); }
.api-entry-card[data-api-view="quote"].is-active { border-color: rgba(169,156,255,.45); background: linear-gradient(135deg, rgba(169,156,255,.12), rgba(169,156,255,.03)); }
.api-entry-card[data-api-view="quote"].is-active .api-entry-arrow { color: var(--accent-2); background: rgba(169,156,255,.12); }
.api-entry-card[data-api-view="video"].is-active { border-color: rgba(104,199,255,.45); background: linear-gradient(135deg, rgba(104,199,255,.12), rgba(104,199,255,.03)); }
.api-entry-card[data-api-view="video"].is-active .api-entry-arrow { color: var(--cyan); background: rgba(104,199,255,.12); }
.api-entry-card[data-api-view="hoyo"] .api-entry-icon { border-color: rgba(169,156,255,.28); background: rgba(169,156,255,.1); color: var(--accent-2); }
.api-entry-card[data-api-view="hoyo"].is-active { border-color: rgba(169,156,255,.45); background: linear-gradient(135deg, rgba(169,156,255,.12), rgba(169,156,255,.03)); }
.api-entry-card[data-api-view="hoyo"].is-active .api-entry-arrow { color: var(--accent-2); background: rgba(169,156,255,.12); }
[data-api-view="image"] .random-quote, [data-api-view="image"] .video-only, [data-api-view="image"] .hoyo-only,
[data-api-view="video"] .random-quote, [data-api-view="video"] .image-only, [data-api-view="video"] .hoyo-only,
[data-api-view="quote"] .image-only, [data-api-view="quote"] .video-only, [data-api-view="quote"] .hoyo-only,
[data-api-view="hoyo"] .random-quote, [data-api-view="hoyo"] .image-only, [data-api-view="hoyo"] .video-only { display: none; }
[data-api-view="music"] .random-quote, [data-api-view="music"] .image-only, [data-api-view="music"] .video-only { display: none; }
[data-api-view="music"] .hoyo-only .card:not([data-game="music"]) { display: none; }
[data-api-view="music"] .hoyo-grid { grid-template-columns: 1fr; }

/* quote */
.random-quote { position: relative; display: grid; gap: 20px; margin-top: 22px; padding: 28px 30px; overflow: hidden; border: 1px solid rgba(255,255,255,.09); border-radius: 24px; background: radial-gradient(circle at 8% -20%, rgba(169,156,255,.14), transparent 42%), linear-gradient(135deg, rgba(255,255,255,.045), rgba(255,255,255,.012)); box-shadow: 0 18px 50px rgba(0,0,0,.2), inset 0 1px 0 rgba(255,255,255,.035); animation: enter .65s .08s ease backwards; }
.random-quote::before { content: "“"; position: absolute; top: -50px; left: 20px; color: rgba(217,245,122,.075); font-family: Georgia, serif; font-size: 150px; line-height: 1; pointer-events: none; }
.random-quote-main { position: relative; z-index: 1; min-width: 0; }
.random-quote-kicker { display: flex; align-items: center; gap: 10px; margin-bottom: 14px; color: var(--muted); font-size: 11px; font-weight: 600; letter-spacing: 1.4px; }
.random-quote-kicker i { width: 5px; height: 5px; border-radius: 50%; background: var(--accent-2); box-shadow: 0 0 10px rgba(169,156,255,.6); }
.random-quote-tag { padding: 3px 9px; border: 1px solid rgba(255,255,255,.09); border-radius: 999px; background: rgba(255,255,255,.03); color: var(--muted); font-family: ui-monospace, SFMono-Regular, Consolas, monospace; font-size: 10px; }
.quote-kind-switch { display: inline-flex; margin-left: auto; padding: 2px; border: 1px solid rgba(255,255,255,.1); border-radius: 999px; background: rgba(0,0,0,.2); }
.quote-kind-btn { padding: 4px 11px; border: 0; border-radius: 999px; background: transparent; color: var(--muted); font-size: 10px; font-weight: 600; letter-spacing: .4px; cursor: pointer; transition: background .2s, color .2s; }
.quote-kind-btn:hover { color: #f0f1ea; }
.quote-kind-btn.is-active { background: rgba(169,156,255,.2); color: var(--accent-2); }
.random-quote blockquote { margin: 0; max-width: 46em; color: #f0f1ea; font-family: "Noto Serif SC", "Songti SC", Georgia, serif; font-size: 23px; font-weight: 600; line-height: 1.75; letter-spacing: .2px; }
.random-quote-source { margin: 12px 0 0; color: var(--muted); font-size: 12px; text-align: right; }
.random-quote-api { position: relative; z-index: 1; display: grid; grid-template-columns: minmax(0,1fr) auto; align-items: center; gap: 10px 12px; padding-top: 18px; border-top: 1px solid rgba(255,255,255,.08); }
.random-quote-api-label { grid-column: 1 / -1; display: flex; align-items: center; justify-content: space-between; color: var(--muted); font-size: 11px; letter-spacing: 1px; }
.random-quote-api-label small { color: var(--faint); font-size: 10px; }
.random-quote-api .url-row { grid-column: 1; }
.random-quote-actions { grid-column: 2; display: flex; gap: 8px; }
.url-row { display: flex; align-items: center; min-width: 0; overflow: hidden; border: 1px solid rgba(255,255,255,.09); border-radius: 11px; background: #0d0f13; transition: border-color .2s, box-shadow .2s; }
.url-row:focus-within { border-color: rgba(217,245,122,.3); box-shadow: 0 0 0 3px rgba(217,245,122,.045); }
.link-icon { flex: none; margin-left: 11px; color: var(--faint); }
.url-row input { width: 100%; min-width: 0; padding: 11px 7px; border: 0; outline: 0; background: transparent; color: var(--muted); font-family: ui-monospace, SFMono-Regular, Consolas, monospace; font-size: 11px; text-overflow: ellipsis; }
.copy { flex: none; margin-right: 4px; padding: 7px 10px; border: 0; border-radius: 8px; background: transparent; color: var(--accent); cursor: pointer; font-size: 11px; font-weight: 600; white-space: nowrap; transition: background .2s, color .2s; }
.copy:hover, .copy.copied { background: rgba(217,245,122,.12); color: #e6ffa5; }
.open { display: flex; align-items: center; justify-content: center; gap: 8px; padding: 11px 14px; border-radius: 10px; background: var(--accent); color: #191c10; text-decoration: none; font-size: 11px; font-weight: 700; box-shadow: 0 7px 20px rgba(177,215,83,.055); transition: background .2s, transform .2s, box-shadow .2s; }
.open svg { transition: transform .25s; }
.open:hover { background: #e5ffa0; transform: translateY(-2px); box-shadow: 0 10px 26px rgba(177,215,83,.12); }
.open:hover svg { transform: rotate(90deg); }
.random-quote-actions .open, .quote-refresh { flex: none; justify-content: center; min-width: 108px; min-height: 36px; padding: 7px 14px; font-size: 11px; }
.quote-refresh { display: flex; align-items: center; gap: 7px; border: 1px solid rgba(217,245,122,.26); border-radius: 10px; background: linear-gradient(135deg, rgba(217,245,122,.11), rgba(217,245,122,.035)); color: var(--accent); cursor: pointer; font-weight: 700; transition: transform .22s, border-color .22s, background .22s; }
.quote-refresh:hover { transform: translateY(-1px); border-color: rgba(217,245,122,.52); background: linear-gradient(135deg, rgba(217,245,122,.17), rgba(217,245,122,.06)); }
.quote-refresh:disabled { opacity: .6; cursor: default; transform: none; }
.quote-refresh[data-loading="1"] svg { animation: spin .8s linear infinite; }
.quote-help { grid-column: 1 / -1; margin-top: 2px; padding-top: 12px; border-top: 1px dashed rgba(255,255,255,.09); }
.quote-help summary { display: inline-flex; align-items: center; gap: 7px; color: var(--muted); cursor: pointer; font-size: 11px; list-style: none; transition: color .2s; }
.quote-help summary:hover { color: var(--accent); }
.quote-help summary::-webkit-details-marker { display: none; }
.quote-help summary::before { content: "+"; color: var(--accent); font-family: ui-monospace, monospace; }
.quote-help[open] summary::before { content: "−"; }
.quote-help-body { display: grid; gap: 10px; margin-top: 12px; color: var(--muted); font-size: 11.5px; line-height: 1.8; }
.quote-help-body p { margin: 0; }
.quote-help-url { display: flex; align-items: flex-start; gap: 8px; }
.quote-help-url code.break { flex: 1; min-width: 0; }
.quote-help-body ul { display: grid; gap: 4px; margin: 0; padding-left: 16px; }
.quote-help-body li::marker { color: rgba(217,245,122,.55); }
.quote-help-body code { display: inline-block; margin: 0 3px; padding: 1px 6px; border: 1px solid rgba(255,255,255,.09); border-radius: 6px; background: rgba(255,255,255,.04); color: #c9ced6; font-family: ui-monospace, SFMono-Regular, Consolas, monospace; font-size: 10px; white-space: nowrap; }
.quote-help-body code.break { display: block; margin: 0; padding: 7px 9px; white-space: normal; word-break: break-all; }
.quote-help .method { display: inline-block; margin-right: 8px; padding: 2px 6px; border: 1px solid rgba(217,245,122,.26); border-radius: 6px; background: rgba(217,245,122,.08); color: var(--accent); font-family: ui-monospace, monospace; font-size: 10px; }

/* hoyo wiki panels */
.hoyo-panel { position: relative; display: grid; gap: 20px; margin-top: 22px; padding: 28px 30px; overflow: hidden; border: 1px solid rgba(255,255,255,.09); border-radius: 24px; background: radial-gradient(circle at 8% -20%, rgba(169,156,255,.16), transparent 42%), linear-gradient(135deg, rgba(255,255,255,.045), rgba(255,255,255,.012)); box-shadow: 0 18px 50px rgba(0,0,0,.2), inset 0 1px 0 rgba(255,255,255,.035); animation: enter .65s .08s ease backwards; }
.hoyo-panel-head { position: relative; z-index: 1; display: flex; align-items: center; gap: 16px; }
.hoyo-panel-icon { display: grid; place-items: center; flex: none; width: 52px; height: 52px; border: 1px solid rgba(169,156,255,.3); border-radius: 16px; background: rgba(169,156,255,.1); color: var(--accent-2); }
.hoyo-panel-kicker { color: var(--muted); font-size: 11px; font-weight: 600; letter-spacing: 1.4px; }
.hoyo-panel h2 { margin: 6px 0 4px; color: #f0f1ea; font-size: 24px; font-weight: 650; letter-spacing: -.5px; }
.hoyo-panel .random-quote-api-label small { color: var(--faint); }
.hoyo-grid { grid-template-columns: repeat(2, minmax(0,1fr)); gap: 18px; }
.music-player { display: grid; gap: 10px; padding: 12px; border: 1px solid rgba(255,158,196,.14); border-radius: 14px; background: rgba(255,158,196,.04); }
.music-player-main { display: flex; align-items: center; gap: 10px; min-width: 0; }
.music-cover { flex: none; width: 44px; height: 44px; border-radius: 10px; background: #1b1d24; object-fit: cover; }
.music-meta { min-width: 0; }
.music-meta strong { display: block; overflow: hidden; color: #eff0eb; font-size: 12px; text-overflow: ellipsis; white-space: nowrap; }
.music-meta span { display: block; overflow: hidden; color: var(--muted); font-size: 10px; text-overflow: ellipsis; white-space: nowrap; }
.music-player audio { width: 100%; height: 32px; }
.music-official { color: var(--accent); font-size: 10px; text-decoration: none; }
.music-official:hover { text-decoration: underline; }
.api-query-form { display: flex; flex-wrap: wrap; gap: 8px; min-width: 0; }
.random-actions .api-query-form { flex: 1; }
.api-query-input { flex: 1 1 120px; min-width: 0; padding: 9px 10px; border: 1px solid rgba(255,255,255,.1); border-radius: 10px; outline: 0; background: #0d0f13; color: #e8eae4; font-size: 11px; }
.api-query-input:focus { border-color: rgba(217,245,122,.35); box-shadow: 0 0 0 3px rgba(217,245,122,.05); }
.api-query-select { flex: none; padding: 9px 8px; border: 1px solid rgba(255,255,255,.1); border-radius: 10px; outline: 0; background: #0d0f13; color: #e8eae4; font-size: 11px; }
.api-query-select:focus { border-color: rgba(217,245,122,.35); box-shadow: 0 0 0 3px rgba(217,245,122,.05); }
.api-query-submit { flex: none; padding: 8px 12px; border: 1px solid rgba(217,245,122,.26); border-radius: 10px; background: linear-gradient(135deg, rgba(217,245,122,.11), rgba(217,245,122,.035)); color: var(--accent); cursor: pointer; font-size: 11px; font-weight: 700; }
.api-query-submit:hover { border-color: rgba(217,245,122,.52); background: linear-gradient(135deg, rgba(217,245,122,.17), rgba(217,245,122,.06)); }
.api-result { flex-basis: 100%; max-height: 280px; margin: 0; overflow: auto; padding: 12px; border: 1px solid rgba(255,255,255,.09); border-radius: 12px; background: #0d0f13; color: #c9ced6; font: 10px/1.65 ui-monospace, SFMono-Regular, Consolas, monospace; white-space: pre-wrap; word-break: break-word; }

/* feature api cards */
.hoyo-panel-head::after { content: ""; flex: 1; align-self: center; height: 1px; background: linear-gradient(90deg, rgba(169,156,255,.35), transparent); }
.hoyo-panel .hoyo-panel-head .hoyo-panel-kicker { display: flex; align-items: center; gap: 8px; }
.hoyo-panel-kicker::before { content: ""; flex: none; width: 5px; height: 5px; border-radius: 50%; background: var(--accent-2); box-shadow: 0 0 9px rgba(169,156,255,.7); }
.hoyo-panel .hoyo-panel-head h2 { background: linear-gradient(100deg, #f4f5ef, #d9ccff); -webkit-background-clip: text; background-clip: text; color: transparent; }
.hoyo-grid .card[data-game] { --game: #d9f57a; --game-rgb: 217,245,122; border-color: rgba(var(--game-rgb),.16); background: radial-gradient(circle at 100% 0, rgba(var(--game-rgb),.09), transparent 48%), linear-gradient(160deg, rgba(24,26,33,.97), rgba(13,15,20,.97)); }
.hoyo-grid .card[data-game="hsr"] { --game: #7cc4ff; --game-rgb: 124,196,255; }
.hoyo-grid .card[data-game="genshin"] { --game: #f3c86b; --game-rgb: 243,200,107; }
.hoyo-grid .card[data-game="music"] { --game: #ff9ec4; --game-rgb: 255,158,196; }
.hoyo-grid .card[data-game="beian"] { --game: #6fd6b5; --game-rgb: 111,214,181; }
.hoyo-grid .card[data-game="wzry"] { --game: #ffab70; --game-rgb: 255,171,112; }
.hoyo-grid .card::before { background: radial-gradient(420px circle at var(--mouse-x, 50%) var(--mouse-y, 50%), rgba(var(--game-rgb),.1), transparent 42%); }
.hoyo-grid .card::after { background: linear-gradient(90deg, transparent, var(--game), transparent); }
.hoyo-grid .card:hover { border-color: rgba(var(--game-rgb),.34); box-shadow: 0 26px 60px rgba(0,0,0,.36), 0 0 0 1px rgba(var(--game-rgb),.06); }
.hoyo-grid .body { padding: 22px; }
.hoyo-grid .heading { display: grid; grid-template-columns: 44px minmax(0,1fr) auto; align-items: center; gap: 12px; }
.hoyo-grid .heading > div { grid-column: 2; }
.game-icon { display: grid; place-items: center; width: 44px; height: 44px; border: 1px solid rgba(var(--game-rgb),.3); border-radius: 14px; background: linear-gradient(135deg, rgba(var(--game-rgb),.2), rgba(var(--game-rgb),.045)); box-shadow: inset 0 1px 0 rgba(255,255,255,.09), 0 8px 18px rgba(0,0,0,.18); color: var(--game); }
.game-icon svg { width: 23px; height: 23px; }
.hoyo-grid .heading h2 { font-size: 19px; font-weight: 700; }
.hoyo-grid .gid::before { color: var(--game); opacity: .75; }
.hoyo-grid .count { grid-column: 3; padding: 6px 10px; border-color: rgba(var(--game-rgb),.24); background: rgba(var(--game-rgb),.1); color: var(--game); font-family: ui-monospace, SFMono-Regular, Consolas, monospace; font-size: 10px; letter-spacing: .8px; }
.hoyo-grid .random { gap: 11px; margin-top: 16px; padding: 14px; border: 1px solid rgba(255,255,255,.07); border-radius: 15px; background: linear-gradient(160deg, rgba(255,255,255,.028), rgba(255,255,255,.008)); }
.hoyo-grid .random-head { justify-content: flex-start; gap: 8px; padding-bottom: 10px; border-bottom: 1px dashed rgba(255,255,255,.09); font-weight: 600; letter-spacing: .3px; }
.hoyo-grid .random-head::before { content: ""; flex: none; width: 6px; height: 6px; border-radius: 50%; background: var(--game); box-shadow: 0 0 9px rgba(var(--game-rgb),.7); }
.hoyo-grid .random-head small { margin-left: auto; }
.hoyo-grid .device-params { padding: 8px 10px; border: 1px solid rgba(var(--game-rgb),.1); border-left: 2px solid rgba(var(--game-rgb),.45); border-radius: 8px; background: rgba(var(--game-rgb),.045); }
.hoyo-grid .device-params code { border-color: rgba(var(--game-rgb),.18); background: rgba(var(--game-rgb),.09); color: #dfe3ea; }
.hoyo-grid .url-row:focus-within { border-color: rgba(var(--game-rgb),.38); box-shadow: 0 0 0 3px rgba(var(--game-rgb),.06); }
.hoyo-grid .link-icon { color: rgba(var(--game-rgb),.7); }
.hoyo-grid .copy:hover, .hoyo-grid .copy.copied { background: rgba(var(--game-rgb),.13); color: var(--game); }
.hoyo-grid .shuffle-card { border-color: rgba(var(--game-rgb),.3); background: linear-gradient(135deg, rgba(var(--game-rgb),.14), rgba(var(--game-rgb),.04)); color: var(--game); }
.hoyo-grid .shuffle-card::before { background: radial-gradient(120px circle at 22% -10%, rgba(var(--game-rgb),.2), transparent 62%); }
.hoyo-grid .shuffle-card:hover { border-color: rgba(var(--game-rgb),.55); background: linear-gradient(135deg, rgba(var(--game-rgb),.2), rgba(var(--game-rgb),.07)); }
.hoyo-grid .shuffle-card svg { background: rgba(var(--game-rgb),.12); color: var(--game); }
.hoyo-grid .api-query-input:focus, .hoyo-grid .api-query-select:focus { border-color: rgba(var(--game-rgb),.4); box-shadow: 0 0 0 3px rgba(var(--game-rgb),.06); }
.hoyo-grid .api-query-submit { border-color: rgba(var(--game-rgb),.3); background: linear-gradient(135deg, rgba(var(--game-rgb),.14), rgba(var(--game-rgb),.04)); color: var(--game); }
.hoyo-grid .api-query-submit:hover { border-color: rgba(var(--game-rgb),.6); background: linear-gradient(135deg, rgba(var(--game-rgb),.22), rgba(var(--game-rgb),.08)); }
.hoyo-grid .api-result { border-color: rgba(var(--game-rgb),.16); border-left: 2px solid rgba(var(--game-rgb),.45); }
.hoyo-grid .music-player { border-color: rgba(var(--game-rgb),.16); background: rgba(var(--game-rgb),.05); }
.hoyo-grid .music-official { color: var(--game); }

/* collection */
.collection { display: flex; align-items: flex-end; justify-content: space-between; gap: 24px; margin: 64px 2px 26px; scroll-margin-top: 24px; }
.section-kicker { display: flex; align-items: center; gap: 10px; color: var(--muted); font-size: 10px; font-weight: 600; letter-spacing: 2px; }
.section-kicker::after { content: ""; width: 48px; height: 1px; background: linear-gradient(90deg, rgba(217,245,122,.5), transparent); }
.collection h2 { margin: 0 0 9px; font-family: "Noto Serif SC", "Songti SC", Georgia, serif; font-size: 34px; font-weight: 600; letter-spacing: -1.2px; }
.collection h2 sup { position: relative; top: -8px; margin-left: 8px; color: var(--accent); font-family: ui-monospace, monospace; font-size: 12px; font-weight: 500; letter-spacing: 0; }
.collection p { margin: 0; color: var(--muted); font-size: 12px; line-height: 1.7; }
.collection-badge { display: flex; align-items: center; gap: 8px; margin-bottom: 4px; padding: 8px 12px; border: 1px solid var(--line); border-radius: 999px; background: rgba(255,255,255,.025); color: var(--muted); font-size: 11px; white-space: nowrap; }
.collection-badge i { width: 5px; height: 5px; border-radius: 50%; background: var(--accent); box-shadow: 0 0 9px rgba(216,255,112,.4); }
.groups { display: grid; grid-template-columns: repeat(3, minmax(0,1fr)); gap: 26px; }
.card { position: relative; min-width: 0; overflow: hidden; border: 1px solid rgba(255,255,255,.085); border-radius: 22px; background: linear-gradient(160deg, rgba(22,24,30,.96), rgba(14,16,21,.96)); box-shadow: 0 14px 45px rgba(0,0,0,.17), inset 0 1px 0 rgba(255,255,255,.025); transition: transform .35s cubic-bezier(.2,.7,.2,1), box-shadow .35s, border-color .35s; animation: enter .6s var(--delay, 0ms) ease backwards; }
.card::before { content: ""; position: absolute; z-index: 3; inset: 0; background: radial-gradient(420px circle at var(--mouse-x, 50%) var(--mouse-y, 50%), rgba(216,255,112,.075), transparent 42%); opacity: 0; transition: opacity .35s; pointer-events: none; }
.card::after { content: ""; position: absolute; z-index: 4; top: 0; right: 35%; left: 35%; height: 1px; background: linear-gradient(90deg, transparent, var(--accent), transparent); opacity: 0; transition: left .4s, right .4s, opacity .4s; pointer-events: none; }
.card:hover { transform: translateY(-8px); border-color: rgba(217,245,122,.22); box-shadow: 0 28px 65px rgba(0,0,0,.34); }
.card:hover::before { opacity: 1; }
.card:hover::after { right: 0; left: 0; opacity: .65; }
.card-index { position: absolute; z-index: 3; top: 12px; right: 12px; display: grid; place-items: center; min-width: 30px; height: 24px; padding: 0 7px; border: 1px solid rgba(255,255,255,.16); border-radius: 8px; background: rgba(10,12,15,.5); color: #dfe2da; font-family: ui-monospace, monospace; font-size: 10px; backdrop-filter: blur(10px); pointer-events: none; }
.preview { position: relative; aspect-ratio: 16 / 11; overflow: hidden; background: #1b1d24; }
.preview > a { display: block; width: 100%; height: 100%; }
.preview > a::after { content: ""; position: absolute; inset: 32% 0 0; background: linear-gradient(transparent, rgba(8,9,12,.68)); opacity: .65; transition: opacity .3s; pointer-events: none; }
.preview img { display: block; width: 100%; height: 100%; object-fit: cover; filter: saturate(.86) brightness(.88); transition: transform .65s cubic-bezier(.2,.7,.2,1), opacity .25s, filter .35s; }
.preview a:hover img { transform: scale(1.065); filter: saturate(1.06) brightness(1); }
.preview a:hover::after { opacity: 1; }
.preview a.loading img { opacity: .45; filter: saturate(.4) brightness(.65); }
.preview-label { position: absolute; z-index: 2; top: 12px; left: 12px; display: flex; align-items: center; gap: 7px; padding: 6px 9px; border: 1px solid rgba(255,255,255,.16); border-radius: 999px; background: rgba(10,12,15,.45); color: rgba(255,255,255,.9); font-size: 10px; letter-spacing: .6px; backdrop-filter: blur(12px); pointer-events: none; }
.preview-label i { width: 5px; height: 5px; border-radius: 50%; background: var(--accent); }
.shuffle-hint { position: absolute; z-index: 2; right: 14px; bottom: 14px; display: flex; align-items: center; gap: 7px; padding: 7px 10px; border-radius: 9px; background: var(--accent); color: #1a1d10; font-size: 11px; font-weight: 650; opacity: 0; transform: translateY(7px); transition: opacity .25s, transform .25s; pointer-events: none; }
.preview a:hover .shuffle-hint, .preview a.loading .shuffle-hint { opacity: 1; transform: translateY(0); }
.preview a.loading .shuffle-hint svg { animation: spin .8s linear infinite; }
.blank { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 13px; height: 100%; background: radial-gradient(circle at 50% 30%, rgba(216,255,112,.045), transparent 45%), #15171c; color: var(--faint); font-size: 12px; }
.blank-icon { display: grid; place-items: center; width: 50px; height: 50px; border: 1px solid var(--line); border-radius: 16px; background: rgba(255,255,255,.025); color: #7e8490; }
.body { position: relative; padding: 20px; }
.heading { display: flex; align-items: flex-start; justify-content: space-between; gap: 14px; }
.heading h2 { margin: 0 0 7px; overflow: hidden; color: #eff0eb; font-size: 18px; font-weight: 650; letter-spacing: -.35px; text-overflow: ellipsis; white-space: nowrap; }
.heading > div { min-width: 0; }
.gid { overflow: hidden; color: var(--faint); font-family: ui-monospace, monospace; font-size: 10px; text-overflow: ellipsis; white-space: nowrap; }
.gid::before { content: "# "; color: var(--muted); }
.count { flex: none; padding: 5px 9px; border: 1px solid rgba(216,255,112,.13); border-radius: 8px; background: rgba(216,255,112,.065); color: var(--accent); font-size: 11px; font-weight: 600; white-space: nowrap; }
.random { display: grid; gap: 10px; margin-top: 18px; }
.random-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 1px; color: var(--muted); font-size: 10px; }
.random-head small { color: var(--faint); font-size: 9px; letter-spacing: 1px; text-align: right; }
.device-params { margin: 0; color: var(--faint); font-size: 10.5px; line-height: 1.75; }
.device-params code { padding: 1px 5px; border: 1px solid rgba(255,255,255,.09); border-radius: 5px; background: rgba(255,255,255,.04); color: #c9ced6; font-family: ui-monospace, SFMono-Regular, Consolas, monospace; font-size: 10px; }
.random-actions { display: flex; flex-wrap: wrap; gap: 8px; }
.random-actions .open, .shuffle-card { position: relative; flex: 1; display: flex; align-items: center; justify-content: center; gap: 7px; min-height: 38px; padding: 8px 12px; border-radius: 10px; font-size: 11px; font-weight: 700; letter-spacing: .2px; overflow: hidden; transition: transform .22s cubic-bezier(.2,.7,.2,1), box-shadow .22s, background .22s, border-color .22s; }
.shuffle-card { border: 1px solid rgba(217,245,122,.26); background: linear-gradient(135deg, rgba(217,245,122,.11), rgba(217,245,122,.035)); color: var(--accent); box-shadow: inset 0 1px 0 rgba(255,255,255,.05), 0 6px 14px rgba(0,0,0,.16); cursor: pointer; }
.shuffle-card::before { content: ""; position: absolute; inset: 0; background: radial-gradient(120px circle at 22% -10%, rgba(217,245,122,.16), transparent 62%); opacity: 0; transition: opacity .25s; pointer-events: none; }
.shuffle-card:hover { transform: translateY(-1px); border-color: rgba(217,245,122,.52); background: linear-gradient(135deg, rgba(217,245,122,.17), rgba(217,245,122,.06)); box-shadow: inset 0 1px 0 rgba(255,255,255,.09), 0 10px 20px rgba(0,0,0,.26); }
.shuffle-card:hover::before { opacity: 1; }
.random-actions .open { border: 1px solid rgba(255,255,255,.2); background: linear-gradient(135deg, #ecffb0, #c9ee66); color: #1a1e10; }
.random-actions .open::after { content: ""; position: absolute; top: 0; left: -60%; width: 40%; height: 100%; background: linear-gradient(90deg, transparent, rgba(255,255,255,.35), transparent); transform: skewX(-22deg); transition: left .55s ease; pointer-events: none; }
.random-actions .open:hover { transform: translateY(-1px); background: linear-gradient(135deg, #f4ffc8, #d6f57e); box-shadow: inset 0 1px 0 rgba(255,255,255,.65), 0 12px 24px rgba(181,223,92,.26); }
.random-actions .open:hover::after { left: 130%; }
.random-actions .open svg, .shuffle-card svg { position: relative; z-index: 1; box-sizing: content-box; padding: 3px; border-radius: 6px; transition: transform .35s cubic-bezier(.2,.7,.2,1); }
.random-actions .open svg { background: rgba(26,30,16,.12); color: #1a1e10; }
.shuffle-card svg { background: rgba(217,245,122,.1); color: var(--accent); }
.random-actions .open:hover svg { transform: translateX(2px); }
.shuffle-card:hover svg { transform: rotate(180deg); }
.shuffle-card:disabled { opacity: .6; cursor: default; transform: none; }
.shuffle-card[data-loading="1"] svg { animation: spin .8s linear infinite; }
.random-actions .open:active, .shuffle-card:active { transform: translateY(0) scale(.985); }

/* video */
.video-preview { aspect-ratio: 16 / 10; background: #08090c; }
.video-preview video { display: block; width: 100%; height: 100%; object-fit: contain; background: #08090c; cursor: pointer; }
.video-preview.is-loading video { opacity: .45; }
.video-play-hint { position: absolute; z-index: 2; top: 50%; left: 50%; display: flex; align-items: center; gap: 9px; padding: 11px 15px; border: 1px solid rgba(255,255,255,.18); border-radius: 999px; background: rgba(8,10,14,.66); color: #f3f5f7; font-size: 11px; font-weight: 600; white-space: nowrap; backdrop-filter: blur(12px); transform: translate(-50%,-50%); transition: opacity .25s, visibility .25s; pointer-events: none; }
.video-play-hint svg { flex: none; width: 16px; height: 16px; color: var(--accent); }
.video-preview.is-playing .video-play-hint, .video-preview.is-loading .video-play-hint { visibility: hidden; opacity: 0; }
.video-preview.has-error .video-play-hint { visibility: visible; opacity: 1; }
.video-preview.has-error .video-play-hint svg { display: none; }
.video-duration { position: absolute; z-index: 2; right: 12px; bottom: 52px; padding: 4px 7px; border: 1px solid rgba(255,255,255,.12); border-radius: 7px; background: rgba(8,10,14,.72); color: #dfe5ec; font-family: ui-monospace, monospace; font-size: 10px; pointer-events: none; }
.video-shuffle.loading { opacity: .6; }

/* states */
.empty, .error { margin-top: 32px; padding: 70px 24px; border: 1px solid var(--line); border-radius: 24px; background: linear-gradient(160deg, rgba(22,24,30,.92), rgba(14,16,21,.92)); box-shadow: var(--shadow); text-align: center; color: var(--muted); font-size: 13px; line-height: 1.8; }
.empty h2 { margin: 0 0 10px; font-size: 20px; }
.empty a { color: var(--accent); }

/* footer */
.footer { display: flex; align-items: center; justify-content: space-between; gap: 20px; margin-top: 52px; padding: 23px 2px 0; border-top: 1px solid rgba(255,255,255,.065); color: var(--faint); font-size: 11px; }
.footer-brand { display: flex; align-items: center; gap: 8px; color: var(--muted); font-weight: 600; }
.footer-brand svg { color: var(--accent); }

/* motion */
@keyframes enter { from { opacity: 0; transform: translateY(18px); } to { opacity: 1; transform: translateY(0); } }
@keyframes reveal { from { opacity: 0; filter: blur(8px); } to { opacity: 1; filter: blur(0); } }
@keyframes spin { to { transform: rotate(360deg); } }
@keyframes pulse { 50% { opacity: .55; box-shadow: 0 0 0 8px rgba(216,255,112,0), 0 0 20px rgba(216,255,112,.5); } }
@keyframes drift { to { transform: translate3d(55px,35px,0) scale(1.12); } }

/* mobile-only controls (shown inside the small-screen media query) */
.mobile-tabbar, .to-top { display: none; }

/* responsive */
@media (max-width: 1080px) {
  .hero { grid-template-columns: minmax(0,1fr) 280px; gap: 24px; padding: 32px; }
  .hero h2 { font-size: 32px; }
  .hero-visual { min-height: 170px; }
  .groups { grid-template-columns: repeat(2, minmax(0,1fr)); }
  .api-entry-row { grid-template-columns: repeat(3, minmax(0,1fr)); }
}
@media (max-width: 850px) {
  .top-nav { gap: 14px; }
  .nav-status { display: none; }
  .hero { grid-template-columns: minmax(0,1fr) 220px; gap: 18px; padding: 28px; }
  .hero h2 { font-size: 28px; }
  .hero-visual { min-height: 150px; }
  .shot-1 { top: 22px; left: 0; width: 56%; height: 96px; }
  .shot-2 { top: 4px; left: 24%; width: 58%; height: 122px; }
  .shot-3 { top: 20px; right: 0; width: 52%; height: 100px; }
  .collection { margin-top: 48px; }
  .api-entry-row { grid-template-columns: repeat(2, minmax(0,1fr)); }
  .random-quote { gap: 18px; padding: 24px; }
  .random-quote-api { grid-template-columns: minmax(0,1fr); }
  .random-quote-api .url-row, .random-quote-actions { grid-column: 1; }
  .random-quote-actions .open, .quote-refresh { flex: 1; min-width: 0; }
}
/* ===== mobile: app-like experience ===== */
@media (max-width: 640px) {
  :root {
    --bg: #07080c;
    --line: rgba(255,255,255,.09);
    --safe-bottom: env(safe-area-inset-bottom, 0px);
  }
  html { scroll-padding-top: 76px; }
  body {
    overflow-x: clip;
    padding-bottom: calc(78px + var(--safe-bottom));
    background:
      radial-gradient(120% 58% at 10% -8%, rgba(217,245,122,.14), transparent 58%),
      radial-gradient(120% 55% at 100% 2%, rgba(169,156,255,.16), transparent 60%),
      radial-gradient(100% 46% at 50% 104%, rgba(104,199,255,.07), transparent 62%),
      var(--bg);
  }
  .ambient span { filter: blur(80px); opacity: .13; }
  .ambient span:nth-child(1) { top: -120px; left: -90px; width: 320px; height: 320px; }
  .ambient span:nth-child(2) { top: 28%; right: -150px; width: 360px; height: 360px; }
  .ambient span:nth-child(3) { bottom: -180px; left: 12%; width: 340px; height: 340px; }
  .wrap { width: calc(100% - 24px); padding: 12px 0 32px; }
  #groups, #video-groups, #random-quote, #hoyo-api, #music-api { scroll-margin-top: 76px; }

  /* sticky glass header */
  .top {
    position: sticky; top: 0; z-index: 40;
    align-items: center; margin: 0 -12px 14px; padding: 10px 14px;
    border-bottom: 1px solid rgba(255,255,255,.07);
    background: rgba(9,10,14,.74);
    backdrop-filter: blur(18px) saturate(150%);
    -webkit-backdrop-filter: blur(18px) saturate(150%);
  }
  .brand { gap: 10px; }
  .logo { width: 38px; height: 38px; border-radius: 12px; }
  .brand h1 {
    margin-bottom: 1px; font-size: 16px; letter-spacing: -.3px;
    background: linear-gradient(100deg, #f4f6ef, #d9f57a);
    -webkit-background-clip: text; background-clip: text; color: transparent;
  }
  .sub { font-size: 8px; letter-spacing: .8px; }
  .top-nav { margin-left: auto; gap: 0; }
  .nav-status { display: inline-flex; padding: 6px 9px; font-size: 9px; letter-spacing: .8px; }

  /* hero */
  .hero {
    display: block; min-height: 0; padding: 24px 20px 22px; border-radius: 26px;
    background:
      radial-gradient(140% 90% at 92% -12%, rgba(169,156,255,.22), transparent 55%),
      radial-gradient(120% 80% at -10% 112%, rgba(217,245,122,.16), transparent 55%),
      linear-gradient(150deg, rgba(255,255,255,.07), rgba(255,255,255,.015));
    box-shadow: 0 20px 50px rgba(0,0,0,.4), inset 0 1px 0 rgba(255,255,255,.08);
  }
  .hero::before { background-size: 30px 30px; opacity: .6; }
  .hero::after { bottom: -22px; left: 14px; font-size: 88px; letter-spacing: -6px; }
  .eyebrow { font-size: 9px; letter-spacing: 1.3px; }
  .eyebrow::after { width: 22px; }
  .hero h2 { margin: 12px 0 10px; font-size: clamp(27px, 8vw, 36px); line-height: 1.28; letter-spacing: -1.2px; }
  .hero h2 span {
    background: linear-gradient(100deg, #d9f57a, #a99cff);
    -webkit-background-clip: text; background-clip: text; color: transparent;
  }

  /* keep the first screen text-only on phones */
  .hero-visual { display: none; }

  /* api entries */
  .api-entry-row { grid-template-columns: 1fr; gap: 10px; margin-top: 14px; }
  .api-entry-card {
    min-height: 66px; padding: 12px 14px; border-radius: 18px;
    border-color: rgba(217,245,122,.16);
    background: linear-gradient(120deg, rgba(217,245,122,.09), rgba(255,255,255,.02) 55%);
    -webkit-tap-highlight-color: transparent;
  }
  .api-entry-card[data-api-view="video"] { border-color: rgba(104,199,255,.16); background: linear-gradient(120deg, rgba(104,199,255,.1), rgba(255,255,255,.02) 55%); }
  .api-entry-card[data-api-view="quote"] { border-color: rgba(169,156,255,.16); background: linear-gradient(120deg, rgba(169,156,255,.1), rgba(255,255,255,.02) 55%); }
  .api-entry-card:active { transform: scale(.985); }
  .api-entry-icon { width: 40px; height: 40px; border-radius: 12px; }
  .api-entry-copy strong { font-size: 14px; }
  .api-entry-copy > span { font-size: 10.5px; }
  .api-entry-arrow { width: 28px; height: 28px; }

  /* hoyo wiki panels */
  .hoyo-panel { margin-top: 16px; padding: 22px 18px 18px; border-radius: 22px; }
  .hoyo-panel-head { align-items: flex-start; gap: 12px; }
  .hoyo-panel-icon { width: 44px; height: 44px; border-radius: 13px; }
  .hoyo-panel-icon svg { width: 22px; height: 22px; }
  .hoyo-panel h2 { font-size: 20px; }
  .hoyo-panel-head::after { display: none; }
  .hoyo-grid .body { padding: 16px; }
  .hoyo-grid .heading { grid-template-columns: 38px minmax(0,1fr) auto; gap: 10px; }
  .game-icon { width: 38px; height: 38px; border-radius: 12px; }
  .game-icon svg { width: 20px; height: 20px; }
  .hoyo-grid .heading h2 { font-size: 17px; }
  .hoyo-grid .random { padding: 12px; }
  .hoyo-grid .device-params { font-size: 10px; }

  /* random quote */
  .random-quote { margin-top: 16px; padding: 22px 18px 18px; border-radius: 22px; }
  .random-quote::before { top: -26px; left: 12px; font-size: 110px; }
  .random-quote-kicker { flex-wrap: wrap; font-size: 10px; letter-spacing: 1px; }
  .random-quote blockquote { font-size: 20px; line-height: 1.72; }
  .random-quote-source { font-size: 11px; }
  .random-quote-api { gap: 10px; padding-top: 16px; }
  .random-quote-actions { display: grid; grid-template-columns: 1fr 1fr; width: 100%; }
  .random-quote-actions .open, .quote-refresh { flex: none; min-height: 44px; }
  .random-quote-api-label { font-size: 10px; }
  .url-row input { font-size: 11px; padding: 7px 4px; }
  .link-icon { width: 12px; height: 12px; margin-left: 7px; }
  .copy { min-height: 28px; margin-right: 3px; padding: 4px 8px; font-size: 10px; }
  .quote-help-body { font-size: 10.5px; }
  .random-head { font-size: 9px; }
  .device-params { font-size: 9.5px; }

  /* collections */
  .collection { display: block; margin: 42px 2px 20px; }
  .collection h2 { font-size: 28px; }
  .collection p { font-size: 11.5px; }
  .collection-badge { display: none; }
  .groups { grid-template-columns: 1fr; gap: 14px; }
  .card { border-radius: 18px; }
  .preview, .video-preview { aspect-ratio: auto; max-height: none; }
  .preview > a { height: auto; }
  .preview img, .video-preview video { height: auto; }
  .blank { height: auto; min-height: 160px; }
  .preview-label { top: 8px; left: 8px; padding: 4px 7px; font-size: 8px; }
  .card-index { top: 8px; right: 8px; }
  .shuffle-hint { right: 8px; bottom: 8px; padding: 5px 8px; font-size: 10px; opacity: 1; transform: none; }
  .body { padding: 14px; }
  .heading h2 { font-size: 17px; }
  .random-head small { font-size: 9px; }
  .random-actions .open, .shuffle-card { min-height: 44px; font-size: 12px; }
  .video-play-hint { padding: 8px 12px; font-size: 10px; }
  .video-duration { right: 8px; bottom: 8px; }

  /* footer */
  .footer { flex-direction: column; align-items: center; gap: 8px; margin-top: 40px; padding-bottom: 8px; font-size: 10.5px; text-align: center; }

  /* bottom tab bar */
  .mobile-tabbar {
    position: fixed; z-index: 50; right: 10px; bottom: calc(10px + var(--safe-bottom)); left: 10px;
    display: grid; grid-template-columns: repeat(4, 1fr); gap: 2px; padding: 6px;
    border: 1px solid rgba(255,255,255,.1); border-radius: 22px;
    background: rgba(16,18,24,.84);
    backdrop-filter: blur(20px) saturate(160%);
    -webkit-backdrop-filter: blur(20px) saturate(160%);
    box-shadow: 0 14px 40px rgba(0,0,0,.5), inset 0 1px 0 rgba(255,255,255,.08);
  }
  .mobile-tabbar a {
    display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 3px;
    min-height: 46px; border-radius: 16px; color: var(--muted); text-decoration: none;
    font-size: 9px; font-weight: 600;
    transition: color .25s, background .25s, transform .2s;
  }
  .mobile-tabbar a svg { width: 17px; height: 17px; }
  .mobile-tabbar a.is-active { color: var(--accent); background: rgba(217,245,122,.12); }
  .mobile-tabbar a[data-api-view="video"].is-active { color: var(--cyan); background: rgba(104,199,255,.12); }
  .mobile-tabbar a[data-api-view="quote"].is-active { color: var(--accent-2); background: rgba(169,156,255,.12); }
  .mobile-tabbar a[data-api-view="hoyo"].is-active { color: #ff9ec4; background: rgba(255,158,196,.12); }
  .mobile-tabbar a:active { transform: scale(.94); }

  /* back to top */
  .to-top {
    position: fixed; z-index: 45; right: 14px; bottom: calc(82px + var(--safe-bottom));
    display: grid; place-items: center; width: 40px; height: 40px;
    border: 1px solid rgba(217,245,122,.3); border-radius: 14px;
    background: rgba(16,18,24,.88); color: var(--accent);
    backdrop-filter: blur(14px); -webkit-backdrop-filter: blur(14px);
    box-shadow: 0 10px 28px rgba(0,0,0,.4);
    opacity: 0; visibility: hidden; transform: translateY(10px) scale(.9);
    transition: opacity .25s, visibility .25s, transform .25s;
  }
  .to-top.is-visible { opacity: 1; visibility: visible; transform: none; }
}
@media (max-width: 380px) {
  .hero h2 { font-size: 27px; }
  .api-entry-copy > span { font-size: 10px; }
  .mobile-tabbar a { font-size: 8.5px; }
}
@media (prefers-reduced-motion: reduce) {
  *, *::before, *::after { scroll-behavior: auto !important; animation: none !important; transition: none !important; }
}

/* welcome dialog */
[hidden] { display: none !important; }
.welcome-overlay { position: fixed; z-index: 100; inset: 0; display: flex; align-items: center; justify-content: center; padding: 20px; background: rgba(5,6,9,.72); backdrop-filter: blur(10px); animation: welcome-fade .25s ease both; }
.welcome-overlay.is-closing { animation: none; opacity: 0; transition: opacity .2s ease; }
.welcome-dialog { position: relative; width: min(460px, 100%); max-height: calc(100vh - 40px); overflow-y: auto; padding: 34px; border: 1px solid rgba(217,245,122,.2); border-radius: 24px; background: radial-gradient(circle at 12% -10%, rgba(217,245,122,.1), transparent 45%), linear-gradient(160deg, #191c22, #101219); box-shadow: 0 30px 90px rgba(0,0,0,.6), inset 0 1px 0 rgba(255,255,255,.06); animation: welcome-rise .35s cubic-bezier(.2,.7,.2,1) both; }
.welcome-close { position: absolute; top: 16px; right: 16px; display: grid; place-items: center; width: 32px; height: 32px; border: 1px solid rgba(255,255,255,.1); border-radius: 9px; background: rgba(255,255,255,.03); color: var(--muted); font-size: 18px; line-height: 1; cursor: pointer; transition: color .2s, background .2s, border-color .2s; }
.welcome-close:hover { color: var(--accent); background: rgba(217,245,122,.1); border-color: rgba(217,245,122,.3); }
.welcome-icon { display: grid; place-items: center; width: 52px; height: 52px; margin-bottom: 20px; overflow: hidden; border: 1px solid rgba(217,245,122,.28); border-radius: 16px; background: rgba(217,245,122,.1); color: var(--accent); }
.welcome-icon img { width: 100%; height: 100%; object-fit: cover; }
.welcome-dialog h2 { margin: 0 0 12px; font-family: "Noto Serif SC", "Songti SC", Georgia, serif; font-size: 25px; font-weight: 600; letter-spacing: -.6px; }
.welcome-dialog p { margin: 0 0 18px; color: #a8aeb8; font-size: 13px; line-height: 1.85; }
.welcome-list { display: grid; gap: 10px; margin: 0 0 24px; padding: 0; list-style: none; }
.welcome-list li { display: flex; align-items: flex-start; gap: 10px; color: var(--muted); font-size: 12px; line-height: 1.6; }
.welcome-list i { flex: none; width: 6px; height: 6px; margin-top: 7px; border-radius: 50%; background: var(--accent); box-shadow: 0 0 8px rgba(217,245,122,.5); }
.welcome-list code { padding: 1px 5px; border: 1px solid rgba(255,255,255,.09); border-radius: 5px; background: rgba(255,255,255,.04); color: #c9ced6; font-family: ui-monospace, SFMono-Regular, Consolas, monospace; font-size: 10.5px; }
.welcome-rules { margin: 0 0 24px; padding: 14px 16px; border: 1px solid rgba(255,255,255,.08); border-radius: 12px; background: rgba(255,255,255,.025); }
.welcome-rules h3 { margin: 0 0 10px; color: #e8eae4; font-size: 12px; font-weight: 700; letter-spacing: .5px; }
.welcome-rules h3::before { content: "!"; display: inline-grid; place-items: center; width: 15px; height: 15px; margin-right: 7px; border: 1px solid rgba(217,245,122,.4); border-radius: 50%; color: var(--accent); font-family: ui-monospace, monospace; font-size: 9px; vertical-align: 1px; }
.welcome-rules ol { display: grid; gap: 7px; margin: 0; padding-left: 18px; color: var(--muted); font-size: 11px; line-height: 1.65; }
.welcome-rules li::marker { color: var(--accent); font-family: ui-monospace, monospace; }
.welcome-ok { display: block; width: 100%; padding: 12px; border: 1px solid rgba(217,245,122,.3); border-radius: 11px; background: var(--accent); color: #191c10; cursor: pointer; font-size: 13px; font-weight: 700; transition: background .2s, transform .2s, box-shadow .2s; }
.welcome-ok:hover { background: #e5ffa0; transform: translateY(-1px); box-shadow: 0 10px 26px rgba(181,223,92,.2); }
@keyframes welcome-fade { from { opacity: 0; } to { opacity: 1; } }
@keyframes welcome-rise { from { opacity: 0; transform: translateY(18px) scale(.97); } to { opacity: 1; transform: translateY(0) scale(1); } }
@media (max-width: 640px) {
  .welcome-overlay { align-items: flex-end; padding: 0; }
  .welcome-dialog {
    width: 100%; max-height: 88vh; max-height: 88dvh;
    padding: 24px 20px calc(24px + env(safe-area-inset-bottom, 0px));
    border: 1px solid rgba(255,255,255,.1); border-bottom: 0; border-radius: 26px 26px 0 0;
    animation: sheet-rise .38s cubic-bezier(.2,.8,.2,1) both;
  }
  .welcome-dialog::before { content: ""; display: block; width: 38px; height: 4px; margin: -10px auto 16px; border-radius: 99px; background: rgba(255,255,255,.2); }
  .welcome-dialog h2 { font-size: 22px; }
  .welcome-dialog p { font-size: 12.5px; }
  .welcome-close { top: 18px; right: 16px; }
  .welcome-ok { min-height: 48px; }
  @keyframes sheet-rise { from { opacity: 0; transform: translateY(100%); } to { opacity: 1; transform: translateY(0); } }
}

</style>
</head>
<body>
<div class="ambient" aria-hidden="true"><span></span><span></span><span></span></div>
<main class="wrap" data-api-view="image">
  <header class="top">
    <div class="brand">
      <div class="logo" aria-hidden="true">
        <img src="favicon.ico" alt="">
      </div>
      <div><h1><?= ih_escape($siteTitle) ?></h1><p class="sub">燃烧吧，我的小宇宙！</p></div>
    </div>
    <nav class="top-nav" aria-label="页面导航">
      <span class="nav-status"><i></i>ONLINE</span>
    </nav>
  </header>

  <section class="hero" aria-labelledby="hero-title">
    <div class="hero-content">
      <div class="eyebrow"><i></i>IMAGE API · VIDEO API · QUOTE API · MUSIC API · TOOLS API</div>
      <h2 id="hero-title">一个接口，<br><span>取一帧，看一段，也读一句。</span></h2>
    </div>
    <div class="hero-visual hero-count-<?= count($heroImages) ?>" aria-label="精选分组封面">
      <?php if ($heroImages): ?>
        <?php foreach ($heroImages as $index => $image): ?>
        <figure class="hero-shot shot-<?= $index + 1 ?>">
          <img src="<?= ih_escape($image['url']) ?>" alt="<?= ih_escape($image['original']) ?>" loading="<?= $index === 0 ? 'eager' : 'lazy' ?>" fetchpriority="<?= $index === 0 ? 'high' : 'auto' ?>" decoding="async">
          <figcaption><i></i><?= ih_escape($image['group_name']) ?></figcaption>
        </figure>
        <?php endforeach; ?>
      <?php else: ?>
        <div class="hero-placeholder">
          <svg width="42" height="42" viewBox="0 0 24 24" fill="none" aria-hidden="true"><rect x="3.5" y="4" width="17" height="16" rx="3" stroke="currentColor" stroke-width="1.3"/><circle cx="8.5" cy="9" r="1.5" fill="currentColor"/><path d="m5.5 17 4-4 3 3 2.5-2.5 3.5 3.5" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round"/></svg>
          <span>上传图片后，接口立即可用</span>
        </div>
      <?php endif; ?>
      <div class="random-seal" aria-hidden="true">
        <svg class="seal-text" viewBox="0 0 100 100"><defs><path id="seal-circle" d="M50 50m-35 0a35 35 0 1 1 70 0a35 35 0 1 1-70 0"/></defs><text><textPath href="#seal-circle">RANDOM IMAGE · RANDOM VERSE · </textPath></text></svg>
        <svg class="seal-center" width="24" height="24" viewBox="0 0 24 24" fill="none"><path d="M17 3h4v4m0-4-5 5a3 3 0 0 1-4.2 0L3 16m14 5h4v-4m0 4-3.5-3.5M3 8l2.5-2.5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
      </div>
    </div>
  </section>

  <nav class="api-entry-row" aria-label="API 入口">
    <a class="api-entry-card" href="#groups" data-api-view="image">
      <span class="api-entry-main">
        <span class="api-entry-icon" aria-hidden="true">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none"><rect x="3.5" y="4.5" width="17" height="15" rx="3" stroke="currentColor" stroke-width="1.6"/><circle cx="8.5" cy="9.5" r="1.5" fill="currentColor"/><path d="m5.5 17 4-4 3 3 2.5-2.5 3.5 3.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </span>
        <span class="api-entry-copy"><strong>图片api</strong><span>列出图片分组与随机地址，自动适配 PC / 手机</span></span>
      </span>
      <span class="api-entry-arrow" aria-hidden="true">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none"><path d="M5 12h14m-6-6 6 6-6 6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
      </span>
    </a>
    <a class="api-entry-card" href="#video-groups" data-api-view="video">
      <span class="api-entry-main">
        <span class="api-entry-icon" aria-hidden="true">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none"><rect x="3" y="5" width="14" height="14" rx="3" stroke="currentColor" stroke-width="1.6"/><path d="m17 10 4-2.5v9L17 14V10Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="m7 9 4 3-4 3V9Z" fill="currentColor"/></svg>
        </span>
        <span class="api-entry-copy"><strong>视频api</strong><span>列出全部视频分组与随机视频地址</span></span>
      </span>
      <span class="api-entry-arrow" aria-hidden="true">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none"><path d="M5 12h14m-6-6 6 6-6 6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
      </span>
    </a>
    <a class="api-entry-card" href="#random-quote" data-api-view="quote" data-open-quote-help>
      <span class="api-entry-main">
        <span class="api-entry-icon" aria-hidden="true">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none"><path d="M6 4.5h9l3.5 3.5v11.5H6V4.5Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="M9 10h6M9 13.5h6M9 17h3.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
        </span>
        <span class="api-entry-copy"><strong>文案api</strong><span>随机诗句 / 动漫语录与接口请求说明</span></span>
      </span>
      <span class="api-entry-arrow" aria-hidden="true">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none"><path d="M5 12h14m-6-6 6 6-6 6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
      </span>
    </a>
    <a class="api-entry-card" href="#hoyo-api" data-api-view="hoyo">
      <span class="api-entry-main">
        <span class="api-entry-icon" aria-hidden="true">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="1.5"/><path d="m12 2.8 1.6 5.6 5.6 1.6-5.6 1.6-1.6 5.6-1.6-5.6L4.8 10l5.6-1.6L12 2.8Z" stroke="currentColor" stroke-width="1.3" stroke-linejoin="round"/><path d="M4 17.5h16M6.5 20.5h11" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/></svg>
        </span>
        <span class="api-entry-copy"><strong>功能api</strong><span>角色图鉴 / 点歌 / 备案 / 王者战力</span></span>
      </span>
      <span class="api-entry-arrow" aria-hidden="true">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none"><path d="M5 12h14m-6-6 6 6-6 6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
      </span>
    </a>
  </nav>

  <section class="random-quote" id="random-quote" aria-labelledby="random-quote-text"
    data-quote-endpoint="<?= ih_escape($quoteApi) ?>"
    data-anime-endpoint="<?= ih_escape($animeQuoteApi) ?>"
    data-quote-path="<?= ih_escape($quotePath) ?>"
    data-anime-path="<?= ih_escape($animeQuotePath) ?>"
    data-quote-source="<?= ih_escape('—— ' . $randomQuote['author'] . ' · 《' . $randomQuote['origin'] . '》') ?>"
    data-anime-source="<?= ih_escape('—— ' . $randomAnimeQuote['source']) ?>"
    data-verse-tag="<?= ih_escape($randomQuote['category']) ?>"
    data-anime-tag="<?= ih_escape($randomAnimeQuote['category']) ?>"
    data-verse-text="<?= ih_escape($randomQuote['content']) ?>"
    data-anime-text="<?= ih_escape($randomAnimeQuote['content']) ?>">
    <div class="random-quote-main">
      <div class="random-quote-kicker"><i></i><span data-quote-label>RANDOM VERSE · 随机诗句</span> <span class="random-quote-tag" data-quote-tag><?= ih_escape($randomQuote['category']) ?></span>
        <span class="quote-kind-switch" role="group" aria-label="文案类型">
          <button class="quote-kind-btn is-active" type="button" data-quote-kind="verse">诗句</button>
          <button class="quote-kind-btn" type="button" data-quote-kind="anime">动漫语录</button>
        </span>
      </div>
      <blockquote id="random-quote-text" data-quote-text><?= ih_escape($randomQuote['content']) ?></blockquote>
      <p class="random-quote-source" data-quote-source>—— <?= ih_escape($randomQuote['author']) ?> · 《<?= ih_escape($randomQuote['origin']) ?>》</p>
    </div>
    <div class="random-quote-api">
      <div class="random-quote-api-label"><span data-api-label>随机诗句 API</span><small>GET / POST · JSON · 免鉴权</small></div>
      <div class="url-row">
        <svg class="link-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m9.5 14.5 5-5m-6.8 8.3-1 1a3.5 3.5 0 0 1-5-5l4-4a3.5 3.5 0 0 1 5 0m5.6-3.6 1-1a3.5 3.5 0 0 1 5 5l-4 4a3.5 3.5 0 0 1-5 0" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
        <input value="<?= ih_escape($quotePath) ?>" title="<?= ih_escape($quoteApi) ?>" readonly aria-label="随机诗句 API 地址" data-quote-input>
        <button class="copy" type="button" data-copy="<?= ih_escape($quoteApi) ?>">复制</button>
      </div>
      <div class="random-quote-actions">
        <button class="quote-refresh" type="button" data-quote-refresh>
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M20 11a8 8 0 1 0-2.34 5.66M20 5v6h-6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
          换一句
        </button>
        <a class="open" href="<?= ih_escape($quoteApi) ?>" target="_blank" rel="noopener">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M17 3h4v4m0-4-5 5a3 3 0 0 1-4.2 0L3 16m14 5h4v-4m0 4-3.5-3.5M3 8l2.5-2.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
          访问api
        </a>
      </div>
      <details class="quote-help" id="quote-request-help">
        <summary>接口请求说明</summary>
        <div class="quote-help-body">
          <p class="quote-help-url"><span class="method">GET</span><code class="break" data-help-get><?= ih_escape($quoteApi) ?></code></p>
          <p class="quote-help-url"><span class="method">POST</span><code class="break"><?= ih_escape($apiUrl) ?></code></p>
          <ul>
            <li>无需鉴权，每次请求随机返回一句。</li>
            <li>POST 使用表单提交，参数为 <code data-help-action>action=quote</code>；GET 与 POST 返回格式一致。</li>
            <li>返回字段：<code data-help-fields>content · origin · author · category</code></li>
          </ul>
        </div>
      </details>
    </div>
  </section>

  <section class="hoyo-panel hoyo-only" id="hoyo-api" aria-labelledby="hoyo-api-title">
    <div class="hoyo-panel-head">
      <span class="hoyo-panel-icon" aria-hidden="true"><svg width="26" height="26" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="1.5"/><path d="m12 2.8 1.6 5.6 5.6 1.6-5.6 1.6-1.6 5.6-1.6-5.6L4.8 10l5.6-1.6L12 2.8Z" stroke="currentColor" stroke-width="1.3" stroke-linejoin="round"/><path d="M4 17.5h16M6.5 20.5h11" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/></svg></span>
      <div>
        <div class="hoyo-panel-kicker">FEATURE API · 角色图鉴 / 点歌 / 备案 / 王者战力</div>
        <h2 id="hoyo-api-title">功能api</h2>
      </div>
    </div>
    <div class="groups hoyo-grid">
      <article class="card" data-game="hsr" style="--delay: 60ms">
        <div class="body">
          <div class="heading">
            <span class="game-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M12 2.7 14 10l7.3 2-7.3 2-2 7.3-2-7.3-7.3-2L10 10l2-7.3Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/><circle cx="12" cy="12" r="2" fill="currentColor"/></svg></span>
            <div>
              <h2>崩坏：星穹铁道</h2>
              <div class="gid">action=hsr · 米游社观测枢</div>
            </div>
            <span class="count">HSR</span>
          </div>
          <div class="random">
            <div class="random-head"><span>角色图鉴 API</span><small>GET / POST · JSON · 免鉴权</small></div>
            <div class="url-row">
              <svg class="link-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m9.5 14.5 5-5m-6.8 8.3-1 1a3.5 3.5 0 0 1-5-5l4-4a3.5 3.5 0 0 1 5 0m5.6-3.6 1-1a3.5 3.5 0 0 1 5 5l-4 4a3.5 3.5 0 0 1-5 0" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
              <input value="<?= ih_escape($hsrPath) ?>" title="<?= ih_escape($hsrApi) ?>" readonly aria-label="崩坏星穹铁道角色图鉴 API 地址">
              <button class="copy" type="button" data-copy="<?= ih_escape($hsrApi) ?>">复制</button>
            </div>
            <p class="device-params"><code>msg</code> 为空随机；传 <code>msg=角色名</code> 查询角色。</p>
            <div class="random-actions">
              <button class="shuffle-card" type="button" data-inline-api-random data-endpoint="<?= ih_escape($hsrPath) ?>">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M17 3h4v4m0-4-5 5a3 3 0 0 1-4.2 0L3 16m14 5h4v-4m0 4-3.5-3.5M3 8l2.5-2.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                随机查询
              </button>
              <form class="api-query-form" data-inline-api-form action="/api.php" method="get">
                <input type="hidden" name="action" value="hsr">
                <input class="api-query-input" type="text" name="msg" placeholder="角色名，如：流萤" aria-label="星穹铁道角色名" required>
                <button class="api-query-submit" type="submit">查询</button>
              </form>
              <pre class="api-result" data-api-result hidden aria-live="polite"></pre>
            </div>
          </div>
        </div>
      </article>
      <article class="card" data-game="genshin" style="--delay: 140ms">
        <div class="body">
          <div class="heading">
            <span class="game-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="m12 2 2.6 7.4L22 12l-7.4 2.6L12 22l-2.6-7.4L2 12l7.4-2.6L12 2Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/><circle cx="12" cy="12" r="2.4" fill="currentColor"/></svg></span>
            <div>
              <h2>原神</h2>
              <div class="gid">action=genshin · 米游社观测枢</div>
            </div>
            <span class="count">GI</span>
          </div>
          <div class="random">
            <div class="random-head"><span>角色图鉴 API</span><small>GET / POST · JSON · 免鉴权</small></div>
            <div class="url-row">
              <svg class="link-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m9.5 14.5 5-5m-6.8 8.3-1 1a3.5 3.5 0 0 1-5-5l4-4a3.5 3.5 0 0 1 5 0m5.6-3.6 1-1a3.5 3.5 0 0 1 5 5l-4 4a3.5 3.5 0 0 1-5 0" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
              <input value="<?= ih_escape($genshinPath) ?>" title="<?= ih_escape($genshinApi) ?>" readonly aria-label="原神角色图鉴 API 地址">
              <button class="copy" type="button" data-copy="<?= ih_escape($genshinApi) ?>">复制</button>
            </div>
            <p class="device-params"><code>msg</code> 为空随机；传 <code>msg=角色名</code> 查询角色。</p>
            <div class="random-actions">
              <button class="shuffle-card" type="button" data-inline-api-random data-endpoint="<?= ih_escape($genshinPath) ?>">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M17 3h4v4m0-4-5 5a3 3 0 0 1-4.2 0L3 16m14 5h4v-4m0 4-3.5-3.5M3 8l2.5-2.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                随机查询
              </button>
              <form class="api-query-form" data-inline-api-form action="/api.php" method="get">
                <input type="hidden" name="action" value="genshin">
                <input class="api-query-input" type="text" name="msg" placeholder="角色名，如：胡桃" aria-label="原神角色名" required>
                <button class="api-query-submit" type="submit">查询</button>
              </form>
              <pre class="api-result" data-api-result hidden aria-live="polite"></pre>
            </div>
          </div>
        </div>
      </article>
      <article class="card" id="music-api" data-game="music" style="--delay: 220ms">
        <div class="body">
          <div class="heading">
            <span class="game-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M9 18V5l11-2v13" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/><ellipse cx="6" cy="18" rx="3" ry="2" stroke="currentColor" stroke-width="1.6"/><ellipse cx="17" cy="16" rx="3" ry="2" stroke="currentColor" stroke-width="1.6"/></svg></span>
            <div>
              <h2>网易云点歌</h2>
              <div class="gid">action=music · 网易云音乐</div>
            </div>
            <span class="count">音乐</span>
          </div>
          <div class="random">
            <div class="random-head"><span>点歌 API</span><small>GET / POST · JSON · 免鉴权</small></div>
            <div class="url-row">
              <svg class="link-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m9.5 14.5 5-5m-6.8 8.3-1 1a3.5 3.5 0 0 1-5-5l4-4a3.5 3.5 0 0 1 5 0m5.6-3.6 1-1a3.5 3.5 0 0 1 5 5l-4 4a3.5 3.5 0 0 1-5 0" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
              <input value="<?= ih_escape($musicPath) ?>" title="<?= ih_escape($musicApi) ?>" readonly aria-label="网易云点歌 API 地址">
              <button class="copy" type="button" data-copy="<?= ih_escape($musicApi) ?>">复制</button>
            </div>
            <p class="device-params"><code>msg</code> 为空随机热歌；传 <code>msg=歌曲</code> 搜索歌曲。</p>
            <div class="music-player" data-music-player data-endpoint="<?= ih_escape($musicPath) ?>">
              <div class="music-player-main">
                <img class="music-cover" data-music-cover alt="" hidden>
                <div class="music-meta">
                  <strong data-music-name>等待点歌</strong>
                  <span data-music-artist>点击“随机并播放”</span>
                </div>
              </div>
              <audio controls preload="none" data-music-audio></audio>
              <a class="music-official" href="https://music.163.com/" target="_blank" rel="noopener" data-music-official hidden>播放受限？打开网易云官方页面</a>
            </div>
            <div class="random-actions">
              <button class="shuffle-card" type="button" data-music-random>
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M20 11a8 8 0 1 0-2.34 5.66M20 5v6h-6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                随机并播放
              </button>
              <form class="api-query-form" data-music-query-form action="/api.php" method="get">
                <input type="hidden" name="action" value="music">
                <input class="api-query-input" type="text" name="msg" placeholder="歌曲名，如：晴天" aria-label="歌曲名" required>
                <button class="api-query-submit" type="submit">查询并播放</button>
              </form>
            </div>
          </div>
        </div>
      </article>
      <article class="card" data-game="beian" style="--delay: 280ms">
        <div class="body">
          <div class="heading">
            <span class="game-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M12 2.8 20 6v5.6c0 4.7-3.1 8.1-8 9.6-4.9-1.5-8-4.9-8-9.6V6l8-3.2Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/><path d="m8.8 12.2 2.2 2.2 4.2-4.4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
            <div>
              <h2>域名备案查询</h2>
              <div class="gid">action=beian · ICP备案</div>
            </div>
            <span class="count">ICP</span>
          </div>
          <div class="random">
            <div class="random-head"><span>备案查询 API</span><small>GET / POST · JSON · 免鉴权</small></div>
            <div class="url-row">
              <svg class="link-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m9.5 14.5 5-5m-6.8 8.3-1 1a3.5 3.5 0 0 1-5-5l4-4a3.5 3.5 0 0 1 5 0m5.6-3.6 1-1a3.5 3.5 0 0 1 5 5l-4 4a3.5 3.5 0 0 1-5 0" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
              <input value="<?= ih_escape($beianPath) ?>" title="<?= ih_escape($beianApi) ?>" readonly aria-label="域名备案查询 API 地址">
              <button class="copy" type="button" data-copy="<?= ih_escape($beianApi) ?>">复制</button>
            </div>
            <p class="device-params"><code>domain=域名</code> 查询备案；<code>refresh=1</code> 强制更新本地缓存。</p>
            <div class="random-actions">
              <form class="api-query-form" data-inline-api-form action="/api.php" method="get">
                <input type="hidden" name="action" value="beian">
                <input class="api-query-input" type="text" name="domain" placeholder="域名，如：baidu.com" aria-label="要查询的域名" required>
                <button class="api-query-submit" type="submit">查询</button>
                <button class="api-query-submit" type="submit" name="refresh" value="1">更新</button>
              </form>
              <pre class="api-result" data-api-result hidden aria-live="polite"></pre>
            </div>
          </div>
        </div>
      </article>
      <article class="card" data-game="wzry" style="--delay: 360ms">
        <div class="body">
          <div class="heading">
            <span class="game-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M3 7.5 7 11l5-6 5 6 4-3.5-1.6 10H4.6L3 7.5Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/><path d="M5 20h14" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg></span>
            <div>
              <h2>王者战力查询</h2>
              <div class="gid">action=wzry · 英雄战力</div>
            </div>
            <span class="count">WZRY</span>
          </div>
          <div class="random">
            <div class="random-head"><span>国服战力榜 API</span><small>GET / POST · JSON · 免鉴权</small></div>
            <div class="url-row">
              <svg class="link-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m9.5 14.5 5-5m-6.8 8.3-1 1a3.5 3.5 0 0 1-5-5l4-4a3.5 3.5 0 0 1 5 0m5.6-3.6 1-1a3.5 3.5 0 0 1 5 5l-4 4a3.5 3.5 0 0 1-5 0" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
              <input value="<?= ih_escape($wzryPath) ?>" title="<?= ih_escape($wzryApi) ?>" readonly aria-label="王者战力查询 API 地址">
              <button class="copy" type="button" data-copy="<?= ih_escape($wzryApi) ?>">复制</button>
            </div>
            <p class="device-params"><code>msg=英雄名</code> 查询国服/省榜/市榜/县榜上榜战力，可选 <code>type=qq/wx/pqq/pwx</code> 指定区服；<code>refresh=1</code> 强制更新本地缓存。</p>
            <div class="random-actions">
              <form class="api-query-form" data-inline-api-form action="/api.php" method="get">
                <input type="hidden" name="action" value="wzry">
                <input class="api-query-input" type="text" name="msg" placeholder="英雄名，如：赵云" aria-label="王者英雄名" required>
                <select class="api-query-select" name="type" aria-label="区服">
                  <option value="qq">安卓QQ</option>
                  <option value="wx">安卓微信</option>
                  <option value="pqq">苹果QQ</option>
                  <option value="pwx">苹果微信</option>
                </select>
                <button class="api-query-submit" type="submit">查询</button>
                <button class="api-query-submit" type="submit" name="refresh" value="1">更新</button>
              </form>
              <pre class="api-result" data-api-result hidden aria-live="polite"></pre>
            </div>
          </div>
        </div>
      </article>
    </div>
  </section>

  <?php if ($error !== ''): ?>
    <div class="error image-only">图片系统初始化失败：<?= ih_escape($error) ?></div>
  <?php elseif (!$groups): ?>
    <section class="empty image-only"><h2>还没有图片分组</h2><p>进入 <a href="/admin/">管理后台</a> 创建第一个分组并上传图片。</p></section>
  <?php else: ?>
    <div class="collection image-only" id="groups">
      <div>
        <span class="section-kicker">RANDOM IMAGE API / 01</span>
        <h2>随机图片<sup><?= count($groups) ?></sup></h2>
      </div>
      <span class="collection-badge"><i></i>点击封面，即刻换新</span>
    </div>
    <section class="groups image-only" aria-label="图片分组列表">
      <?php foreach ($groups as $groupIndex => $group): ?>
        <article class="card" style="--delay:<?= min((int)$groupIndex, 8) * 55 ?>ms">
          <div class="preview">
            <span class="card-index" aria-hidden="true"><?= sprintf('%02d', $groupIndex + 1) ?></span>
            <?php if (!$group['previews']): ?>
              <div class="blank">
                <span class="blank-icon" aria-hidden="true">
                  <svg width="23" height="23" viewBox="0 0 24 24" fill="none"><rect x="3.5" y="4" width="17" height="16" rx="3" stroke="currentColor" stroke-width="1.5"/><circle cx="8.5" cy="9" r="1.5" fill="currentColor"/><path d="m5.5 17 4-4 3 3 2.5-2.5 3.5 3.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </span>
                <span>该分组暂无图片</span>
              </div>
            <?php else: ?>
              <?php foreach ($group['previews'] as $image): ?>
                <a href="<?= ih_escape($image['url']) ?>" data-random="<?= ih_escape($group['random_url']) ?>" title="点击随机换一张" aria-label="随机更换<?= ih_escape($group['name']) ?>的预览图片">
                  <img src="<?= ih_escape($image['url']) ?>" alt="<?= ih_escape($image['original']) ?>" loading="lazy" decoding="async">
                  <span class="preview-label"><i></i>RANDOM · 随机预览</span>
                  <span class="shuffle-hint">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M17 3h4v4m0-4-5 5a3 3 0 0 1-4.2 0L3 16m14 5h4v-4m0 4-3.5-3.5M3 8l2.5-2.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    <span>点击换一张</span>
                  </span>
                </a>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
          <div class="body">
            <div class="heading">
              <div><h2 title="<?= ih_escape($group['name']) ?>"><?= ih_escape($group['name']) ?></h2><div class="gid"><?= ih_escape($group['id']) ?></div></div>
              <span class="count"><?= (int)$group['count'] ?> 张</span>
            </div>
            <div class="random">
              <div class="random-head"><span>随机图片地址</span><small>GET / POST · 302 · 全部图片随机</small></div>
              <div class="url-row">
                <svg class="link-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m9.5 14.5 5-5m-6.8 8.3-1 1a3.5 3.5 0 0 1-5-5l4-4a3.5 3.5 0 0 1 5 0m5.6-3.6 1-1a3.5 3.5 0 0 1 5 5l-4 4a3.5 3.5 0 0 1-5 0" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
                <input value="<?= ih_escape($group['random_url']) ?>" readonly aria-label="<?= ih_escape($group['name']) ?>随机图片地址">
                <button class="copy" type="button" data-copy="<?= ih_escape($group['random_url']) ?>">复制</button>
              </div>
              <p class="device-params">设备参数：<code>device=pc</code> 横图，<code>device=mobile</code> 竖图；不传时在全部图片里随机。</p>
              <div class="random-actions">
                <button class="shuffle-card" type="button">
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M17 3h4v4m0-4-5 5a3 3 0 0 1-4.2 0L3 16m14 5h4v-4m0 4-3.5-3.5M3 8l2.5-2.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                  换一张图
                </button>
                <a class="open" href="<?= ih_escape($group['random_url']) ?>" target="_blank" rel="noopener">
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M17 3h4v4m0-4-5 5a3 3 0 0 1-4.2 0L3 16m14 5h4v-4m0 4-3.5-3.5M3 8l2.5-2.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                  访问api
                </a>
              </div>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </section>
  <?php endif; ?>

  <?php if ($videoError !== ''): ?>
    <div class="error video-only">视频系统初始化失败：<?= ih_escape($videoError) ?></div>
  <?php elseif (!$videoGroups): ?>
    <section class="empty video-only"><h2>还没有视频分组</h2><p>进入 <a href="/admin/">管理后台</a> 切换到视频模式，创建分组并上传视频。</p></section>
  <?php else: ?>
    <div class="collection video-only" id="video-groups">
      <div>
        <span class="section-kicker">RANDOM VIDEO API / 02</span>
        <h2>随机视频<sup><?= count($videoGroups) ?></sup></h2>
      </div>
      <span class="collection-badge"><i></i>首页直接播放 · 随机切换</span>
    </div>
    <section class="groups video-only" aria-label="视频分组列表">
      <?php foreach ($videoGroups as $groupIndex => $group): ?>
        <?php $sample = $group['sample']; ?>
        <article class="card video-card" style="--delay:<?= min((int)$groupIndex, 8) * 55 ?>ms">
          <div class="preview video-preview" data-video-preview data-random="<?= ih_escape($group['random_url']) ?>">
            <span class="card-index" aria-hidden="true"><?= sprintf('%02d', $groupIndex + 1) ?></span>
            <?php if (!$sample): ?>
              <div class="blank">
                <span class="blank-icon" aria-hidden="true">
                  <svg width="23" height="23" viewBox="0 0 24 24" fill="none"><rect x="3" y="5" width="14" height="14" rx="3" stroke="currentColor" stroke-width="1.5"/><path d="m17 10 4-2.5v9L17 14v-4Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/></svg>
                </span>
                <span>该分组暂无视频</span>
              </div>
            <?php else: ?>
              <video src="<?= ih_escape($sample['url']) ?>" controls preload="metadata" muted playsinline aria-label="播放<?= ih_escape($group['name']) ?>的预览视频"></video>
              <span class="video-play-hint" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="currentColor"><path d="M8 5.5v13a1 1 0 0 0 1.53.85l10-6.5a1 1 0 0 0 0-1.7l-10-6.5A1 1 0 0 0 8 5.5Z"/></svg>
                <span>点击播放</span>
              </span>
              <span class="preview-label"><i></i>RANDOM · 视频预览</span>
              <span class="video-duration" data-video-duration><?= ih_escape($formatVideoDuration((int)$sample['duration'])) ?></span>
            <?php endif; ?>
          </div>
          <div class="body">
            <div class="heading">
              <div><h2 title="<?= ih_escape($group['name']) ?>"><?= ih_escape($group['name']) ?></h2><div class="gid"><?= ih_escape($group['id']) ?></div></div>
              <span class="count"><?= (int)$group['count'] ?> 个</span>
            </div>
            <div class="random">
              <div class="random-head"><span>随机视频地址</span><small>GET / POST · 302 / JSON · 全部视频随机</small></div>
              <div class="url-row">
                <svg class="link-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m9.5 14.5 5-5m-6.8 8.3-1 1a3.5 3.5 0 0 1-5-5l4-4a3.5 3.5 0 0 1 5 0m5.6-3.6 1-1a3.5 3.5 0 0 1 5 5l-4 4a3.5 3.5 0 0 1-5 0" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
                <input value="<?= ih_escape($group['random_url']) ?>" readonly aria-label="<?= ih_escape($group['name']) ?>随机视频地址">
                <button class="copy" type="button" data-copy="<?= ih_escape($group['random_url']) ?>">复制</button>
              </div>
              <p class="device-params">设备参数：<code>device=pc</code> 横屏，<code>device=mobile</code> 竖屏；不传时在全部视频里随机。</p>
              <div class="random-actions">
                <button class="shuffle-card video-shuffle" type="button" data-video-shuffle <?= !$sample ? 'disabled' : '' ?>>
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M17 3h4v4m0-4-5 5a3 3 0 0 1-4.2 0L3 16m14 5h4v-4m0 4-3.5-3.5M3 8l2.5-2.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                  换一段视频
                </button>
                <a class="open" href="<?= ih_escape($group['random_url']) ?>" target="_blank" rel="noopener">
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M17 3h4v4m0-4-5 5a3 3 0 0 1-4.2 0L3 16m14 5h4v-4m0 4-3.5-3.5M3 8l2.5-2.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                  访问api
                </a>
              </div>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </section>
  <?php endif; ?>
  <footer class="footer">
    <span class="footer-brand"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m12 3 1.7 5.3L19 10l-5.3 1.7L12 17l-1.7-5.3L5 10l5.3-1.7L12 3Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/><path d="m19 16 .7 2.3L22 19l-2.3.7L19 22l-.7-2.3L16 19l2.3-.7L19 16Z" fill="currentColor"/></svg><?= ih_escape($siteTitle) ?></span>
  </footer>
</main>
<nav class="mobile-tabbar" aria-label="移动端快捷导航">
  <a href="#groups" data-api-view="image" aria-label="图片分组">
    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><rect x="3.5" y="4.5" width="17" height="15" rx="3" stroke="currentColor" stroke-width="1.6"/><circle cx="8.5" cy="9.5" r="1.5" fill="currentColor"/><path d="m5.5 17 4-4 3 3 2.5-2.5 3.5 3.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
    <span>图片</span>
  </a>
  <a href="#video-groups" data-api-view="video" aria-label="视频分组">
    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><rect x="3" y="5" width="14" height="14" rx="3" stroke="currentColor" stroke-width="1.6"/><path d="m17 10 4-2.5v9L17 14v-4Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="m7 9 4 3-4 3V9Z" fill="currentColor"/></svg>
    <span>视频</span>
  </a>
  <a href="#random-quote" data-api-view="quote" aria-label="随机诗句">
    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M6 4.5h9l3.5 3.5v11.5H6V4.5Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="M9 10h6M9 13.5h6M9 17h3.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
    <span>诗句</span>
  </a>
  <a href="#hoyo-api" data-api-view="hoyo" aria-label="功能api">
    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="1.5"/><path d="m12 2.8 1.6 5.6 5.6 1.6-5.6 1.6-1.6 5.6-1.6-5.6L4.8 10l5.6-1.6L12 2.8Z" stroke="currentColor" stroke-width="1.3" stroke-linejoin="round"/><path d="M4 17.5h16M6.5 20.5h11" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/></svg>
    <span>功能</span>
  </a>
</nav>
<button class="to-top" type="button" aria-label="回到顶部" data-to-top>
  <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 19V5m-6 6 6-6 6 6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
</button>
<div class="welcome-overlay" id="welcomeOverlay" hidden>
  <div class="welcome-dialog" role="dialog" aria-modal="true" aria-labelledby="welcomeTitle" aria-describedby="welcomeDesc">
    <button class="welcome-close" type="button" data-welcome-close aria-label="关闭说明">×</button>
    <div class="welcome-icon" aria-hidden="true">
      <img src="favicon.ico" alt="">
    </div>
    <h2 id="welcomeTitle">欢迎来到 <?= ih_escape($siteTitle) ?></h2>
    <p id="welcomeDesc">这里提供图片、视频、随机诗句与功能api四类公开接口。上传内容后即可获得固定直链，也可以随时随机取用。</p>
    <ul class="welcome-list">
      <li><i></i><span>图片：按分组浏览封面，点击即可随机取图；不传设备参数时在全部图片里随机，也可加 <code>device=pc</code> / <code>device=mobile</code> 手动指定横图或竖图。</span></li>
      <li><i></i><span>视频：首页直接播放，支持随机切换并复制直链；同样支持 <code>device=pc</code> / <code>device=mobile</code> / <code>device=all</code> 选择横屏、竖屏或不限设备。</span></li>
      <li><i></i><span>诗句：每次请求随机返回一句，支持 GET / POST 调用。</span></li>
      <li><i></i><span>功能api：包含崩坏：星穹铁道、原神角色图鉴、网易云点歌、域名备案与王者英雄战力查询；支持角色名、歌名、域名和英雄名查询，备案与战力结果支持强制更新。</span></li>
    </ul>
    <div class="welcome-rules">
      <h3>API 调用规范</h3>
      <ol>
        <li>接口免鉴权开放，请按需调用，避免高频请求、并发刷量或恶意探测。</li>
        <li>请勿将接口或返回的直链用于违法违规、侵权、欺诈等用途。</li>
        <li>请勿批量抓取、转售接口内容，或将其当作公共 CDN 滥用。</li>
        <li>请合理缓存获取到的结果，减少重复请求，避免影响其他访客。</li>
        <li>如造成服务异常，站点可能限制访问；接口如有变更，恕不另行通知。</li>
      </ol>
    </div>
    <button class="welcome-ok" type="button" data-welcome-close>开始浏览</button>
  </div>
</div>
<script>
(function () {
  function copyFeedback(button) {
    button.textContent = '已复制';
    button.classList.add('copied');
    setTimeout(function () {
      button.textContent = '复制';
      button.classList.remove('copied');
    }, 1400);
  }

  document.querySelectorAll('[data-video-preview]').forEach(function (preview) {
    const video = preview.querySelector('video');
    const hint = preview.querySelector('.video-play-hint span');
    if (!video) return;
    video.addEventListener('play', function () {
      preview.classList.add('is-playing');
      preview.classList.remove('has-error');
      document.querySelectorAll('[data-video-preview] video').forEach(function (otherVideo) {
        if (otherVideo !== video && !otherVideo.paused) otherVideo.pause();
      });
    });
    ['pause', 'ended'].forEach(function (eventName) {
      video.addEventListener(eventName, function () {
        preview.classList.remove('is-playing');
      });
    });
    video.addEventListener('loadstart', function () {
      preview.classList.remove('has-error');
      if (hint) hint.textContent = '点击播放';
    });
    video.addEventListener('error', function () {
      preview.classList.remove('is-playing');
      preview.classList.add('has-error');
      if (hint) hint.textContent = '播放失败，请换一段';
    });
  });

  const musicPlayer = document.querySelector('[data-music-player]');
  const musicAudio = musicPlayer ? musicPlayer.querySelector('[data-music-audio]') : null;
  const musicName = musicPlayer ? musicPlayer.querySelector('[data-music-name]') : null;
  const musicArtist = musicPlayer ? musicPlayer.querySelector('[data-music-artist]') : null;
  let musicLoading = false;
  let musicLoaded = false;

  async function fetchJson(url) {
    const response = await fetch(url, {
      cache: 'no-store',
      credentials: 'same-origin'
    });
    const text = await response.text();
    let payload;
    try {
      payload = JSON.parse(text);
    } catch (error) {
      throw new Error('HTTP ' + response.status + '，返回内容：' + text.slice(0, 120));
    }
    return { response: response, payload: payload };
  }

  function formatResultValue(value) {
    if (value === null || value === undefined) return '—';
    if (typeof value === 'string') return value.replace(/\\n/g, '\n').trim() || '—';
    if (Array.isArray(value)) return value.map(formatResultValue).join('、');
    if (typeof value === 'object') {
      return Object.keys(value).map(function (key) {
        return key + '：' + formatResultValue(value[key]);
      }).join('；');
    }
    return String(value);
  }

  function formatApiResult(payload) {
    if (!payload || typeof payload !== 'object') return '查询失败：接口未返回数据';
    if (typeof payload.text === 'string' && payload.text.trim() !== '') {
      return payload.text.replace(/\\n/g, '\n').trim();
    }
    const code = Number(payload.code);
    if (code !== 0 && code !== 200) {
      return '查询失败：' + (payload.msg || payload.message || '接口返回异常');
    }
    const data = payload.data;
    if (data && (data.guobiao !== undefined || data.provincePower !== undefined)) {
      const lines = [
        '英雄：' + formatResultValue(data.hero) + (data.alias ? '（' + formatResultValue(data.alias) + '）' : ''),
        '平台：' + formatResultValue(data.platform),
        '国服榜：' + formatResultValue(data.guobiao),
        '省榜：' + formatResultValue(data.province) + ' · ' + formatResultValue(data.provincePower),
        '市榜：' + formatResultValue(data.city) + ' · ' + formatResultValue(data.cityPower),
        '县榜：' + formatResultValue(data.area) + ' · ' + formatResultValue(data.areaPower),
        '更新时间：' + formatResultValue(data.updatetime)
      ];
      return lines.join('\n');
    }
    if (data && Array.isArray(data.list)) {
      const lines = [
        '英雄：' + formatResultValue(data.hero) + (data.title ? '（' + data.title + '）' : ''),
        '平台：' + formatResultValue(data.platform_name || data.platform),
        '更新时间：' + formatResultValue(data.updatetime),
        '上榜战力门槛（共 ' + formatResultValue(data.total) + ' 条）：'
      ];
      data.list.forEach(function (item) {
        lines.push(formatResultValue(item.level) + ' · ' + formatResultValue(item.name) + '：' + formatResultValue(item.power));
      });
      return lines.join('\n');
    }
    if (data && Array.isArray(data.records)) {
      const first = data.records[0] || {};
      const domain = data.domain || first.domain || '';
      const filed = data.filed === true ? '已备案' : data.filed === false ? '未备案' : '状态未知';
      const lines = ['域名：' + (domain || '—'), '备案状态：' + filed];
      data.records.forEach(function (record, index) {
        if (data.records.length > 1) lines.push('记录 ' + (index + 1) + '：');
        lines.push('备案号：' + (record.mainLicence || '—'));
        if (record.serviceLicence) lines.push('服务备案号：' + record.serviceLicence);
        lines.push('单位名称：' + (record.unitName || '—'));
        lines.push('单位性质：' + (record.natureName || '—'));
        lines.push('网站名称：' + (record.siteName || '—'));
        if (record.contentType) lines.push('网站类型：' + record.contentType);
        if (record.limitAccess) lines.push('访问限制：' + record.limitAccess);
        lines.push('更新时间：' + (record.updatedAt || '—'));
      });
      if (data.queried_at) lines.push('查询时间：' + data.queried_at);
      return lines.join('\n');
    }
    if (payload.recommendation && (Array.isArray(payload.teams) || payload.teamname)) {
      const lines = [];
      if (payload.name) lines.push('角色：' + formatResultValue(payload.name));
      if (Array.isArray(payload.text) && payload.text.length) {
        lines.push('基础信息：' + payload.text.map(formatResultValue).join(' · '));
      }
      if (payload.take) lines.push('获取方式：' + formatResultValue(payload.take));

      const recommendation = payload.recommendation;
      [['early', '前期'], ['late', '后期']].forEach(function (pair) {
        const item = recommendation[pair[0]];
        if (!item || typeof item !== 'object') return;
        lines.push('');
        lines.push(pair[1] + '推荐（' + formatResultValue(item.type || '装备') + '）：');
        const artifacts = Array.isArray(item.list_array) && item.list_array.length
          ? item.list_array.join('、')
          : formatResultValue(item.list);
        lines.push('圣遗物：' + artifacts);
        if (item.name) lines.push('武器：' + formatResultValue(item.name));
        if (item.priority) lines.push('词条优先级：' + formatResultValue(item.priority));
        if (item.note) lines.push('说明：' + formatResultValue(item.note));
      });

      if (Array.isArray(payload.teams) && payload.teams.length) {
        lines.push('');
        lines.push('配队推荐：');
        payload.teams.forEach(function (team, index) {
          if (!team || typeof team !== 'object') return;
          lines.push((index + 1) + '. ' + formatResultValue(team.name || '推荐阵容') + '：' + formatResultValue(team.members));
          if (team.analysis) lines.push('   分析：' + formatResultValue(team.analysis));
        });
      }
      if (payload.url) {
        lines.push('');
        lines.push('详情：' + payload.url);
      }
      return lines.join('\n');
    }
    if (data && typeof data === 'object') return formatResultValue(data);
    return payload.msg || '查询成功';
  }

  async function loadSong(query, autoplay) {
    if (!musicPlayer || !musicAudio || musicLoading) return;
    query = (query || '').trim();
    musicLoading = true;
    document.querySelectorAll('[data-music-random]').forEach(function (button) {
      button.disabled = true;
    });
    if (musicName) musicName.textContent = query ? '正在搜索歌曲...' : '正在随机点歌...';
    if (musicArtist) musicArtist.textContent = query ? query : '网易云热歌榜';
    try {
      const endpoint = musicPlayer.dataset.endpoint + (query ? '&msg=' + encodeURIComponent(query) : '');
      const result = await fetchJson(endpoint);
      const response = result.response;
      const payload = result.payload;
      if (!response.ok || !payload || payload.code !== 0 || !payload.data) {
        throw new Error((payload && payload.msg) || '点歌失败');
      }
      const song = payload.data;
      if (musicName) musicName.textContent = song.name + (song.vip ? '（VIP）' : '');
      if (musicArtist) musicArtist.textContent = (song.artists || []).join(' / ') || song.album || '网易云音乐';
      const cover = musicPlayer.querySelector('[data-music-cover]');
      if (cover) {
        if (song.cover) {
          cover.src = song.cover;
          cover.hidden = false;
        } else {
          cover.hidden = true;
          cover.removeAttribute('src');
        }
      }
      const official = musicPlayer.querySelector('[data-music-official]');
      if (official) {
        official.href = song.url || 'https://music.163.com/';
        const restricted = song.vip === true || !song.play_url;
        official.hidden = !restricted;
      }
      musicAudio.src = song.play_url || '';
      musicAudio.load();
      musicLoaded = true;
      if (autoplay && song.play_url) {
        try {
          await musicAudio.play();
        } catch (error) {
          if (musicArtist) musicArtist.textContent += ' · 点击播放键播放';
        }
      }
    } catch (error) {
      if (musicName) musicName.textContent = '点歌失败，请重试';
      if (musicArtist) musicArtist.textContent = error.message || '请求失败';
    } finally {
      musicLoading = false;
      document.querySelectorAll('[data-music-random]').forEach(function (button) {
        button.disabled = false;
      });
    }
  }

  function loadRandomSong(autoplay) {
    return loadSong('', autoplay);
  }

  const musicQueryForm = document.querySelector('[data-music-query-form]');
  if (musicQueryForm) {
    musicQueryForm.addEventListener('submit', function (event) {
      event.preventDefault();
      const input = musicQueryForm.querySelector('input[name="msg"]');
      const query = input ? input.value.trim() : '';
      if (!query) return;
      loadSong(query, true);
    });
  }

  document.querySelectorAll('[data-inline-api-random]').forEach(function (button) {
    button.addEventListener('click', async function () {
      const card = button.closest('.card');
      const result = card ? card.querySelector('[data-api-result]') : null;
      button.disabled = true;
      if (result) {
        result.hidden = false;
        result.textContent = '随机查询中...';
      }
      try {
        const response = await fetchJson(button.dataset.endpoint);
        const payload = response.payload;
        if (result) {
          result.textContent = formatApiResult(payload);
          result.scrollIntoView({ block: 'nearest' });
        }
      } catch (error) {
        if (result) result.textContent = '查询失败：' + error.message;
      } finally {
        button.disabled = false;
      }
    });
  });

  document.querySelectorAll('[data-inline-api-form]').forEach(function (form) {
    form.addEventListener('submit', async function (event) {
      event.preventDefault();
      const result = form.parentElement.querySelector('[data-api-result]');
      const submitter = event.submitter || document.activeElement;
      const params = new URLSearchParams(new FormData(form));
      if (submitter && submitter.name) {
        params.append(submitter.name, submitter.value);
      }
      const buttons = form.querySelectorAll('button[type="submit"]');
      buttons.forEach(function (button) { button.disabled = true; });
      if (result) {
        result.hidden = false;
        result.textContent = '查询中...';
      }
      try {
        const endpoint = form.getAttribute('action') || '/api.php';
        const response = await fetchJson(endpoint + '?' + params.toString());
        const payload = response.payload;
        if (result) {
          result.textContent = formatApiResult(payload);
          result.scrollIntoView({ block: 'nearest' });
        }
      } catch (error) {
        if (result) result.textContent = '查询失败：' + error.message;
      } finally {
        buttons.forEach(function (button) { button.disabled = false; });
      }
    });
  });

  if (musicAudio) {
    musicAudio.addEventListener('error', function () {
      const official = musicPlayer.querySelector('[data-music-official]');
      const restricted = official && !official.hidden;
      if (musicArtist) {
        musicArtist.textContent = restricted
          ? '播放地址受限，请打开官方页面'
          : '播放失败，请重试或切换歌曲';
      }
    });
  }

  const apiMain = document.querySelector('main.wrap');
  const apiViewControls = document.querySelectorAll('a[data-api-view]');
  function setApiView(view) {
    if (!apiMain) return;
    if (view !== 'video') {
      document.querySelectorAll('[data-video-preview] video').forEach(function (video) {
        video.pause();
      });
    }
    apiMain.dataset.apiView = view;
    if (view !== 'hoyo' && musicAudio && !musicAudio.paused) {
      musicAudio.pause();
    }
    if (view === 'hoyo' && !musicLoaded && !musicLoading) {
      loadRandomSong(true);
    }
    apiViewControls.forEach(function (control) {
      const active = control.dataset.apiView === view;
      control.classList.toggle('is-active', active);
      if (active) {
        control.setAttribute('aria-current', 'true');
      } else {
        control.removeAttribute('aria-current');
      }
    });
  }
  apiViewControls.forEach(function (control) {
    control.addEventListener('click', function () {
      setApiView(control.dataset.apiView);
      if (control.hasAttribute('data-open-quote-help')) {
        const help = document.getElementById('quote-request-help');
        if (help) help.open = true;
      }
    });
  });
  setApiView(apiMain ? apiMain.dataset.apiView : 'image');
  if (window.location.hash === '#random-quote') {
    setApiView('quote');
    const help = document.getElementById('quote-request-help');
    if (help) help.open = true;
    const target = document.getElementById('random-quote');
    if (target) target.scrollIntoView({ block: 'start' });
  } else if (window.location.hash === '#groups') {
    setApiView('image');
    const target = document.getElementById('groups');
    if (target) target.scrollIntoView({ block: 'start' });
  } else if (window.location.hash === '#video-groups') {
    setApiView('video');
    const target = document.getElementById('video-groups');
    if (target) target.scrollIntoView({ block: 'start' });
  } else if (window.location.hash === '#hoyo-api') {
    setApiView('hoyo');
    const target = document.getElementById('hoyo-api');
    if (target) target.scrollIntoView({ block: 'start' });
  } else if (window.location.hash === '#music-api') {
    setApiView('music');
    const target = document.getElementById('music-api');
    if (target) target.scrollIntoView({ block: 'start' });
  }

  function quoteSourceText(kind, payload) {
    if (kind === 'anime') {
      return payload.source ? '—— ' + payload.source : '';
    }
    const origin = payload.origin ? '《' + payload.origin + '》' : '';
    const attribution = [payload.author, origin].filter(Boolean).join(' · ');
    return attribution ? '—— ' + attribution : '';
  }

  function applyQuotePayload(quoteCard, kind, payload) {
    quoteCard.dataset[kind + 'CurrentText'] = payload.content || '';
    quoteCard.dataset[kind + 'CurrentSource'] = quoteSourceText(kind, payload);
    quoteCard.dataset[kind + 'CurrentTag'] = payload.category || '';
    applyQuoteContent(quoteCard, kind);
  }

  function applyQuoteContent(quoteCard, kind) {
    const textNode = quoteCard.querySelector('[data-quote-text]');
    const sourceNode = quoteCard.querySelector('[data-quote-source]');
    const tagNode = quoteCard.querySelector('[data-quote-tag]');
    if (textNode) textNode.textContent = quoteCard.dataset[kind + 'CurrentText'] || '';
    if (sourceNode) sourceNode.textContent = quoteCard.dataset[kind + 'CurrentSource'] || '';
    if (tagNode) tagNode.textContent = quoteCard.dataset[kind + 'CurrentTag'] || '';
  }

  function applyQuoteView(quoteCard, kind) {
    const isAnime = kind === 'anime';
    quoteCard.dataset.quoteKind = kind;
    const labelNode = quoteCard.querySelector('[data-quote-label]');
    const apiLabel = quoteCard.querySelector('[data-api-label]');
    const input = quoteCard.querySelector('[data-quote-input]');
    const apiHref = isAnime ? quoteCard.dataset.animeEndpoint : quoteCard.dataset.quoteEndpoint;
    const path = isAnime ? quoteCard.dataset.animePath : quoteCard.dataset.quotePath;
    if (labelNode) labelNode.textContent = isAnime ? 'ANIME QUOTE · 动漫语录' : 'RANDOM VERSE · 随机诗句';
    if (apiLabel) apiLabel.textContent = isAnime ? '动漫语录 API' : '随机诗句 API';
    if (input) {
      input.value = path;
      input.title = apiHref;
      input.setAttribute('aria-label', isAnime ? '动漫语录 API 地址' : '随机诗句 API 地址');
      const copyBtn = input.parentElement.querySelector('[data-copy]');
      if (copyBtn) copyBtn.dataset.copy = apiHref;
    }
    const openLink = quoteCard.querySelector('.random-quote-actions .open');
    if (openLink) openLink.href = apiHref;
    const helpGet = quoteCard.querySelector('[data-help-get]');
    if (helpGet) helpGet.textContent = apiHref;
    const helpAction = quoteCard.querySelector('[data-help-action]');
    if (helpAction) helpAction.textContent = isAnime ? 'action=yulu' : 'action=quote';
    const helpFields = quoteCard.querySelector('[data-help-fields]');
    if (helpFields) helpFields.textContent = isAnime ? 'content · source · category' : 'content · origin · author · category';

    // 首次进入某视图时，用服务端渲染的初始数据初始化它的 current 缓存。
    if (!quoteCard.dataset.verseCurrentText) {
      quoteCard.dataset.verseCurrentText = quoteCard.dataset.verseText || '';
      quoteCard.dataset.verseCurrentSource = quoteCard.dataset.quoteSource || '';
      quoteCard.dataset.verseCurrentTag = quoteCard.dataset.verseTag || '';
    }
    if (!quoteCard.dataset.animeCurrentText) {
      quoteCard.dataset.animeCurrentText = quoteCard.dataset.animeText || '';
      quoteCard.dataset.animeCurrentSource = quoteCard.dataset.animeSource || '';
      quoteCard.dataset.animeCurrentTag = quoteCard.dataset.animeTag || '';
    }
    applyQuoteContent(quoteCard, kind);
  }

  document.addEventListener('click', async function (event) {
    const musicRandom = event.target.closest('[data-music-random]');
    if (musicRandom) {
      loadRandomSong(true);
      return;
    }
    const quoteKindBtn = event.target.closest('[data-quote-kind]');
    if (quoteKindBtn) {
      const quoteCard = quoteKindBtn.closest('.random-quote');
      if (!quoteCard || quoteKindBtn.classList.contains('is-active')) return;
      const kind = quoteKindBtn.dataset.quoteKind;
      quoteCard.querySelectorAll('[data-quote-kind]').forEach(function (button) {
        button.classList.toggle('is-active', button === quoteKindBtn);
      });
      applyQuoteView(quoteCard, kind);
      return;
    }
    const quoteRefresh = event.target.closest('[data-quote-refresh]');
    if (quoteRefresh) {
      const quoteCard = quoteRefresh.closest('.random-quote');
      if (!quoteCard || quoteRefresh.dataset.loading === '1' || quoteRefresh.disabled) return;
      const kind = quoteCard.dataset.quoteKind === 'anime' ? 'anime' : 'verse';
      quoteRefresh.dataset.loading = '1';
      quoteRefresh.disabled = true;
      try {
        const endpoint = kind === 'anime' ? quoteCard.dataset.animeEndpoint : quoteCard.dataset.quoteEndpoint;
        const response = await fetch(endpoint, { cache: 'no-store', credentials: 'same-origin' });
        const payload = await response.json();
        if (!payload || !payload.content) throw new Error((payload && payload.msg) || '请求失败');
        applyQuotePayload(quoteCard, kind, payload);
        quoteRefresh.title = '重新随机一句';
      } catch (error) {
        quoteRefresh.title = '加载失败，点击重试';
      } finally {
        quoteRefresh.dataset.loading = '0';
        quoteRefresh.disabled = false;
      }
      return;
    }

    const videoShuffle = event.target.closest('[data-video-shuffle]');
    if (videoShuffle) {
      const card = videoShuffle.closest('.video-card');
      const preview = card ? card.querySelector('[data-video-preview]') : null;
      const video = preview ? preview.querySelector('video') : null;
      if (!preview || !video || videoShuffle.disabled) return;
      videoShuffle.disabled = true;
      videoShuffle.classList.add('loading');
      preview.classList.add('is-loading');
      preview.classList.remove('has-error');
      video.pause();
      try {
        const response = await fetch(preview.dataset.random + '&redirect=0&_=' + Date.now(), { cache: 'no-store', credentials: 'same-origin' });
        const payload = await response.json();
        if (!response.ok || !payload || payload.code !== 0 || !payload.data || !payload.data.url) {
          throw new Error((payload && payload.msg) || '视频加载失败');
        }
        video.src = payload.data.url;
        video.load();
        const duration = preview.querySelector('[data-video-duration]');
        if (duration) {
          const seconds = Math.max(0, Math.floor(Number(payload.data.duration) || 0));
          const hours = Math.floor(seconds / 3600);
          const minutes = Math.floor(seconds % 3600 / 60);
          duration.textContent = (hours ? hours + ':' + String(minutes).padStart(2, '0') : minutes) + ':' + String(seconds % 60).padStart(2, '0');
        }
        videoShuffle.title = '已切换随机视频';
      } catch (error) {
        videoShuffle.title = '加载失败，点击重试';
      } finally {
        videoShuffle.disabled = false;
        videoShuffle.classList.remove('loading');
        preview.classList.remove('is-loading');
      }
      return;
    }

    const shuffleCard = event.target.closest('.shuffle-card');
    if (shuffleCard) {
      const card = shuffleCard.closest('.card');
      const previewLink = card ? card.querySelector('.preview a[data-random]') : null;
      if (!previewLink || previewLink.dataset.loading === '1' || shuffleCard.disabled) return;
      shuffleCard.dataset.loading = '1';
      shuffleCard.disabled = true;
      const image = previewLink.querySelector('img');
      if (image) {
        const restore = function () {
          shuffleCard.dataset.loading = '0';
          shuffleCard.disabled = false;
          image.removeEventListener('load', restore);
          image.removeEventListener('error', restore);
        };
        image.addEventListener('load', restore);
        image.addEventListener('error', restore);
      }
      previewLink.click();
      return;
    }

    const preview = event.target.closest('[data-random]');
    if (preview && !preview.hasAttribute('data-video-preview')) {
      event.preventDefault();
      if (preview.dataset.loading === '1') return;
      const image = preview.querySelector('img');
      const hint = preview.querySelector('.shuffle-hint span');
      preview.dataset.loading = '1';
      preview.classList.add('loading');
      preview.title = '正在加载随机图片';
      if (hint) hint.textContent = '加载中';

      function finish() {
        preview.dataset.loading = '0';
        preview.classList.remove('loading');
        preview.title = '点击随机换一张';
        if (hint) hint.textContent = '点击换一张';
        image.onload = null;
        image.onerror = null;
      }

      image.onload = finish;
      image.onerror = function () {
        finish();
        preview.title = '加载失败，点击重试';
        if (hint) hint.textContent = '加载失败，点击重试';
      };
      image.fetchPriority = 'high';
      try {
        const response = await fetch(preview.dataset.random + '&redirect=0&_=' + Date.now(), { cache: 'no-store', credentials: 'same-origin' });
        const payload = await response.json();
        if (!response.ok || !payload || payload.code !== 0 || !payload.data || !payload.data.url) {
          throw new Error((payload && payload.msg) || '图片加载失败');
        }
        // 同步直链到 <a href>，保证下载/另存为拿到的是当前这张图
        preview.href = payload.data.url;
        image.src = payload.data.url + (payload.data.url.indexOf('?') === -1 ? '?' : '&') + '_=' + Date.now();
      } catch (error) {
        finish();
        preview.title = '加载失败，点击重试';
        if (hint) hint.textContent = '加载失败，点击重试';
      }
      return;
    }

    const button = event.target.closest('[data-copy]');
    if (!button) return;
    try {
      await navigator.clipboard.writeText(button.dataset.copy);
      copyFeedback(button);
    } catch (error) {
      const input = button.parentElement.querySelector('input');
      input.select();
      if (document.execCommand('copy')) copyFeedback(button);
    }
  });

  const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const finePointer = window.matchMedia('(pointer: fine)').matches;
  if (!reduceMotion && finePointer) {
    const hero = document.querySelector('.hero');
    const visual = document.querySelector('.hero-visual');
    if (hero && visual) {
      hero.addEventListener('pointermove', function (event) {
        const rect = hero.getBoundingClientRect();
        const x = ((event.clientX - rect.left) / rect.width - .5) * 10;
        const y = ((event.clientY - rect.top) / rect.height - .5) * 10;
        visual.style.setProperty('--move-x', x.toFixed(2) + 'px');
        visual.style.setProperty('--move-y', y.toFixed(2) + 'px');
      });
      hero.addEventListener('pointerleave', function () {
        visual.style.setProperty('--move-x', '0px');
        visual.style.setProperty('--move-y', '0px');
      });
    }

    document.querySelectorAll('.card').forEach(function (card) {
      card.addEventListener('pointermove', function (event) {
        const rect = card.getBoundingClientRect();
        card.style.setProperty('--mouse-x', (event.clientX - rect.left) + 'px');
        card.style.setProperty('--mouse-y', (event.clientY - rect.top) + 'px');
      });
    });
  }
})();
(function () {
  const button = document.querySelector('[data-to-top]');
  if (!button) return;
  const update = function () {
    button.classList.toggle('is-visible', window.scrollY > 420);
  };
  update();
  window.addEventListener('scroll', update, { passive: true });
  button.addEventListener('click', function () {
    const smooth = !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    window.scrollTo({ top: 0, behavior: smooth ? 'smooth' : 'auto' });
  });
})();
(function () {
  const key = 'ih-welcome-seen';
  let seen = false;
  try { seen = localStorage.getItem(key) === '1'; } catch (e) {}
  if (seen) return;
  const overlay = document.getElementById('welcomeOverlay');
  if (!overlay) return;
  overlay.hidden = false;
  let closed = false;
  function close() {
    if (closed) return;
    closed = true;
    try { localStorage.setItem(key, '1'); } catch (e) {}
    overlay.classList.add('is-closing');
    window.setTimeout(function () { overlay.hidden = true; }, 200);
  }
  overlay.querySelectorAll('[data-welcome-close]').forEach(function (button) {
    button.addEventListener('click', close);
  });
  overlay.addEventListener('click', function (event) {
    if (event.target === overlay) close();
  });
  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') close();
  });
  const ok = overlay.querySelector('.welcome-ok');
  if (ok) ok.focus();
})();
</script>
</body>
</html>
