<?php

declare(strict_types=1);

require __DIR__ . '/app.php';
ih_start_session();
header('Cache-Control: no-store');

$groups = [];
$error = '';
try {
    $store = new ImageHost();
    $groups = $store->summaries();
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
    $videoGroups = $videoStore->summaries();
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
$randomQuote = ih_random_quote();
if ($randomQuote === null) {
    $randomQuote = [
        'content'  => 'ShiJu 目录暂无诗词数据，上传 txt 后即可随机展示。',
        'origin'   => '等待数据',
        'author'   => '系统提示',
        'category' => '古诗文-待补充',
    ];
}
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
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
.sub { margin: 0; color: var(--faint); font-size: 10px; letter-spacing: 1.4px; }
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
.hero-desc { margin: 0; color: #a8aeb8; font-size: 13px; line-height: 1.9; }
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
.api-entry-row { display: grid; grid-template-columns: repeat(3, minmax(0,1fr)); gap: 14px; margin-top: 18px; }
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
[data-api-view="image"] .random-quote, [data-api-view="image"] .video-only,
[data-api-view="video"] .random-quote, [data-api-view="video"] .image-only,
[data-api-view="quote"] .image-only, [data-api-view="quote"] .video-only { display: none; }

/* quote */
.random-quote { position: relative; display: grid; gap: 20px; margin-top: 22px; padding: 28px 30px; overflow: hidden; border: 1px solid rgba(255,255,255,.09); border-radius: 24px; background: radial-gradient(circle at 8% -20%, rgba(169,156,255,.14), transparent 42%), linear-gradient(135deg, rgba(255,255,255,.045), rgba(255,255,255,.012)); box-shadow: 0 18px 50px rgba(0,0,0,.2), inset 0 1px 0 rgba(255,255,255,.035); animation: enter .65s .08s ease backwards; }
.random-quote::before { content: "“"; position: absolute; top: -50px; left: 20px; color: rgba(217,245,122,.075); font-family: Georgia, serif; font-size: 150px; line-height: 1; pointer-events: none; }
.random-quote-main { position: relative; z-index: 1; min-width: 0; }
.random-quote-kicker { display: flex; align-items: center; gap: 10px; margin-bottom: 14px; color: var(--muted); font-size: 11px; font-weight: 600; letter-spacing: 1.4px; }
.random-quote-kicker i { width: 5px; height: 5px; border-radius: 50%; background: var(--accent-2); box-shadow: 0 0 10px rgba(169,156,255,.6); }
.random-quote-tag { padding: 3px 9px; border: 1px solid rgba(255,255,255,.09); border-radius: 999px; background: rgba(255,255,255,.03); color: var(--muted); font-family: ui-monospace, SFMono-Regular, Consolas, monospace; font-size: 10px; }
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
.random-head small { color: var(--faint); font-size: 9px; letter-spacing: 1px; }
.random-actions { display: flex; gap: 8px; }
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

/* responsive */
@media (max-width: 1080px) {
  .hero { grid-template-columns: minmax(0,1fr) 280px; gap: 24px; padding: 32px; }
  .hero h2 { font-size: 32px; }
  .hero-visual { min-height: 170px; }
  .groups { grid-template-columns: repeat(2, minmax(0,1fr)); }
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
  .random-quote { gap: 18px; padding: 24px; }
  .random-quote-api { grid-template-columns: minmax(0,1fr); }
  .random-quote-api .url-row, .random-quote-actions { grid-column: 1; }
  .random-quote-actions .open, .quote-refresh { flex: 1; min-width: 0; }
}
@media (max-width: 640px) {
  .wrap { width: calc(100% - 28px); padding-top: 20px; }
  .top { align-items: flex-start; margin-bottom: 18px; padding-bottom: 16px; }
  .brand h1 { font-size: 18px; }
  .top-nav { gap: 12px; font-size: 11px; }
  .hero { display: block; min-height: 0; padding: 26px 22px; border-radius: 24px; }
  .hero::after { bottom: -18px; font-size: 84px; letter-spacing: -5px; }
  .hero h2 { margin: 12px 0 10px; font-size: 30px; }
  .hero-desc { font-size: 12px; }
  .hero-visual { display: none; }
  .api-entry-row { grid-template-columns: 1fr; gap: 10px; margin-top: 16px; }
  .api-entry-card { min-height: 68px; padding: 14px 16px; }
  .collection { display: block; margin-top: 44px; }
  .collection h2 { font-size: 28px; }
  .collection-badge { display: none; }
  .groups { grid-template-columns: 1fr; gap: 20px; }
  .preview { aspect-ratio: 4 / 3; }
  .shuffle-hint { opacity: .92; transform: none; }
  .random-quote { margin-top: 16px; padding: 22px 18px; border-radius: 20px; }
  .random-quote::before { top: -28px; font-size: 110px; }
  .random-quote blockquote { font-size: 19px; }
  .random-quote-source { font-size: 11px; }
  .footer { flex-direction: column; align-items: flex-start; gap: 8px; }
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
  .welcome-dialog { padding: 26px 22px; border-radius: 20px; }
  .welcome-dialog h2 { font-size: 22px; }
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
      <div><h1><?= ih_escape($siteTitle) ?></h1><p class="sub">IMAGE · VIDEO · QUOTE API HUB</p></div>
    </div>
    <nav class="top-nav" aria-label="页面导航">
      <span class="nav-status"><i></i>ONLINE</span>
    </nav>
  </header>

  <section class="hero" aria-labelledby="hero-title">
    <div class="hero-content">
      <div class="eyebrow"><i></i>IMAGE API · VIDEO API · QUOTE API</div>
      <h2 id="hero-title">一个接口，<br><span>取一帧，看一段，也读一句。</span></h2>
      <p class="hero-desc">上传即有固定链接，随机调用就有新内容。<br>图片、视频与诗句都是接口，让每一次请求都有新的期待。</p>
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
        <span class="api-entry-copy"><strong>图片api</strong><span>列出全部图片分组与随机图片地址</span></span>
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
        <span class="api-entry-copy"><strong>文案api</strong><span>随机诗句与接口请求说明</span></span>
      </span>
      <span class="api-entry-arrow" aria-hidden="true">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none"><path d="M5 12h14m-6-6 6 6-6 6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
      </span>
    </a>
  </nav>

  <section class="random-quote" id="random-quote" aria-labelledby="random-quote-text" data-quote-endpoint="<?= ih_escape($quoteApi) ?>">
    <div class="random-quote-main">
      <div class="random-quote-kicker"><i></i>RANDOM VERSE · 随机诗句 <span class="random-quote-tag" data-quote-tag><?= ih_escape($randomQuote['category']) ?></span></div>
      <blockquote id="random-quote-text" data-quote-text><?= ih_escape($randomQuote['content']) ?></blockquote>
      <p class="random-quote-source" data-quote-source>—— <?= ih_escape($randomQuote['author']) ?> · 《<?= ih_escape($randomQuote['origin']) ?>》</p>
    </div>
    <div class="random-quote-api">
      <div class="random-quote-api-label"><span>随机诗句 API</span><small>GET / POST · JSON · 免鉴权</small></div>
      <div class="url-row">
        <svg class="link-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m9.5 14.5 5-5m-6.8 8.3-1 1a3.5 3.5 0 0 1-5-5l4-4a3.5 3.5 0 0 1 5 0m5.6-3.6 1-1a3.5 3.5 0 0 1 5 5l-4 4a3.5 3.5 0 0 1-5 0" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
        <input value="<?= ih_escape($quotePath) ?>" title="<?= ih_escape($quoteApi) ?>" readonly aria-label="随机诗句 API 地址">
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
          <p class="quote-help-url"><span class="method">GET</span><code class="break"><?= ih_escape($quoteApi) ?></code></p>
          <p class="quote-help-url"><span class="method">POST</span><code class="break"><?= ih_escape($apiUrl) ?></code></p>
          <ul>
            <li>无需鉴权，每次请求随机返回一句。</li>
            <li>POST 使用表单提交，参数为 <code>action=quote</code>；GET 与 POST 返回格式一致。</li>
            <li>返回字段：<code>content</code><code>origin</code><code>author</code><code>category</code></li>
          </ul>
        </div>
      </details>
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
              <div class="random-head"><span>随机图片地址</span><small>GET / POST · 302</small></div>
              <div class="url-row">
                <svg class="link-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m9.5 14.5 5-5m-6.8 8.3-1 1a3.5 3.5 0 0 1-5-5l4-4a3.5 3.5 0 0 1 5 0m5.6-3.6 1-1a3.5 3.5 0 0 1 5 5l-4 4a3.5 3.5 0 0 1-5 0" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
                <input value="<?= ih_escape($group['random_url']) ?>" readonly aria-label="<?= ih_escape($group['name']) ?>随机图片地址">
                <button class="copy" type="button" data-copy="<?= ih_escape($group['random_url']) ?>">复制</button>
              </div>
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
              <div class="random-head"><span>随机视频地址</span><small>GET / POST · 302 / JSON</small></div>
              <div class="url-row">
                <svg class="link-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m9.5 14.5 5-5m-6.8 8.3-1 1a3.5 3.5 0 0 1-5-5l4-4a3.5 3.5 0 0 1 5 0m5.6-3.6 1-1a3.5 3.5 0 0 1 5 5l-4 4a3.5 3.5 0 0 1-5 0" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
                <input value="<?= ih_escape($group['random_url']) ?>" readonly aria-label="<?= ih_escape($group['name']) ?>随机视频地址">
                <button class="copy" type="button" data-copy="<?= ih_escape($group['random_url']) ?>">复制</button>
              </div>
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
<div class="welcome-overlay" id="welcomeOverlay" hidden>
  <div class="welcome-dialog" role="dialog" aria-modal="true" aria-labelledby="welcomeTitle" aria-describedby="welcomeDesc">
    <button class="welcome-close" type="button" data-welcome-close aria-label="关闭说明">×</button>
    <div class="welcome-icon" aria-hidden="true">
      <img src="favicon.ico" alt="">
    </div>
    <h2 id="welcomeTitle">欢迎来到 <?= ih_escape($siteTitle) ?></h2>
    <p id="welcomeDesc">这里提供图片、视频与随机诗句三类公开接口。上传内容后即可获得固定直链，也可以随时随机取用。</p>
    <ul class="welcome-list">
      <li><i></i><span>图片：按分组浏览封面，点击即可随机取图，地址可直接外链。</span></li>
      <li><i></i><span>视频：首页直接播放，支持随机切换并复制直链。</span></li>
      <li><i></i><span>诗句：每次请求随机返回一句，支持 GET / POST 调用。</span></li>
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
  }

  document.addEventListener('click', async function (event) {
    const quoteRefresh = event.target.closest('[data-quote-refresh]');
    if (quoteRefresh) {
      const quoteCard = quoteRefresh.closest('.random-quote');
      if (!quoteCard || quoteRefresh.dataset.loading === '1' || quoteRefresh.disabled) return;
      quoteRefresh.dataset.loading = '1';
      quoteRefresh.disabled = true;
      try {
        const response = await fetch(quoteCard.dataset.quoteEndpoint, { cache: 'no-store', credentials: 'same-origin' });
        const payload = await response.json();
        if (!payload || !payload.content) throw new Error((payload && payload.msg) || '请求失败');
        const textNode = quoteCard.querySelector('[data-quote-text]');
        const sourceNode = quoteCard.querySelector('[data-quote-source]');
        const tagNode = quoteCard.querySelector('[data-quote-tag]');
        if (textNode) textNode.textContent = payload.content;
        if (sourceNode) {
          const origin = payload.origin ? '《' + payload.origin + '》' : '';
          const attribution = [payload.author, origin].filter(Boolean).join(' · ');
          sourceNode.textContent = attribution ? '—— ' + attribution : '';
        }
        if (tagNode) tagNode.textContent = payload.category || '';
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
      image.src = preview.dataset.random + '&_=' + Date.now() + Math.random().toString(36).slice(2);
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
