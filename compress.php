<?php

declare(strict_types=1);

require __DIR__ . '/app.php';
ih_start_session();

$store = new ImageHost();
$isAdmin = ih_is_admin();
$csrf = $isAdmin ? ih_csrf_token() : '';

function ih_hsize($bytes): string
{
    $bytes = (float)$bytes;
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    }
    if ($bytes >= 1024) {
        return number_format($bytes / 1024) . ' KB';
    }
    return (int)$bytes . ' B';
}

// 分批压缩接口：前端每次只提交一小批文件，短请求返回，避免整库一次性处理导致卡死。
if ($isAdmin && ($_GET['ajax'] ?? '') === 'process') {
    $token = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if ($token === '' || !hash_equals($csrf, $token)) {
        ih_json(419, 1, '页面已过期，请刷新后重试');
    }
    $files = json_decode((string)($_POST['files'] ?? '[]'), true);
    if (!is_array($files) || !$files) {
        ih_json(422, 1, '缺少待处理文件');
    }
    set_time_limit(120);
    @ini_set('memory_limit', '512M');
    ih_json(200, 0, 'ok', $store->compressFiles($files));
}

$report = $isAdmin ? $store->compressLibrary(true) : null;
$totals = $report['totals'] ?? ['scanned' => 0, 'oversized' => 0];
$items = $report['items'] ?? [];
$filesForJs = array_map(static function (array $it): array {
    return ['group' => $it['group'], 'rel' => $it['file'], 'size' => (int)$it['size']];
}, $items);
$threshold = (int)ih_config('compress_threshold');
$maxSide = (int)ih_config('max_side');
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="icon" href="favicon.ico" type="image/x-icon">
<meta name="robots" content="noindex,nofollow">
<title>历史图片批量压缩 · <?= ih_escape(ih_site_title()) ?></title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f3f5f9;color:#172033;font-family:Inter,"PingFang SC","Microsoft YaHei",system-ui,sans-serif;padding:30px 16px}
.wrap{max-width:960px;margin:0 auto}
h1{font-size:22px;margin:0 0 6px}
.sub{color:#7b8496;font-size:13px;margin:0 0 20px}
.card{background:#fff;border:1px solid #e5e9f0;border-radius:14px;padding:20px;margin-bottom:18px;box-shadow:0 8px 30px rgba(30,43,70,.05)}
.stats{display:flex;gap:26px;flex-wrap:wrap}
.stat b{display:block;font-size:24px}
.stat span{color:#7b8496;font-size:12px}
.btn{border:0;border-radius:10px;padding:11px 18px;background:#4263eb;color:#fff;font-size:14px;cursor:pointer}
.btn:hover{background:#3656d5}.btn:disabled{opacity:.5;cursor:not-allowed}
.btn.gray{background:#edf1f7;color:#344058}
.prog{height:8px;background:#e8ecf3;border-radius:5px;overflow:hidden;margin:16px 0 10px}
.prog i{display:block;height:100%;width:0;background:#4263eb;transition:width .2s}
.progtext{font-size:12px;color:#7b8496}
.donemsg{margin-top:12px;font-size:13px;color:#1c8a52;font-weight:600}
table{width:100%;border-collapse:collapse;font-size:12px}
th,td{text-align:left;padding:9px 10px;border-bottom:1px solid #eef1f6;white-space:nowrap}
th{color:#7b8496;font-weight:500}
td.file{white-space:normal;word-break:break-all;max-width:320px}
.tag{padding:2px 8px;border-radius:6px;font-size:11px}
.tag.pending{background:#fff4e0;color:#a8700a}
.saved{color:#1c8a52}
.notice{font-size:12px;color:#7b8496;line-height:1.7;margin:0 0 16px}
a{color:#4263eb;text-decoration:none}
</style>
</head>
<body>
<div class="wrap">
  <h1>历史图片批量压缩</h1>
  <p class="sub">扫描 imgs/ 下所有分组，对超限图片等比压缩，仅在体积确实变小时才替换原图。</p>

<?php if (!$isAdmin): ?>
  <div class="card">请先在 <a href="/admin/">管理后台</a> 登录，然后再访问本页面。</div>
<?php else: ?>
  <div class="card">
    <p class="notice">
      压缩规则：文件大于 <b><?= ih_hsize($threshold) ?></b> 或长边超过 <b><?= $maxSide ?>px</b> 的 JPG/PNG/BMP 会被处理。<br>
      GIF 跳过以保留动画；WebP 跳过重编码。按图片大小自动分批、失败自动重试，全程连续跑完无需刷新。
    </p>
    <div class="stats">
      <div class="stat"><b><?= (int)$totals['scanned'] ?></b><span>扫描图片</span></div>
      <div class="stat"><b><?= (int)$totals['oversized'] ?></b><span>超限待处理</span></div>
    </div>
    <div style="margin-top:18px">
      <?php if ((int)$totals['oversized'] > 0): ?>
      <button class="btn" id="startBtn">开始压缩（<?= (int)$totals['oversized'] ?> 张）</button>
      <?php else: ?>
      <a class="btn gray" href="compress.php" style="display:inline-block">重新扫描</a>
      <?php endif; ?>
    </div>
    <div id="progWrap" style="display:none">
      <div class="prog"><i id="progBar"></i></div>
      <div class="progtext" id="progText"></div>
      <div class="donemsg" id="doneMsg"></div>
    </div>
  </div>

  <?php if ($items): ?>
  <div class="card">
    <table>
      <thead><tr><th>分组</th><th>文件</th><th>原大小</th><th>尺寸</th><th>状态</th></tr></thead>
      <tbody>
      <?php foreach ($items as $it): ?>
        <tr>
          <td><?= htmlspecialchars($it['group']) ?></td>
          <td class="file"><?= htmlspecialchars($it['file']) ?></td>
          <td><?= ih_hsize($it['size']) ?></td>
          <td><?= (int)$it['width'] ?>×<?= (int)$it['height'] ?></td>
          <td><span class="tag pending">待压缩</span></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php else: ?>
  <div class="card">没有需要压缩的超限图片。</div>
  <?php endif; ?>
<?php endif; ?>
</div>

<script>
window.COMPRESS = <?= json_encode(['files' => $filesForJs, 'csrf' => $csrf], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
(function () {
  var cfg = window.COMPRESS || {files: [], csrf: ''};
  var startBtn = document.getElementById('startBtn');
  if (!startBtn) return;
  var total = cfg.files.length;
  var stats = {compressed: 0, failed: 0, skipped: 0, saved: 0};
  var MAX_BYTES = 12 * 1048576; // 每批原始总量上限，大图自动拆成小批甚至单张
  var MAX_COUNT = 5;            // 每批最多张数

  function fmtSize(b) {
    b = Number(b) || 0;
    if (b >= 1048576) return (b / 1048576).toFixed(2) + ' MB';
    if (b >= 1024) return Math.round(b / 1024) + ' KB';
    return b + ' B';
  }
  function sleep(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }
  function render(done) {
    document.getElementById('progBar').style.width = (total ? Math.round(done / total * 100) : 100) + '%';
    document.getElementById('progText').textContent =
      '已处理 ' + done + ' / ' + total + ' 张 · 已压缩 ' + stats.compressed +
      ' · 跳过 ' + stats.skipped + ' · 失败 ' + stats.failed + ' · 节省 ' + fmtSize(stats.saved);
  }
  async function runBatch(batch) {
    var res = await fetch('compress.php?ajax=process', {
      method: 'POST',
      credentials: 'same-origin',
      headers: {'X-CSRF-Token': cfg.csrf, 'Content-Type': 'application/x-www-form-urlencoded'},
      body: 'files=' + encodeURIComponent(JSON.stringify(batch))
    });
    var data = await res.json();
    if (data.code !== 0) throw new Error(data.msg || '处理失败');
    return data.data.stats;
  }

  startBtn.addEventListener('click', async function () {
    startBtn.disabled = true;
    document.getElementById('progWrap').style.display = 'block';
    var doneMsg = document.getElementById('doneMsg');
    doneMsg.style.color = '';
    doneMsg.textContent = '';

    // 按体积与数量动态分批：大图自动单张/小批，避免单批超时或内存溢出。
    var batches = [], cur = [], curSize = 0;
    cfg.files.forEach(function (f) {
      var s = f.size || 0;
      if (cur.length && (curSize + s > MAX_BYTES || cur.length >= MAX_COUNT)) {
        batches.push(cur); cur = []; curSize = 0;
      }
      cur.push(f); curSize += s;
    });
    if (cur.length) batches.push(cur);

    var done = 0;
    render(0);
    for (var i = 0; i < batches.length; i++) {
      var batch = batches[i], ok = false;
      // 网络抖动/超时自动重试，最多 3 次；连续失败则跳过该批，继续后续，不中断整体。
      for (var attempt = 0; attempt < 3 && !ok; attempt++) {
        try {
          var s = await runBatch(batch);
          stats.compressed += s.compressed;
          stats.failed += s.failed;
          stats.skipped += s.skipped;
          stats.saved += s.saved;
          ok = true;
        } catch (e) {
          await sleep(1200);
        }
      }
      if (!ok) stats.failed += batch.length;
      done += batch.length;
      render(done);
    }

    doneMsg.textContent = '处理结束：压缩 ' + stats.compressed + ' 张，跳过 ' + stats.skipped +
      ' 张，失败 ' + stats.failed + ' 张，节省 ' + fmtSize(stats.saved) + '。';
    if (stats.failed > 0) {
      doneMsg.style.color = '#c93a3a';
      doneMsg.textContent += ' 失败项多为超大或异常图片，可刷新后单独重试。';
    }
  });
})();
</script>
</body>
</html>
