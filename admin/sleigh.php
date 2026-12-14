<?php
// Sleigh tracker (admins): our own position feed from the sleigh phone, used for the "Santa's nearby" alerts.
// Also the switch for the public live map: our own (from these positions) or GreenAlp as a back-up. Shows when the last position arrived, the address for the tracking app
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
    } elseif ($act === 'map_own' || $act === 'map_greenalp') {
        santa_sleigh_settings_update(function (array &$s) use ($act) { $s['map'] = $act === 'map_own' ? 'own' : 'greenalp'; });
        $notice = $act === 'map_own' ? '🗺️ The website now shows our own live map (from the sleigh phone).' : '🗺️ The website now shows the GreenAlp map (back-up).';
        @file_put_contents(__DIR__ . '/../update/data/admin-signins.log', date('c') . " $who set the public map to " . substr($act, 4) . "\n", FILE_APPEND | LOCK_EX);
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

<?php $ownMap = ($s['map'] ?? 'own') !== 'greenalp'; ?>
<div class="card">
  <h2>Live map on the website</h2>
  <p><?= $ownMap ? '<span class="badge ok">OUR MAP</span> The website shows our own map: Santa\'s head and a red trail from the sleigh phone\'s positions below.'
                 : '<span class="badge">GREENALP</span> The website shows the GreenAlp map (back-up). Use this if our position feed stops working on the night.' ?></p>
  <form method="post" class="row"><input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf'] ?? '') ?>">
    <?php if ($ownMap): ?><button class="go" name="action" value="map_greenalp" onclick="return confirm('Switch the website to the GreenAlp map?')">Switch to GreenAlp (back-up)</button>
    <?php else: ?><button class="go green" name="action" value="map_own" onclick="return confirm('Switch the website to our own map?')">Switch to our own map</button><?php endif; ?>
  </form>
  <p class="small">Changes show for people the next time they open the map (within a minute for anyone who has it open). Test either one any time:
    <a href="/?map=own#track" target="_blank" rel="noopener">our map</a> · <a href="/?map=greenalp#track" target="_blank" rel="noopener">GreenAlp</a>
    (outside round times our map only works for signed-in admins).</p>
</div>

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
  <?php if (!empty($s['app_url'])): ?>
    <p><b>Traccar Client</b> (Android or iPhone). The website's security check blocks tracking apps, so the app sends to your
       Home Assistant, and the NAS copies each position here.</p>
    <p><span class="small">Server URL</span> <button class="mini" type="button" onclick="navigator.clipboard.writeText(document.getElementById('appurl').textContent).then(()=>this.textContent='Copied ✓')">Copy</button><br>
       <code id="appurl" style="word-break:break-all"><?= $h($s['app_url']) ?></code></p>
    <p><span class="small">Device identifier:</span> <code>sleigh</code> · <span class="small">Location accuracy: Highest · Distance: 0 · Interval: 10 seconds.
       Allow location "all the time" and turn battery saving off for the app.</span></p>
  <?php else: ?>
    <p class="small">The Home Assistant address for the tracking app isn't set yet (the NAS puts it here).</p>
  <?php endif; ?>
  <details><summary class="small">Sending straight to the website (blocked by the security check at the moment)</summary>
  <?php if (empty($s['key'])): ?>
    <p class="small">Make a key first.</p>
  <?php else: ?>
    <p class="small">Traccar Client: server URL <code><?= $h($base) ?></code>, device identifier <code><?= $h($s['key']) ?></code>.
       GPSLogger: <code style="word-break:break-all"><?= $h($base) ?>?key=<?= $h($s['key']) ?>&amp;lat=%LAT&amp;lon=%LON&amp;time=%TIMESTAMP&amp;spd=%SPD&amp;dir=%DIR&amp;acc=%ACC</code></p>
  <?php endif; ?>
  <form method="post"><input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf'] ?? '') ?>">
    <button class="mini" name="action" value="newkey"><?= empty($s['key']) ? 'Make a key' : 'Make a new key' ?></button></form>
  </details>
</div>
<?php endif; ?>
<nav class="who" style="margin-top:16px"><a href="./">← Admin home</a><a href="/">Website</a></nav>
</main></body></html>
