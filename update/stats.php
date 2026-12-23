<?php
// Visitor counts for Tom (cookie-free tallies from /api/count.php). Needs the leaders' PIN.
declare(strict_types=1);
require __DIR__ . '/lib.php';
date_default_timezone_set('Europe/London');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
$cfg = is_file(__DIR__ . '/config.php') ? require __DIR__ . '/config.php' : null;
santa_session();
if (!santa_accounts_exist() && isset($_POST['pin']) && is_array($cfg) && password_verify((string) $_POST['pin'], (string) ($cfg['pin_hash'] ?? ''))) { $_SESSION['santa_ok'] = time(); $_SESSION['santa_pin'] = 1; $_SESSION['csrf'] = bin2hex(random_bytes(16)); }
$ok = santa_is_admin($cfg);
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');

$labels = [
    'view_home' => 'Main page views', 'view_wrapped' => 'Wrapped views', 'wrapped_end' => 'Wrapped watched to the end', 'wrapped_link' => 'Wrapped link taps', 'view_rounds_map' => 'Rounds map views', 'view_game' => 'Game page views', 'view_gallery' => 'Gallery views', 'view_privacy' => 'Privacy page views',
    'view_404' => 'Page-not-found views', 'map_open' => 'Live map opened', 'map_resting' => '"Resting tonight" shown',
    'finder_search' => 'Street searches', 'finder_location' => '"Use my location"', 'area_pick' => 'Area picked from list',
    'calendar_add' => 'Added to calendar', 'install' => 'App installed', 'share' => 'Shares', 'kind_more' => 'Read the families reminder',
    'whatsapp' => 'Volunteer WhatsApp taps', 'facebook' => 'Facebook taps', 'game_link' => 'Game card taps', 'view_gallery_link' => 'Gallery card taps',
    'donate_bank' => 'Donate: bank', 'donate_paypal' => 'Donate: PayPal', 'donate_gofundme' => 'Donate: GoFundMe',
    'game_start' => 'Games started', 'game_end' => 'Games finished', 'gallery_upload' => 'Gallery uploads', 'alerts_on' => 'Alerts turned on', 'alerts_off' => 'Alerts turned off', 'view_about' => 'About page views', 'view_donate' => 'Donate page views', 'about_find' => 'About: street finder taps', 'about_rounds' => 'About: rounds taps', 'about_donate' => 'About: donate taps', 'donate_find' => 'Donate page: street finder taps', 'donate_about' => 'Donate page: about taps', 'alertpop_show' => 'Alerts pop-up shown', 'alertpop_close' => 'Alerts pop-up closed', 'alertpop_on' => 'Alerts turned on from the pop-up', 'roads_view' => 'Planned roads viewed',
];
$days = [];
if ($ok) {
    foreach (glob(dirname(__DIR__) . '/api/data/stats-*.json') ?: [] as $f) $days += json_decode((string) file_get_contents($f), true) ?: [];
    krsort($days);
}
$totals = [];
foreach ($days as $d => $ev) foreach ($ev as $k => $n) $totals[$k] = ($totals[$k] ?? 0) + $n;
?><!doctype html>
<html lang="en-GB"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow"><title>Visitor counts | Huntingdon Santa</title>
<style>
  body { margin: 0; font: 15px/1.45 system-ui, sans-serif; background: #f6ede2; color: #2a1a14; }
  main { max-width: 900px; margin: 0 auto; padding: 16px; }
  h1 { color: #7d0b15; margin: 6px 0 12px; }
  .card { background: #fff; border-radius: 14px; padding: 14px; margin: 12px 0; box-shadow: 0 4px 14px rgba(60,10,10,.1); overflow-x: auto; }
  table { border-collapse: collapse; width: 100%; font-variant-numeric: tabular-nums; }
  th, td { padding: 6px 8px; border-bottom: 1px solid #f0e6dc; text-align: right; white-space: nowrap; }
  th:first-child, td:first-child { text-align: left; }
  .bar { display: inline-block; height: 8px; background: #b3121f; border-radius: 4px; vertical-align: middle; margin-right: 6px; }
  input, button { font: inherit; padding: 10px; border-radius: 10px; border: 2px solid #e6d9cc; }
  button { background: #b3121f; color: #fff; border: 0; font-weight: 700; }
  .small { color: #7a6a62; font-size: .85rem; }
  .adminnav { display: flex; justify-content: space-between; gap: 10px; margin: 0 0 10px; }
  .adminnav a { display: inline-block; background: #fff; color: #7d0b15; font-weight: 700; text-decoration: none; padding: 8px 14px;
                border-radius: 999px; box-shadow: 0 2px 8px rgba(60,10,10,.12); }
  .adminnav.bottom { margin: 18px 0 0; }
</style></head><body><main>
<nav class="adminnav"><a href="/admin/">← Admin home</a><a href="/">Website</a></nav>
<h1>📊 Visitor counts</h1>
<?php if (!$ok && santa_accounts_exist()): ?>
  <p class="card">Please <a href="/admin/">sign in to the admin area</a> first.</p>
<?php elseif (!$ok): ?>
  <form class="card" method="post"><label>Leaders' PIN <input type="password" name="pin" inputmode="numeric" autofocus></label> <button>Show</button></form>
<?php else: ?>
  <p class="small">Cookie-free tallies: each visit or tap adds one. Nothing about visitors is stored. Times are UK time.</p>
  <div class="card"><h2>Totals</h2><table>
  <?php $max = max([1] + array_values($totals)); arsort($totals); foreach ($totals as $k => $n): ?>
    <tr><td><?= $h($labels[$k] ?? $k) ?></td><td><span class="bar" style="width:<?= round(120 * $n / $max) ?>px"></span><?= $n ?></td></tr>
  <?php endforeach; if (!$totals): ?><tr><td>No visits counted yet</td><td></td></tr><?php endif; ?>
  </table></div>
  <div class="card"><h2>By day</h2><table>
    <tr><th>Day</th><th>Main page</th><th>Map opened</th><th>Street searches</th><th>Games</th><th>Installs</th><th>Shares</th><th>Donate taps</th></tr>
  <?php foreach ($days as $d => $ev): ?>
    <tr><td><?= $h(date('D j M', strtotime($d) ?: time())) ?></td><td><?= $ev['view_home'] ?? 0 ?></td><td><?= $ev['map_open'] ?? 0 ?></td>
      <td><?= ($ev['finder_search'] ?? 0) + ($ev['finder_location'] ?? 0) ?></td><td><?= $ev['game_start'] ?? 0 ?></td><td><?= $ev['install'] ?? 0 ?></td>
      <td><?= $ev['share'] ?? 0 ?></td><td><?= ($ev['donate_bank'] ?? 0) + ($ev['donate_paypal'] ?? 0) + ($ev['donate_gofundme'] ?? 0) ?></td></tr>
  <?php endforeach; ?>
  </table></div>
<?php endif; ?>
<nav class="adminnav bottom"><a href="/admin/">← Admin home</a><a href="/">Website</a></nav>
</main></body></html>
