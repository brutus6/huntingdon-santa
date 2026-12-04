<?php
// Gallery approval page (PIN). Pending uploads live privately in update/data/gallery-pending/.
// Approve: moves the file to gallery/media/ (public) and adds it to gallery/media/items.json.
// Reject: deletes it. Remove: takes an approved item off the site and deletes it.
declare(strict_types=1);
require __DIR__ . '/lib.php';
date_default_timezone_set('Europe/London');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');

$cfg = is_file(__DIR__ . '/config.php') ? require __DIR__ . '/config.php' : null;
santa_session();
$loginError = '';
if (isset($_POST['pin']) && !santa_accounts_exist()) {
    if (is_array($cfg) && password_verify((string) $_POST['pin'], (string) ($cfg['pin_hash'] ?? ''))) {
        $_SESSION['santa_ok'] = time(); $_SESSION['santa_pin'] = 1;
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    } else {
        $loginError = 'Wrong PIN.';
    }
}
$ok = santa_is_admin($cfg);
if ($ok && empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));

$pendingDir = __DIR__ . '/data/gallery-pending';
$mediaDir = dirname(__DIR__) . '/gallery/media';
$itemsFile = $mediaDir . '/items.json';
$reportsFile = __DIR__ . '/data/gallery-reports.json';
santa_private_dir(__DIR__ . '/data');
santa_private_dir($pendingDir);
santa_media_dir($mediaDir);
$validId = fn($id) => (bool) preg_match('~^\d{8}-\d{6}-[0-9a-f]{8}$~', (string) $id);

// Show a pending file (only when logged in)
if ($ok && isset($_GET['file']) && $validId($_GET['file'])) {
    $meta = json_decode((string) @file_get_contents("$pendingDir/{$_GET['file']}.json"), true);
    $name = !empty($_GET['thumb']) && !empty($meta['thumb']) ? $meta['thumb'] : ($meta['file'] ?? '');
    $path = "$pendingDir/" . basename((string) $name);
    if (!$meta || !is_file($path)) { http_response_code(404); exit; }
    $types = ['jpg' => 'image/jpeg', 'mp4' => 'video/mp4', 'mov' => 'video/quicktime', 'webm' => 'video/webm', 'm4v' => 'video/mp4'];
    header('Content-Type: ' . ($types[pathinfo($path, PATHINFO_EXTENSION)] ?? 'application/octet-stream'));
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit;
}

$notice = '';
if ($ok && isset($_POST['action'], $_POST['id']) && hash_equals((string) ($_SESSION['csrf'] ?? ''), (string) ($_POST['csrf'] ?? '')) && $validId($_POST['id'])) {
    $id = (string) $_POST['id'];
    $metaFile = "$pendingDir/$id.json";
    $meta = json_decode((string) @file_get_contents($metaFile), true);
    if ($_POST['action'] === 'approve' && $meta) {
        $moved = @rename("$pendingDir/{$meta['file']}", "$mediaDir/{$meta['file']}");
        if ($moved && !empty($meta['thumb'])) @rename("$pendingDir/{$meta['thumb']}", "$mediaDir/{$meta['thumb']}");
        if ($moved) {
            santa_json_update($itemsFile, function (array &$items) use ($meta) {
                array_unshift($items, [
                    'id' => $meta['id'], 'type' => $meta['type'], 'src' => $meta['file'], 'thumb' => $meta['thumb'],
                    'round' => $meta['round'], 'name' => $meta['name'], 'message' => $meta['message'], 'date' => substr($meta['uploaded'], 0, 10),
                ]);
            });
            $meta['approved'] = date('c');
            @file_put_contents(__DIR__ . '/data/gallery-approved.log', json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
            @unlink($metaFile);
            $notice = '✅ Approved: it is on the gallery now.';
        } else {
            $notice = '❌ Could not move the file. Please try again.';
        }
    } elseif ($_POST['action'] === 'reject' && $meta) {
        foreach ([$meta['file'], $meta['thumb'] ?? null, "$id.json"] as $f) if ($f) @unlink("$pendingDir/$f");
        $notice = '🗑️ Rejected and deleted.';
    } elseif ($_POST['action'] === 'keep') { // report dismissed: show it again
        santa_json_update($itemsFile, function (array &$items) use ($id) { foreach ($items as &$it) if (($it['id'] ?? '') === $id) unset($it['hidden']); });
        santa_json_update($reportsFile, function (array &$r) use ($id) { if (isset($r[$id])) { $r[$id]['open'] = false; $r[$id]['kept'] = date('c'); } });
        $notice = '✅ Kept: it is back on the gallery.';
    } elseif ($_POST['action'] === 'remove') {
        $removed = santa_json_update($itemsFile, function (array &$items) use ($id) {
            foreach ($items as $i => $it) if (($it['id'] ?? '') === $id) { array_splice($items, $i, 1); return $it; }
            return null;
        });
        santa_json_update($reportsFile, function (array &$r) use ($id) { if (isset($r[$id])) { $r[$id]['open'] = false; $r[$id]['removed'] = date('c'); } });
        if ($removed) {
            foreach ([$removed['src'], $removed['thumb'] ?? null] as $f) if ($f) @unlink("$mediaDir/" . basename($f));
            $notice = '🗑️ Removed from the gallery and deleted.';
        }
    }
}

$pending = [];
if ($ok) {
    foreach (glob("$pendingDir/*.json") ?: [] as $f) if ($m = json_decode((string) file_get_contents($f), true)) $pending[] = $m;
    usort($pending, fn($a, $b) => strcmp($a['id'], $b['id']));
}
$approved = $ok ? (json_decode((string) @file_get_contents($itemsFile), true) ?: []) : [];
$reports = $ok ? (json_decode((string) @file_get_contents($reportsFile), true) ?: []) : [];
$reported = array_values(array_filter($approved, fn($it) => !empty($reports[$it['id']]['open'])));
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
?><!doctype html>
<html lang="en-GB"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow"><title>Gallery approvals | Huntingdon Santa</title>
<style>
  body { margin: 0; font: 15px/1.45 system-ui, sans-serif; background: #f6ede2; color: #2a1a14; }
  main { max-width: 760px; margin: 0 auto; padding: 16px; }
  h1 { color: #7d0b15; margin: 6px 0 12px; } h2 { color: #7d0b15; margin: 22px 0 8px; }
  .card { background: #fff; border-radius: 14px; padding: 14px; margin: 12px 0; box-shadow: 0 4px 14px rgba(60,10,10,.1); }
  .item img, .item video { width: 100%; max-height: 420px; object-fit: contain; background: #111; border-radius: 10px; }
  .meta { margin: 8px 0; } .meta b { color: #7d0b15; }
  .small { color: #7a6a62; font-size: .85rem; }
  .row { display: flex; gap: 10px; }
  button { font: inherit; font-weight: 700; padding: 12px 16px; border-radius: 999px; border: 0; cursor: pointer; flex: 1; }
  .yes { background: #2bb35a; color: #fff; } .no { background: #d7263d; color: #fff; } .soft { background: #fde8e8; color: #a3172b; flex: none; }
  input[type=password] { font: inherit; padding: 10px; border-radius: 10px; border: 2px solid #e6d9cc; }
  .reported { border: 3px solid #d7263d; }
  .notice { background: #e3f6e9; border: 2px solid #2bb35a; border-radius: 12px; padding: 10px; }
  .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 10px; }
  .grid .card { margin: 0; padding: 8px; } .grid img, .grid video { width: 100%; height: 120px; object-fit: cover; border-radius: 8px; }
  details { margin-top: 6px; }
  .adminnav { display: flex; justify-content: space-between; gap: 10px; margin: 0 0 10px; }
  .adminnav a { display: inline-block; background: #fff; color: #7d0b15; font-weight: 700; text-decoration: none; padding: 8px 14px;
                border-radius: 999px; box-shadow: 0 2px 8px rgba(60,10,10,.12); }
  .adminnav.bottom { margin: 18px 0 0; }
</style></head><body><main>
<nav class="adminnav"><a href="/admin/">← Admin home</a><a href="/">Website</a></nav>
<h1>📸 Gallery approvals</h1>
<?php if (!$ok && santa_accounts_exist()): ?>
  <p class="card">Please <a href="/admin/">sign in to the admin area</a> first.</p>
<?php elseif (!$ok): ?>
  <form class="card" method="post"><label>Leaders' PIN <input type="password" name="pin" inputmode="numeric" autofocus></label> <button class="yes" style="flex:none">Open</button>
  <?php if ($loginError): ?><p style="color:#a3172b"><?= $h($loginError) ?></p><?php endif; ?></form>
<?php else: ?>
  <?php if ($notice): ?><p class="notice"><?= $h($notice) ?></p><?php endif; ?>
  <p class="small">Check each one: no one in it should be identifiable without permission, no house numbers or car number plates you'd rather not show, nothing unkind. If in doubt, reject.</p>

  <?php if ($reported): ?>
  <h2>🚩 Reported (<?= count($reported) ?>)</h2>
  <p class="small">Reported items are hidden from the public gallery until you decide.</p>
  <?php foreach ($reported as $it): $rep = $reports[$it['id']]; ?>
    <div class="card item reported">
      <?php if ($it['type'] === 'image'): ?><img src="/gallery/media/<?= $h($it['src']) ?>" alt=""><?php else: ?><video src="/gallery/media/<?= $h($it['src']) ?>" controls preload="metadata" playsinline></video><?php endif; ?>
      <div class="meta"><b><?= $h($it['round']) ?></b> · <?= $h($it['type'] === 'image' ? 'Photo' : 'Video') ?>
        <?= $it['message'] !== '' ? ' · “' . $h($it['message']) . '”' : '' ?><?= $it['name'] !== '' ? ' · from ' . $h($it['name']) : '' ?><br>
        <b>Reported <?= count($rep['reports']) ?> time<?= count($rep['reports']) === 1 ? '' : 's' ?>:</b>
        <ul class="small"><?php foreach ($rep['reports'] as $r): ?><li><?= $h(date('D j M, H:i', strtotime($r['time']) ?: time())) ?>: <?= $r['why'] !== '' ? '“' . $h($r['why']) . '”' : 'no reason given' ?><?= !empty($r['email']) ? ' · from <a href="mailto:' . $h($r['email']) . '">' . $h($r['email']) . '</a>' : '' ?></li><?php endforeach; ?></ul></div>
      <form method="post" class="row">
        <input type="hidden" name="id" value="<?= $h($it['id']) ?>"><input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf']) ?>">
        <button class="yes" name="action" value="keep">✅ Keep it (show again)</button>
        <button class="no" name="action" value="remove" onclick="return confirm('Remove this from the gallery and delete it?')">🗑️ Remove from gallery</button>
      </form>
    </div>
  <?php endforeach; ?>
  <?php endif; ?>

  <h2>Waiting for approval (<?= count($pending) ?>)</h2>
  <?php if (!$pending): ?><p class="card">Nothing waiting. 🎉</p><?php endif; ?>
  <?php foreach ($pending as $m): ?>
    <div class="card item">
      <?php if ($m['type'] === 'image'): ?>
        <img src="?file=<?= $h($m['id']) ?>" alt="">
      <?php else: ?>
        <video src="?file=<?= $h($m['id']) ?>" controls preload="metadata" playsinline></video>
      <?php endif; ?>
      <div class="meta">
        <b><?= $h($m['round']) ?></b> · <?= $h($m['type'] === 'image' ? 'Photo' : 'Video') ?> · <?= $h(date('D j M, H:i', strtotime($m['uploaded']) ?: time())) ?><br>
        <?= $m['message'] !== '' ? '“' . $h($m['message']) . '”' : '<span class="small">No message</span>' ?>
        <?= $m['name'] !== '' ? ' · from ' . $h($m['name']) : '' ?><br>
        <span class="small">Contact email (never shown): <?= $m['email'] !== '' ? $h($m['email']) : 'none given' ?></span>
        <details><summary class="small">Consent they gave</summary><ul class="small"><?php foreach ($m['consents'] as $c): ?><li><?= $h($c) ?></li><?php endforeach; ?></ul></details>
      </div>
      <form method="post" class="row">
        <input type="hidden" name="id" value="<?= $h($m['id']) ?>"><input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf']) ?>">
        <button class="yes" name="action" value="approve">✅ Approve</button>
        <button class="no" name="action" value="reject" onclick="return confirm('Reject and delete this?')">🗑️ Reject</button>
      </form>
    </div>
  <?php endforeach; ?>

  <h2>On the gallery now (<?= count($approved) ?>)</h2>
  <div class="grid">
  <?php foreach ($approved as $it): ?>
    <div class="card">
      <?php if ($it['type'] === 'image'): ?><img src="/gallery/media/<?= $h($it['thumb'] ?: $it['src']) ?>" alt=""><?php else: ?><video src="/gallery/media/<?= $h($it['src']) ?>" preload="metadata" muted playsinline></video><?php endif; ?>
      <div class="small"><?= !empty($reports[$it['id']]['open']) ? '<span style="color:#a3172b;font-weight:700">🚩 Reported, hidden</span><br>' : '' ?><b><?= $h($it['round']) ?></b> · <?= $h($it['date']) ?><br><span style="font-size:.75rem"><?= $h($it['id']) ?></span></div>
      <form method="post"><input type="hidden" name="id" value="<?= $h($it['id']) ?>"><input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf']) ?>">
        <button class="soft" name="action" value="remove" onclick="return confirm('Take this off the gallery and delete it?')">Remove</button></form>
    </div>
  <?php endforeach; ?>
  </div>
<?php endif; ?>
<nav class="adminnav bottom"><a href="/admin/">← Admin home</a><a href="/">Website</a></nav>
</main></body></html>
