<?php
// Sleigh tracker (admins): our own position feed from the sleigh phone, used for the "Santa's nearby" alerts.
// The public map is still GreenAlp. Shows when the last position arrived, the address for the tracking app
// (owners), and the Practice / Live switch for the nearby alerts (Practice = the NAS only logs what it would send).
declare(strict_types=1);
require __DIR__ . '/../update/lib.php';
date_default_timezone_set('Europe/London');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');

$cfg = is_file(__DIR__ . '/../update/config.php') ? require __DIR__ . '/../update/config.php' : null;
santa_session();
if (!santa_is_admin($cfg)) { header('Location: ./'); exit; }
$me = santa_current_admin();
$owner = ($me['role'] ?? '') === 'owner' || !santa_accounts_exist();
$who = $me['name'] ?? 'PIN';
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$notice = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && santa_csrf_ok()) {
    $act = (string) ($_POST['action'] ?? '');
    if ($act === 'live' || $act === 'practice') {
        santa_sleigh_settings_update(function (array &$s) use ($act) { $s['live'] = $act === 'live'; });
        $notice = $act === 'live' ? '🔔 Nearby alerts are LIVE: people will get them.' : '📝 Practice mode: the NAS only logs what it would send.';
        @file_put_contents(__DIR__ . '/../update/data/admin-signins.log', date('c') . " $who set nearby alerts to $act\n", FILE_APPEND | LOCK_EX);
    } elseif ($act === 'newkey' && $owner) {
        santa_sleigh_settings_update(function (array &$s) { $s['key'] = bin2hex(random_bytes(12)); $s['key_made'] = date('c'); });
        $notice = '🔑 New key made. Put the new address in the tracking app (the old one no longer works).';
    }
}
$s = santa_sleigh_settings();
$d = json_decode((string) @file_get_contents(__DIR__ . '/../update/data/sleigh-live.json'), true) ?: [];
$pts = ($d['date'] ?? '') === date('Y-m-d') ? ($d['points'] ?? []) : [];
$last = $pts ? end($pts) : null;
$age = $last ? time() - (int) $last['t'] : null;
$subs = json_decode((string) @file_get_contents(__DIR__ . '/../api/data/push-subscriptions.json'), true) ?: [];
$withPt = count(array_filter($subs, fn($x) => isset($x['pt'])));
$base = 'https://huntingdonsanta.co.uk/api/sleigh.php';
$ago = fn(int $sec) => $sec < 90 ? "$sec seconds ago" : ($sec < 5400 ? round($sec / 60) . ' minutes ago' : round($sec / 3600, 1) . ' hours ago');
?><!doctype html>
<html lang="en-GB"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow"><title>Sleigh tracker | Huntingdon Santa</title>
<link rel="icon" href="/icons/favicon-32.png" type="image/png">
<link rel="stylesheet" href="admin.css">
<?php if ($last && $age < 600): ?><meta http-equiv="refresh" content="30"><?php endif; ?>
</head><body><main>
<nav class="who"><a href="./">← Admin home</a><a href="/">Website</a></nav>
<h1>📡 Sleigh tracker</h1>
<?php if ($notice): ?><p class="card notice"><?= $h($notice) ?></p><?php endif; ?>

<div class="card">
  <h2>Tonight's position feed</h2>
  <?php if ($last): ?>
    <div class="now <?= $age < 120 ? 'green' : ($age < 600 ? 'amber' : 'red') ?>"><span class="dot"></span>
      <div><b>Last position <?= $h($ago($age)) ?></b> (<?= $h(date('H:i:s', (int) $last['t'])) ?>)<br>
      <span class="small"><?= count($pts) ?> positions tonight<?= $last['spd'] !== null ? ' · ' . $h(round($last['spd'] * 2.237, 1)) . ' mph' : '' ?><?= $last['acc'] !== null ? ' · accurate to ' . $h($last['acc']) . ' m' : '' ?> ·
      <a href="https://www.openstreetmap.org/?mlat=<?= $h($last['lat']) ?>&amp;mlon=<?= $h($last['lon']) ?>#map=17/<?= $h($last['lat']) ?>/<?= $h($last['lon']) ?>" target="_blank" rel="noopener">see it on a map</a></span></div></div>
  <?php else: ?>
    <p class="small">No positions from the sleigh phone today. Start the tracking app (see below) and this page will show them.</p>
  <?php endif; ?>
  <p class="small">The public map on the website is still GreenAlp. This feed is private and only used for the "Santa's nearby" alerts. Only today's trail is kept.</p>
</div>

<div class="card">
  <h2>"Santa's nearby" alerts</h2>
  <p><?= !empty($s['live']) ? '<span class="badge ok">LIVE</span> People who turned on reminders get an alert when the sleigh is close and heading their way.'
                             : '<span class="badge grey">PRACTICE</span> The NAS works out who it <i>would</i> alert and only logs it. Nobody gets anything.' ?></p>
  <p class="small"><?= $withPt ?> of <?= count($subs) ?> reminder sign-ups have a street location (kept for a month).</p>
  <form method="post" class="row"><input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf'] ?? '') ?>">
    <?php if (!empty($s['live'])): ?><button class="go" name="action" value="practice">Switch to practice</button>
    <?php else: ?><button class="go green" name="action" value="live" onclick="return confirm('Send real nearby alerts to people from now on?')">Switch alerts on (live)</button><?php endif; ?>
  </form>
</div>

<?php if ($owner): ?>
<div class="card">
  <h2>Set up the tracking app (sleigh phone)</h2>
  <?php if (empty($s['key'])): ?>
    <p>First make a key: it goes in the app's address so nobody else can pretend to be the sleigh.</p>
  <?php else: ?>
    <p class="small">Use <b>one</b> of these free apps, alongside GreenAlp. Send a position every <b>10 seconds</b>; turn off battery saving for the app.</p>
    <p><b>Traccar Client</b> (Android or iPhone)<br><span class="small">Server URL:</span> <code><?= $h($base) ?></code><br>
       <span class="small">Device identifier:</span> <code><?= $h($s['key']) ?></code></p>
    <p><b>GPSLogger</b> (Android): Log to custom URL<br><code style="word-break:break-all"><?= $h($base) ?>?key=<?= $h($s['key']) ?>&amp;lat=%LAT&amp;lon=%LON&amp;time=%TIMESTAMP&amp;spd=%SPD&amp;dir=%DIR&amp;acc=%ACC</code></p>
    <p><b>OwnTracks</b> (iPhone or Android): mode HTTP, URL<br><code style="word-break:break-all"><?= $h($base) ?>?key=<?= $h($s['key']) ?></code></p>
    <p class="small">Key made <?= $h(date('D j M, H:i', strtotime((string) ($s['key_made'] ?? '')) ?: time())) ?>. Keep it to the sleigh phone and leaders.</p>
  <?php endif; ?>
  <form method="post"><input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf'] ?? '') ?>">
    <button class="mini<?= empty($s['key']) ? '' : ' danger' ?>" name="action" value="newkey" <?= empty($s['key']) ? '' : 'onclick="return confirm(\'Make a new key? The tracking app will need the new address.\')"' ?>><?= empty($s['key']) ? 'Make a key' : 'Make a new key' ?></button></form>
</div>
<?php endif; ?>
<nav class="who" style="margin-top:16px"><a href="./">← Admin home</a><a href="/">Website</a></nav>
</main></body></html>
