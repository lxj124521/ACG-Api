<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app.php';
ih_start_session();
$loggedIn = ih_is_admin();
$scriptPath = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/admin/index.php'));
$adminBasePath = rtrim(preg_match('/\.php$/i', $scriptPath) ? dirname($scriptPath) : $scriptPath, '/');
header('Cache-Control: no-store, max-age=0');
header('Pragma: no-cache');
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="icon" href="../favicon.ico" type="image/x-icon">
<meta name="robots" content="noindex,nofollow">
<title><?= $loggedIn ? '图床管理' : '管理员登录' ?> · <?= ih_escape(ih_site_title()) ?></title>
<style>
:root{
  --bg:#f6f7fa;--card:#fff;--text:#1f2430;--text-soft:#596174;--muted:#9aa2b2;
  --line:#e9ecf2;--line-soft:#f2f4f8;
  --primary:#5b5bd6;--primary-ink:#4a4ac2;--primary-soft:#eff0ff;
  --danger:#e2574c;--danger-soft:#fef1ef;--success:#1fa97a;
  --warn-bg:#fff8e8;--warn-line:#f5dfa6;--warn-text:#8a5a00;
  --field:#fff;--subtle:#fafbfd;--soft:#f6f7fa;--on-primary:#fff;
  --scroll:#d6dbe5;--scroll-hover:#b7bfcf;--placeholder:#aeb5c3;
  --hover-bg:#f8f9fd;--switch:#eef0f5;
  --shadow-sm:0 1px 2px rgba(24,34,64,.03);
  --shadow:0 8px 28px rgba(24,34,64,.05);--shadow-lg:0 24px 60px rgba(24,34,64,.12);
  --r-sm:12px;--r:16px;--r-lg:22px;--ring:0 0 0 3px rgba(91,91,214,.14);
  color-scheme:light
}
html[data-theme="dark"]{
  --bg:#12151f;--card:#1b2030;--text:#e7ebf5;--text-soft:#aab3c8;--muted:#7b859c;
  --line:#2c3345;--line-soft:#242b3a;
  --primary:#7c7cf0;--primary-ink:#9090ff;--primary-soft:#262a4d;
  --danger:#f07b70;--danger-soft:#3a2426;--success:#37c795;
  --warn-bg:#332a18;--warn-line:#5a4a26;--warn-text:#e8c06a;
  --field:#222839;--subtle:#1f2534;--soft:#242a3b;--on-primary:#fff;
  --scroll:#3b4357;--scroll-hover:#525c74;--placeholder:#6f798f;
  --hover-bg:#252b3c;--switch:#242a3b;
  --shadow-sm:0 1px 2px rgba(0,0,0,.2);
  --shadow:0 8px 28px rgba(0,0,0,.28);--shadow-lg:0 24px 60px rgba(0,0,0,.45);
  --ring:0 0 0 3px rgba(124,124,240,.25);
  color-scheme:dark
}
*{box-sizing:border-box}
html{-webkit-text-size-adjust:100%}
body{margin:0;min-height:100vh;color:var(--text);font-size:14px;line-height:1.55;font-family:Inter,"SF Pro Display","PingFang SC","Microsoft YaHei",system-ui,-apple-system,sans-serif;-webkit-font-smoothing:antialiased;background:var(--bg)}
button,input,select{font:inherit}button{cursor:pointer}a{color:inherit;text-decoration:none}.hidden{display:none!important}
::selection{background:rgba(91,91,214,.16)}
*::-webkit-scrollbar{width:9px;height:9px}
*::-webkit-scrollbar-thumb{background:var(--scroll);border:2px solid transparent;background-clip:content-box;border-radius:9px}
*::-webkit-scrollbar-thumb:hover{background:var(--scroll-hover);background-clip:content-box}
*::-webkit-scrollbar-track{background:transparent}
.input{width:100%;border:1px solid var(--line);border-radius:var(--r-sm);padding:11px 13px;background:var(--field);color:var(--text);outline:none;transition:border-color .18s,box-shadow .18s}
.input::placeholder{color:var(--placeholder)}.input:hover{border-color:var(--scroll-hover)}
.input:focus{border-color:var(--primary);box-shadow:var(--ring)}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;border:1px solid var(--line);border-radius:var(--r-sm);padding:9px 15px;min-height:38px;background:var(--field);color:var(--text-soft);font-size:12.5px;font-weight:600;white-space:nowrap;transition:transform .15s,border-color .15s,background .15s,color .15s}
.btn:hover{border-color:var(--scroll-hover);background:var(--hover-bg);color:var(--text);transform:translateY(-1px)}.btn:active{transform:translateY(0)}
.btn.primary{border-color:var(--primary);background:var(--primary);color:var(--on-primary)}
.btn.primary:hover{border-color:var(--primary-ink);background:var(--primary-ink);color:var(--on-primary)}
.btn.danger{border-color:#f6dedb;background:var(--danger-soft);color:var(--danger)}
.btn.danger:hover{border-color:#f0c9c4;background:#fde7e4;color:#cf4338}
.btn.block{width:100%;padding:13px;min-height:46px;font-size:14px;border-radius:14px}
.btn:disabled{opacity:.45;cursor:not-allowed;transform:none!important}
.login-page{min-height:100vh;display:grid;place-items:center;padding:24px;background:var(--bg)}
.login-card{width:min(420px,100%);padding:38px 36px;background:var(--card);border:1px solid var(--line);border-radius:24px;box-shadow:var(--shadow-lg);animation:rise .45s both}
.login-logo{display:grid;place-items:center;width:52px;height:52px;border-radius:16px;margin-bottom:22px;background:var(--primary);color:#fff}
.login-card h1{font-size:23px;margin:0 0 8px;font-weight:700;letter-spacing:-.02em}.login-card p{color:var(--muted);font-size:13px;margin:0 0 26px}
.field{display:block;margin-bottom:16px}.field span{display:block;font-size:12px;font-weight:600;color:var(--text-soft);margin:0 0 8px}
.login-error{min-height:20px;color:var(--danger);font-size:12px;margin:6px 0}
.login-tip{text-align:center;color:var(--muted);font-size:11px;margin:20px 0 0;line-height:1.7}
.shell{min-height:100vh;display:grid;grid-template-columns:248px minmax(0,1fr)}
.sidebar{position:sticky;top:0;height:100vh;display:flex;flex-direction:column;overflow:hidden;padding:24px 14px 18px;background:var(--card);border-right:1px solid var(--line)}
.side-brand{display:flex;align-items:center;gap:11px;padding:0 8px 24px}
.side-brand>div:nth-child(2){min-width:0;flex:1}
.theme-toggle{display:grid;place-items:center;width:34px;height:34px;flex:none;border:1px solid var(--line);border-radius:10px;background:var(--subtle);color:var(--text-soft);cursor:pointer;transition:background .15s,color .15s,border-color .15s}
.theme-toggle:hover{background:var(--hover-bg);color:var(--primary);border-color:var(--primary)}
.theme-toggle svg{width:17px;height:17px}
.logo{display:grid;place-items:center;width:40px;height:40px;border-radius:12px;flex:none;background:var(--primary);color:#fff}
.logo img{display:block;width:100%;height:100%;object-fit:cover;border-radius:inherit}
.side-brand h1{font-size:16px;margin:0;font-weight:700;color:var(--text)}.side-brand small{display:block;color:var(--muted);font-size:10px;font-weight:600;letter-spacing:.16em;margin-top:2px}
.group-panel{display:flex;flex-direction:column;flex:1;min-height:0;margin-top:4px}
.side-label{display:flex;align-items:center;justify-content:space-between;padding:8px 12px 10px;color:var(--muted);font-size:10px;font-weight:700;letter-spacing:.16em;text-transform:uppercase}
.group-total{font-size:10px;font-weight:600;letter-spacing:0;color:#b7bfcd}
.group-search{padding:8px 11px;margin:0 4px 10px;font-size:12px;background:var(--subtle)}
.group-list{display:flex;flex-direction:column;gap:4px;flex:1;min-height:0;overflow-y:auto;padding:2px 4px 4px;margin:0 -4px}
.group-list::-webkit-scrollbar{width:6px}
.group-list::-webkit-scrollbar-thumb{background:var(--scroll);border-radius:6px}
.group-empty{padding:16px 10px;color:var(--muted);font-size:12px;text-align:center}
.group-item{display:flex;align-items:center;justify-content:space-between;gap:10px;width:100%;border:1px solid transparent;background:transparent;color:var(--text-soft);border-radius:12px;padding:10px 12px;text-align:left;font-size:13px;cursor:pointer;transition:background .18s,color .18s}
.group-item:hover{background:var(--bg);color:var(--text)}
.group-item.active{background:var(--primary-soft);color:var(--primary);font-weight:600}
.group-item .num{min-width:24px;text-align:center;padding:2px 8px;border-radius:20px;background:var(--bg);color:var(--muted);font-size:10.5px;font-weight:700}
.group-item.active .num{background:var(--card);color:var(--primary)}
.group-name{flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.group-actions{display:flex;gap:2px;flex:none;opacity:.55;transition:opacity .15s}
.group-item:hover .group-actions,.group-item:focus-within .group-actions,.group-item.active .group-actions{opacity:1}
.group-action{display:grid;place-items:center;width:24px;height:24px;padding:0;border:0;border-radius:7px;background:transparent;color:inherit;cursor:pointer;transition:background .15s,color .15s}
.group-action svg{width:14px;height:14px}
.group-action:hover{background:var(--primary-soft);color:var(--primary)}
.group-action.danger:hover{background:var(--danger-soft);color:var(--danger)}
.group-item:focus-visible{outline:2px solid var(--primary);outline-offset:-2px}
.new-group{flex:none;border-top:1px solid var(--line-soft);margin-top:10px;padding:16px 8px 4px}
.new-group h2{font-size:11px;margin:0 0 14px;color:var(--muted);font-weight:700;letter-spacing:.1em;text-transform:uppercase}
.new-group .input{background:var(--subtle);border-color:var(--line);padding:10px 11px;margin-bottom:9px;font-size:12px}
.new-group .btn{width:100%;background:var(--subtle)}
.ng-label{display:block;font-size:11px;color:var(--muted);margin:0 0 6px}
.side-bottom{flex:none;margin-top:10px;padding:14px 8px 0;display:flex;justify-content:space-between;align-items:center;border-top:1px solid var(--line-soft)}
.side-bottom a,.side-bottom button{border:0;background:none;color:var(--muted);font-size:12px;text-decoration:none;transition:color .15s}
.side-bottom a:hover,.side-bottom button:hover{color:var(--primary)}
.main{min-width:0;padding:28px 32px 56px;animation:fade .35s .05s both}
.topbar{display:flex;align-items:center;justify-content:space-between;gap:16px;margin-bottom:22px}
.title h2{font-size:25px;margin:0;font-weight:700;letter-spacing:-.025em}
.actions{display:flex;gap:9px;flex-wrap:wrap;justify-content:flex-end}
.mode-switch{display:inline-flex;background:var(--switch);border-radius:12px;padding:3px;gap:3px}
.mode-btn{border:0;background:none;color:var(--text-soft);font-size:12.5px;font-weight:600;padding:7px 16px;border-radius:9px;transition:background .18s,color .18s,box-shadow .18s;white-space:nowrap}
.mode-btn:hover{color:var(--text)}.mode-btn.active{background:var(--card);color:var(--primary);box-shadow:var(--shadow-sm)}
.sidebar .mode-switch{width:100%;margin:0 0 18px;background:var(--bg)}
.sidebar .mode-btn{flex:1;padding:8px 10px}
.topbar-left{display:flex;align-items:center;gap:14px;flex-wrap:wrap}
.panel{overflow:hidden;background:var(--card);border:1px solid var(--line);border-radius:var(--r-lg);box-shadow:var(--shadow-sm);margin-bottom:20px}
.panel-head{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:16px 20px;border-bottom:1px solid var(--line-soft)}
.panel-head h3{display:flex;align-items:center;gap:9px;font-size:14px;margin:0;font-weight:700}
.panel-head h3::before{content:"";width:7px;height:7px;border-radius:50%;background:var(--primary)}
.panel-head small{color:var(--muted);font-size:11.5px}
.upload-body{padding:20px}
.drop{display:flex;align-items:center;justify-content:space-between;gap:20px;min-height:104px;border:1.5px dashed var(--scroll);border-radius:var(--r);background:linear-gradient(135deg,var(--subtle),var(--soft));transition:border-color .2s,background .2s,transform .2s,box-shadow .2s;cursor:pointer;text-align:left;padding:20px 24px}
.drop:hover,.drop.dragging{border-color:var(--primary);background:var(--primary-soft);box-shadow:0 6px 22px rgba(91,91,214,.1)}
.drop.dragging{transform:scale(1.005)}
.drop-main{display:flex;align-items:center;gap:16px;min-width:0}
.drop-icon{display:grid;place-items:center;width:54px;height:54px;border-radius:16px;flex:none;background:var(--card);color:var(--primary);box-shadow:var(--shadow-sm)}
.drop:hover .drop-icon{transform:translateY(-3px)}.drop-icon svg{transition:transform .2s}
.drop-copy{min-width:0}
.drop strong{display:block;font-size:15px;margin-bottom:5px;font-weight:650}
.drop-copy>span{display:block;font-size:12px;color:var(--muted)}
.drop-cta{flex:none;padding:10px 20px;border-radius:10px;background:var(--primary);color:#fff;font-size:13px;font-weight:600;box-shadow:0 6px 16px rgba(91,91,214,.22);transition:background .15s,transform .15s}
.drop:hover .drop-cta{background:var(--primary-ink);transform:translateY(-1px)}
.upload-options{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-top:14px;color:var(--muted);font-size:12px}
.check{display:flex;align-items:center;gap:8px;cursor:pointer;user-select:none}.check input{accent-color:var(--primary);width:15px;height:15px}
.queue{margin-top:14px;display:flex;flex-direction:column;gap:8px}
.queue-item{display:grid;grid-template-columns:minmax(0,1fr) 84px;gap:10px;padding:10px 13px;background:var(--subtle);border:1px solid var(--line-soft);border-radius:12px;font-size:12px;animation:rise .25s both}
.queue-name{white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-weight:500}.queue-name a{color:var(--primary);font-weight:600}
.queue-status{color:var(--muted);text-align:right;white-space:nowrap}
.queue-item.error .queue-status{color:var(--danger)}.queue-item.done .queue-status{color:var(--success)}
.progress{grid-column:1/-1;height:5px;background:var(--line);border-radius:6px;overflow:hidden}
.progress i{display:block;width:0;height:100%;border-radius:6px;background:var(--primary);transition:width .15s}
.library-tools{display:flex;align-items:center;gap:9px;flex-wrap:wrap;padding:13px 20px;border-bottom:1px solid var(--line-soft)}
.search{width:min(260px,100%);padding:9px 12px}.tool-spacer{flex:1}
.view-switch{display:inline-flex;align-items:center;gap:2px;background:var(--switch);border-radius:12px;padding:3px}
.view-btn{display:inline-flex;align-items:center;gap:5px;border:0;background:transparent;color:var(--text-soft);font-size:12px;font-weight:600;padding:6px 10px;border-radius:9px;transition:background .18s,color .18s}
.view-btn:hover{color:var(--text)}.view-btn.active{background:var(--card);color:var(--primary);box-shadow:var(--shadow-sm)}
.view-btn svg{width:14px;height:14px;flex:none}
.images{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:16px;padding:20px}
.image-card{position:relative;min-width:0;animation:rise .3s both}
.thumb{position:relative;display:block;aspect-ratio:1/1;overflow:hidden;border:1px solid var(--line);border-radius:var(--r);background:var(--soft);cursor:zoom-in;transition:transform .25s,box-shadow .25s}
.thumb::after{content:"";position:absolute;inset:0;background:linear-gradient(to top,rgba(20,26,46,.16),transparent 45%);opacity:0;transition:opacity .25s;pointer-events:none}
.thumb:hover{transform:translateY(-3px);box-shadow:0 12px 24px rgba(24,34,64,.12)}.thumb:hover::after{opacity:1}
.thumb img{width:100%;height:100%;object-fit:cover;display:block;transition:transform .4s}.thumb:hover img{transform:scale(1.05)}
.thumb video{width:100%;height:100%;object-fit:contain;display:block;background:#151a26;cursor:pointer}
.video-thumb::after,.video-thumb:hover::after{opacity:0}
.video-play-hint{position:absolute;top:50%;left:50%;display:flex;align-items:center;gap:6px;padding:8px 12px;border:1px solid rgba(255,255,255,.2);border-radius:999px;background:rgba(20,24,36,.72);color:#fff;font-size:11px;font-weight:600;white-space:nowrap;transform:translate(-50%,-50%);transition:opacity .2s,visibility .2s;pointer-events:none}
.video-thumb.is-playing .video-play-hint,.video-thumb.is-loading .video-play-hint{visibility:hidden;opacity:0}
.video-thumb.has-error .video-play-hint{visibility:visible;opacity:1}
.video-thumb .video-duration{top:8px;right:8px;bottom:auto}
.video-duration{position:absolute;right:8px;bottom:8px;padding:2px 6px;border-radius:6px;background:rgba(20,24,36,.78);color:#fff;font-size:10px;font-variant-numeric:tabular-nums;pointer-events:none}
.image-card input[type=checkbox]{position:absolute;top:10px;left:10px;width:17px;height:17px;accent-color:var(--primary);z-index:2;cursor:pointer;filter:drop-shadow(0 1px 3px rgba(0,0,0,.25))}
.image-info{padding:9px 2px 2px}
.image-name{font-size:11.5px;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-bottom:5px}
.image-meta{display:flex;justify-content:space-between;gap:6px;font-size:10px;color:var(--muted)}
.image-actions{display:flex;gap:12px;margin-top:8px;padding-top:8px;border-top:1px solid var(--line-soft)}
.image-actions button{border:0;background:none;padding:0;font-size:10.5px;font-weight:600;color:var(--primary);transition:opacity .15s}
.image-actions button:hover{opacity:.7}.image-actions button.del{color:var(--danger)}
.empty-grid{grid-column:1/-1;text-align:center;padding:56px 10px;color:var(--muted);font-size:13px}
.pager{display:flex;align-items:center;justify-content:center;gap:14px;padding:0 20px 20px;color:var(--muted);font-size:12px}
.pager .btn{min-width:86px}
.images.list-view{display:flex;flex-direction:column;gap:8px;padding:16px 20px}
.list-view .image-card{display:flex;align-items:center;gap:14px;padding:8px 12px;background:var(--card);border:1px solid var(--line);border-radius:14px;transition:border-color .15s,background .15s}
.list-view .image-card:hover{border-color:var(--scroll-hover);background:var(--hover-bg)}
.list-view .image-card input[type=checkbox]{position:static;flex:none;width:16px;height:16px;filter:none}
.list-view .thumb{width:76px;height:76px;aspect-ratio:auto;flex:none;border-radius:10px;box-shadow:none}
.list-view .thumb:hover,.list-view .thumb:hover img{transform:none}
.list-view .thumb::after,.list-view .video-play-hint,.list-view .video-duration{display:none}
.list-view .image-info{display:flex;align-items:center;gap:14px;flex:1;min-width:0;padding:0;margin:0}
.list-view .image-name{flex:1;min-width:0;margin:0;font-size:13px}
.list-view .image-meta{flex:none;gap:14px;min-width:160px;font-size:11px}
.list-view .image-actions{flex:none;gap:14px;margin:0;padding:0;border:0}
.list-view .image-actions button{font-size:11.5px}
@media(max-width:650px){.list-view .image-meta{display:none}.list-view .image-card{gap:10px;padding:8px 10px}.list-view .image-actions{gap:10px}}
.modal{position:fixed;inset:0;display:grid;place-items:center;padding:20px;background:rgba(24,30,48,.42);backdrop-filter:blur(3px);z-index:30;animation:fade .15s both}
.modal-card{width:min(440px,100%);padding:26px;background:var(--card);border:1px solid var(--line);border-radius:var(--r-lg);box-shadow:var(--shadow-lg);animation:rise .25s both}
.modal-card h3{margin:0 0 8px;font-size:19px;letter-spacing:-.01em}
.modal-desc{color:var(--muted);font-size:12px;margin:0 0 18px}
.modal-desc code{padding:2px 7px;border-radius:6px;background:var(--primary-soft);color:var(--primary);font-size:11px}
.rename-warn{padding:11px 13px;margin-bottom:14px;border:1px solid var(--warn-line);border-radius:12px;background:var(--warn-bg);color:var(--warn-text);font-size:11px;line-height:1.7}
.rename-warn code{background:var(--field);padding:1px 5px;border-radius:4px}
.inline-field{display:flex;align-items:center;gap:12px}
.inline-field>span{flex:none;width:52px;margin:0}
.name-field{display:flex;align-items:center;gap:9px;flex:1;min-width:0}
.name-field .input{flex:1;width:auto;min-width:0;padding-right:13px}
.name-ext{flex:none;padding:0;color:var(--text-soft);font-size:13px;font-weight:500;white-space:nowrap}
.name-ext:empty{display:none}
.modal-actions{display:flex;justify-content:flex-end;gap:10px;margin-top:8px}
.confirm-card h3{display:flex;align-items:center;gap:10px}
.confirm-card h3::before{content:"!";display:grid;place-items:center;width:26px;height:26px;flex:none;border-radius:50%;background:var(--danger-soft);color:var(--danger);font-size:15px;font-weight:800}
.confirm-error{padding:9px 12px;margin-bottom:14px;border:1px solid #f6d0cc;border-radius:10px;background:var(--danger-soft);color:var(--danger);font-size:12px;line-height:1.6}
.toast{position:fixed;right:26px;bottom:26px;display:flex;align-items:center;gap:10px;max-width:min(420px,85vw);padding:12px 17px;background:#242b3d;color:#fff;border-radius:14px;box-shadow:0 16px 36px rgba(24,30,48,.2);font-size:13px;font-weight:500;opacity:0;transform:translateY(14px) scale(.97);pointer-events:none;transition:.28s;z-index:50}
.toast::before{content:"";width:7px;height:7px;flex:none;border-radius:50%;background:#4ade9f;box-shadow:0 0 0 4px rgba(74,222,159,.15)}
.toast.show{opacity:1;transform:translateY(0) scale(1)}
.toast.error{background:#9d3a34}.toast.error::before{background:#ffb4b4;box-shadow:0 0 0 4px rgba(255,180,180,.15)}
.ctx-menu{position:fixed;z-index:60;min-width:182px;padding:6px;background:var(--card);border:1px solid var(--line);border-radius:14px;box-shadow:var(--shadow-lg);animation:ctxIn .12s both}
.ctx-title{padding:8px 10px 7px;margin-bottom:5px;border-bottom:1px solid var(--line-soft);color:var(--muted);font-size:10px;font-weight:700;letter-spacing:.08em;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.ctx-item{display:flex;align-items:center;gap:9px;width:100%;border:0;border-radius:9px;background:none;padding:9px 10px;color:var(--text-soft);font-size:12px;text-align:left;transition:background .12s,color .12s}
.ctx-item:hover,.ctx-item:focus-visible{background:var(--primary-soft);color:var(--primary);outline:none}
.ctx-item.danger:hover,.ctx-item.danger:focus-visible{background:var(--danger-soft);color:var(--danger)}
.ctx-item svg{width:15px;height:15px;flex:none;opacity:.75}
.ctx-sep{height:1px;margin:5px 6px;background:var(--line-soft)}
.preview-modal{background:rgba(18,22,34,.86);z-index:40}
.preview-stage{display:grid;place-items:center;max-width:min(92vw,1400px);max-height:86vh;padding:12px}
.preview-stage img,.preview-stage video{display:block;max-width:100%;max-height:82vh;object-fit:contain;border-radius:14px;box-shadow:0 24px 70px rgba(0,0,0,.4)}
.preview-stage video{background:#0e121c}
.preview-close{position:fixed;top:22px;right:26px;width:40px;height:40px;display:grid;place-items:center;border:1px solid rgba(255,255,255,.2);border-radius:12px;background:rgba(255,255,255,.1);color:#fff;font-size:24px;line-height:1;cursor:pointer;transition:background .15s}
.preview-close:hover{background:rgba(255,255,255,.2)}
.preview-nav{position:fixed;top:50%;transform:translateY(-50%);width:44px;height:44px;display:grid;place-items:center;border:1px solid rgba(255,255,255,.2);border-radius:12px;background:rgba(255,255,255,.1);color:#fff;font-size:28px;line-height:1;cursor:pointer;transition:background .15s,opacity .15s;z-index:1}
.preview-nav:hover{background:rgba(255,255,255,.2)}
.preview-nav:disabled{opacity:.25;cursor:not-allowed}
.preview-nav.prev{left:24px}.preview-nav.next{right:24px}
.preview-caption{max-width:min(92vw,1400px);margin-top:12px;color:rgba(255,255,255,.75);font-size:12px;text-align:center;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
@keyframes ctxIn{from{opacity:0;transform:scale(.96) translateY(-4px)}to{opacity:1;transform:none}}
@keyframes rise{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:none}}
@keyframes fade{from{opacity:0}to{opacity:1}}
@media(max-width:1180px){.images{grid-template-columns:repeat(4,minmax(0,1fr))}}
@media(max-width:980px){.images{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:850px){.shell{grid-template-columns:216px minmax(0,1fr)}.main{padding:24px 20px}.topbar{align-items:flex-start;flex-direction:column}.actions{justify-content:flex-start}}
@media(max-width:650px){.shell{display:block}.sidebar{position:relative;height:auto;padding:16px}.side-brand{padding-bottom:12px}.sidebar .mode-switch{margin-bottom:10px}.group-panel{display:block;overflow:hidden}.side-label,.group-search,.new-group{display:none}.group-list{flex-direction:row;overflow-x:auto;overflow-y:hidden;padding:2px 0 6px;margin:0}.group-item{width:auto;flex:none;gap:8px}.side-bottom{position:absolute;right:18px;top:20px;margin:0;padding:0;border:0;gap:12px}.main{padding:18px 14px 40px}.images{grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;padding:14px}.library-tools{padding:12px 14px}.search{width:100%}.tool-spacer{display:none}.upload-body{padding:14px}.drop{min-height:0;gap:12px;padding:16px}.drop-icon{width:44px;height:44px}.drop strong{font-size:13px}.drop-cta{padding:9px 14px;font-size:12px}.upload-options{align-items:flex-start;flex-direction:column}.actions .btn{padding:9px 11px;font-size:11px}.title h2{font-size:22px}}
@media(prefers-reduced-motion:reduce){*{animation:none!important;transition:none!important}}
</style>
<script>
try{var ihTheme=localStorage.getItem('imagehost_theme');if(ihTheme==='dark'||ihTheme==='light')document.documentElement.dataset.theme=ihTheme;}catch(e){}
</script>
</head>
<body>
<?php if (!$loggedIn): ?>
<main class="login-page">
  <form class="login-card" id="loginForm">
    <div class="login-logo"><svg width="25" height="25" viewBox="0 0 24 24" fill="none"><rect x="3" y="4" width="18" height="16" rx="3" stroke="currentColor" stroke-width="1.8"/><circle cx="8.5" cy="9" r="1.5" fill="currentColor"/><path d="m5 17 4.5-4.5 3.2 3 2.3-2.3 4 3.8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></div>
    <h1>图床管理后台</h1><p>登录后管理独立分组、上传与图片</p>
    <label class="field"><span>管理员密码</span><input class="input" id="password" type="password" autocomplete="current-password" required autofocus></label>
    <div class="login-error" id="loginError"></div>
    <button class="btn primary block" type="submit">登录</button>
    <p class="login-tip">密码位于根目录 config.php，部署后请及时修改</p>
  </form>
</main>
<?php else: ?>
<div class="shell">
  <aside class="sidebar">
    <div class="side-brand"><div class="logo"><img src="../favicon.ico" alt=""></div><div><h1>图床管理</h1><small>IMAGE HOST</small></div><button type="button" class="theme-toggle" id="themeToggle" title="切换白天/黑夜模式" aria-label="切换白天/黑夜模式"></button></div>
    <div class="mode-switch" id="modeSwitch" role="tablist" aria-label="切换媒体类型">
      <button type="button" class="mode-btn active" data-mode="image" role="tab" aria-selected="true">图片</button>
      <button type="button" class="mode-btn" data-mode="video" role="tab" aria-selected="false">视频</button>
    </div>
    <div class="group-panel">
      <div class="side-label"><span>全部分组</span><span class="group-total" id="groupTotal"></span></div>
      <input class="input group-search" id="groupSearch" type="search" placeholder="搜索分组…" autocomplete="off" aria-label="搜索分组">
      <nav class="group-list" id="groupList"></nav>
    </div>
    <form class="new-group" id="newGroupForm">
      <h2>创建独立分组</h2>
      <label class="ng-label">显示名称（可中文）</label>
      <input class="input" name="name" placeholder="如：原 / 手机壁纸" maxlength="120">
      <label class="ng-label">访问路径（英文，决定图片链接）</label>
      <input class="input" name="id" placeholder="如：yuan → /imgs/yuan" pattern="[a-zA-Z0-9][a-zA-Z0-9_\-]{0,31}" required>
      <button class="btn" type="submit">创建分组</button>
    </form>
    <div class="side-bottom"><a href="/" target="_blank">查看首页</a><button id="logoutBtn" type="button">退出</button></div>
  </aside>

  <main class="main">
    <header class="topbar">
      <div class="topbar-left">
        <div class="title"><h2 id="currentName">加载中…</h2></div>
      </div>
    </header>

    <section class="panel">
      <div class="panel-head"><h3 id="uploadTitle">上传图片</h3><small id="uploadSummary">支持 JPG / PNG / GIF / WebP / BMP</small></div>
      <div class="upload-body">
        <div class="drop" id="dropZone" tabindex="0">
          <div class="drop-main">
            <div class="drop-icon"><svg width="26" height="26" viewBox="0 0 24 24" fill="none"><path d="M12 16V4m0 0L7.5 8.5M12 4l4.5 4.5M5 14v4a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></div>
            <div class="drop-copy"><strong id="dropTitle">拖拽图片到这里，或点击选择</strong><span id="dropDesc">支持多选、粘贴上传，多文件并发传输</span></div>
          </div>
          <span class="drop-cta">选择文件</span>
        </div>
        <input id="fileInput" type="file" accept="image/jpeg,image/png,image/gif,image/webp,image/bmp" multiple hidden>
        <div class="upload-options"><label class="check"><input id="compressCheck" type="checkbox" checked> 上传前浏览器压缩（减少流量，GIF 保持原图）</label><span id="parallelText"></span></div>
        <div class="queue" id="queue"></div>
      </div>
    </section>

    <section class="panel">
      <div class="panel-head"><h3 id="libraryTitle">图片库</h3><small id="libraryTotal">0 张图片</small></div>
      <div class="library-tools"><input class="input search" id="searchInput" placeholder="搜索当前分组…"><div class="view-switch" id="viewSwitch" role="group" aria-label="切换视图"><button type="button" class="view-btn active" data-view="grid" aria-pressed="true" title="网格视图"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1.6" stroke="currentColor" stroke-width="1.8"/><rect x="14" y="3" width="7" height="7" rx="1.6" stroke="currentColor" stroke-width="1.8"/><rect x="3" y="14" width="7" height="7" rx="1.6" stroke="currentColor" stroke-width="1.8"/><rect x="14" y="14" width="7" height="7" rx="1.6" stroke="currentColor" stroke-width="1.8"/></svg>网格</button><button type="button" class="view-btn" data-view="list" aria-pressed="false" title="列表视图"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M8 6h13M8 12h13M8 18h13" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><circle cx="4" cy="6" r="1.3" fill="currentColor"/><circle cx="4" cy="12" r="1.3" fill="currentColor"/><circle cx="4" cy="18" r="1.3" fill="currentColor"/></svg>列表</button></div><div class="tool-spacer"></div><button class="btn" id="selectAllBtn">全选本页</button><button class="btn danger" id="deleteSelectedBtn">删除所选</button><button class="btn" id="refreshBtn">刷新</button></div>
      <div class="images" id="imageGrid"><div class="empty-grid">正在加载…</div></div>
      <div class="pager"><button class="btn" id="prevBtn">上一页</button><span id="pageText">1 / 1</span><button class="btn" id="nextBtn">下一页</button></div>
    </section>
  </main>
</div>
<div class="ctx-menu hidden" id="groupMenu" role="menu" aria-label="分组操作">
  <div class="ctx-title" id="groupMenuTitle"></div>
  <button type="button" class="ctx-item" data-action="open" role="menuitem"><svg viewBox="0 0 24 24" fill="none"><path d="M5 12h14m-6-6 6 6-6 6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>切换到该分组</button>
  <button type="button" class="ctx-item" data-action="rename" role="menuitem"><svg viewBox="0 0 24 24" fill="none"><path d="m4 20 4.2-1 10-10a2.1 2.1 0 0 0-3-3l-10 10L4 20Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg>重命名分组</button>
  <div class="ctx-sep"></div>
  <button type="button" class="ctx-item danger" data-action="delete" role="menuitem"><svg viewBox="0 0 24 24" fill="none"><path d="M4 7h16M9 7V5h6v2m-8 0 1 13h8l1-13" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>删除分组</button>
</div>
<div class="ctx-menu hidden" id="imageMenu" role="menu" aria-label="图片操作">
  <div class="ctx-title" id="imageMenuTitle"></div>
  <button type="button" class="ctx-item" data-action="open" role="menuitem"><svg viewBox="0 0 24 24" fill="none"><path d="M14 4h6v6M20 4l-9 9M10 10H6a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2v-4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>打开原图</button>
  <button type="button" class="ctx-item" data-action="rename" role="menuitem"><svg viewBox="0 0 24 24" fill="none"><path d="m4 20 4.2-1 10-10a2.1 2.1 0 0 0-3-3l-10 10L4 20Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg>重命名</button>
  <button type="button" class="ctx-item" data-action="copy" role="menuitem"><svg viewBox="0 0 24 24" fill="none"><rect x="9" y="9" width="11" height="11" rx="2" stroke="currentColor" stroke-width="1.8"/><path d="M15 6V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h1" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>复制链接</button>
  <button type="button" class="ctx-item" data-action="markdown" role="menuitem"><svg viewBox="0 0 24 24" fill="none"><path d="m9 8-4 4 4 4m6-8 4 4-4 4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>复制 Markdown</button>
  <button type="button" class="ctx-item" data-action="download" role="menuitem"><svg viewBox="0 0 24 24" fill="none"><path d="M12 4v11m0 0 4-4m-4 4-4-4M5 19h14" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>下载图片</button>
  <div class="ctx-sep"></div>
  <button type="button" class="ctx-item danger" data-action="delete" role="menuitem"><svg viewBox="0 0 24 24" fill="none"><path d="M4 7h16M9 7V5h6v2m-8 0 1 13h8l1-13" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>删除图片</button>
</div>
<div class="modal hidden" id="renameModal">
  <form class="modal-card" id="renameForm">
    <h3>重命名分组</h3>
    <p class="modal-desc">当前访问路径：<code id="renameOldId"></code></p>
    <label class="field"><span>显示名称（可中文，留空则与路径一致）</span><input class="input" id="renameName" autocomplete="off"></label>
    <label class="field"><span id="renameIdHint">访问路径（英文，决定文件夹名与图片链接）</span><input class="input" id="renameNewId" pattern="[a-zA-Z0-9][a-zA-Z0-9_\-]{0,31}" required autocomplete="off"></label>
    <div class="rename-warn">修改访问路径后，该分组下所有图片链接 <code>/imgs/旧路径/…</code> 及随机图地址 <code>/api.php?旧路径</code> 将失效，请及时更新外部引用。</div>
    <div class="modal-actions"><button type="button" class="btn" id="renameCancel">取消</button><button type="submit" class="btn primary">确认重命名</button></div>
  </form>
</div>
<div class="modal hidden preview-modal" id="previewModal" role="dialog" aria-modal="true" aria-label="媒体预览">
  <button type="button" class="preview-close" id="previewClose" aria-label="关闭预览">×</button>
  <button type="button" class="preview-nav prev" id="previewPrev" aria-label="上一个">‹</button>
  <button type="button" class="preview-nav next" id="previewNext" aria-label="下一个">›</button>
  <div class="preview-stage" id="previewStage"></div>
  <div class="preview-caption" id="previewCaption"></div>
</div>
<div class="modal hidden" id="mediaRenameModal">
  <form class="modal-card" id="mediaRenameForm">
    <h3>重命名<span id="mediaRenameType">文件</span></h3>
    <p class="modal-desc">当前名称：<code id="mediaRenameOld"></code></p>
    <label class="field inline-field"><span>新名称</span><div class="name-field"><input class="input" id="mediaRenameName" maxlength="240" required autocomplete="off"><span class="name-ext" id="mediaRenameExt"></span></div></label>
    <div class="rename-warn">修改后文件名与访问链接都会改变，原链接将失效，请及时更新外部引用。</div>
    <div class="modal-actions"><button type="button" class="btn" id="mediaRenameCancel">取消</button><button type="submit" class="btn primary">确认重命名</button></div>
  </form>
</div>
<div class="modal hidden" id="confirmModal" role="alertdialog" aria-modal="true" aria-labelledby="confirmTitle">
  <div class="modal-card confirm-card">
    <h3 id="confirmTitle"></h3>
    <p class="modal-desc" id="confirmDesc"></p>
    <label class="field hidden" id="confirmField"><span id="confirmLabel"></span><input class="input" id="confirmInput" autocomplete="off" spellcheck="false"></label>
    <div class="confirm-error hidden" id="confirmError"></div>
    <div class="modal-actions"><button type="button" class="btn" id="confirmCancel">取消</button><button type="button" class="btn danger" id="confirmOk"></button></div>
  </div>
</div>
<?php endif; ?>
<div class="toast" id="toast"></div>
<script>
window.IMAGEHOST=<?= json_encode([
    'loggedIn' => $loggedIn,
    'apiUrl' => $adminBasePath . '/../api.php',
    'csrf' => $loggedIn ? ih_csrf_token() : '',
    'maxSide' => (int)ih_config('max_side'),
    'threshold' => (int)ih_config('compress_threshold'),
    'parallel' => max(1, min(6, (int)ih_config('upload_parallel'))),
    'maxVideoSize' => round((int)ih_config('max_video_size') / 1048576) . ' MB',
    'maxVideoBytes' => (int)ih_config('max_video_size'),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
</script>
<script src="<?= ih_escape($adminBasePath) ?>/admin.js?v=20261213l"></script>
</body>
</html>
