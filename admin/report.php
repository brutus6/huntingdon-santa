<?php
// Season report (admins): every round's miles, time and peak map viewers, plus the season's visits, map opens, street
// searches, reminder sign-ups, photos and more. For sponsors, grant applications and the CIC's records. (15 Dec 2026)
// Everything comes from what the website already keeps: trails (update/data/trails + tonight's), viewers.json,
// api/data/stats-*.json, push-subscriptions.json and the gallery. Rounds with no saved trail (1-13 Dec 2026, before trails
// were kept) use the miles/time in /rounds/rounds.json, estimated from the planned route (social/past_journeys.py), marked ≈.
declare(strict_types=1);
require __DIR__ . '/../update/lib.php';
date_default_timezone_set('Europe/London');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
$cfg = is_file(__DIR__ . '/../update/config.php') ? require __DIR__ . '/../update/config.php' : null;
santa_session();
if (!santa_is_admin($cfg)) { header('Location: ./'); exit; }
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$data = __DIR__ . '/../update/data';
$js = (string) @file_get_contents(__DIR__ . '/../data.js');
preg_match('~year:\s*(\d{4})~', $js, $ym); $year = $ym[1] ?? date('Y');
preg_match('~trackerClosesAt:\s*"(\d{1,2}:\d{2})"~', $js, $ca); $closeAt = $ca[1] ?? '20:35';
preg_match('~weekday:\s*\{\s*time:\s*"(\d{1,2}:\d{2})"~', $js, $wd); preg_match('~weekend:\s*\{\s*time:\s*"(\d{1,2}:\d{2})"~', $js, $we);
$rounds = [];
if (preg_match_all('~\{ date: "(\d{4}-\d{2}-\d{2})"[^}]*\}~', $js, $m)) foreach ($m[0] as $i => $line) {
    if (preg_match('~special:\s*true~', $line)) continue;
    preg_match('~area: "([^"]+)"~', $line, $a); preg_match('~start: "(\d{1,2}:\d{2})"~', $line, $st);
    $d = $m[1][$i];
    $start = $st[1] ?? (in_array((int) date('N', strtotime($d)), [6, 7], true) ? ($we[1] ?? '16:30') : ($wd[1] ?? '18:30'));
    $rounds[$d] = ['area' => $a[1] ?? '', 'start' => strtotime("$d $start"), 'close' => strtotime("$d $closeAt")];
}
ksort($rounds);
$metres = function (array $a, array $b): float {
    $x = deg2rad($b['lon'] - $a['lon']) * cos(deg2rad(($a['lat'] + $b['lat']) / 2)); $y = deg2rad($b['lat'] - $a['lat']);
    return 6371000 * sqrt($x * $x + $y * $y);
};
$cur = json_decode((string) @file_get_contents("$data/sleigh-live.json"), true) ?: [];
$viewers = json_decode((string) @file_get_contents("$data/viewers.json"), true) ?: [];
$stats = [];
foreach (glob(__DIR__ . '/../api/data/stats-*.json') ?: [] as $f) foreach (json_decode((string) file_get_contents($f), true) ?: [] as $day => $ev) $stats[$day] = $ev;
$gallery = json_decode((string) @file_get_contents(__DIR__ . '/../gallery/media/items.json'), true) ?: [];
$subs = json_decode((string) @file_get_contents(__DIR__ . '/../api/data/push-subscriptions.json'), true) ?: [];
$est = [];
foreach (json_decode((string) @file_get_contents(__DIR__ . '/../rounds/rounds.json'), true) ?: [] as $e) if (isset($e['date'], $e['miles'])) $est[$e['date']] = $e;
$rows = []; $tot = ['miles' => 0.0, 'moving' => 0, 'rounds' => 0, 'approx' => 0];
foreach ($rounds as $d => $r) {
    $t = ($cur['date'] ?? '') === $d ? $cur : (json_decode((string) @file_get_contents("$data/trails/$d.json"), true) ?: []);
    $pts = array_values(array_filter($t['points'] ?? [], fn($p) => $p['t'] >= $r['start'] && $p['t'] < $r['close'] && !(isset($p['acc']) && $p['acc'] > 30)));
    $dist = 0.0; $moving = 0;
    for ($i = 1; $i < count($pts); $i++) {
        $dd = $metres($pts[$i - 1], $pts[$i]); $dt = $pts[$i]['t'] - $pts[$i - 1]['t'];
        if ($dt > 0 && $dt < 300 && $dd / $dt < 8) { $dist += $dd; if ($dd / $dt > 0.3) $moving += $dt; }
    }
    $base = preg_replace('~\s+\d+$~', '', $r['area']);
    $photos = count(array_filter($gallery, fn($g) => preg_replace('~\s+\d+$~', '', (string) ($g['round'] ?? '')) === $base && ($g['date'] ?? $d) === $d));
    $tracked = count($pts) > 10; $approx = false;
    if (!$tracked && isset($est[$d]) && $d <= date('Y-m-d')) {  // no trail: the round page's estimate
        $tracked = true; $approx = !empty($est[$d]['approximate']);
        $dist = (float) $est[$d]['miles'] * 1609.34; $moving = (int) ($est[$d]['moving'] ?? ((int) ($est[$d]['minutes'] ?? 0) * 60));
    }
    if ($tracked && !empty($est[$d]['edited']) && isset($est[$d]['miles'])) $dist = (float) $est[$d]['miles'] * 1609.34; // route fixed in Edit routes
    $rows[$d] = ['area' => $r['area'], 'tracked' => $tracked, 'approx' => $approx, 'miles' => $dist / 1609.34, 'moving' => $moving,
        'span' => count($pts) > 1 ? end($pts)['t'] - $pts[0]['t'] : 0, 'peak' => $viewers['peaks'][$d] ?? null,
        'views' => (int) ($stats[$d]['view_home'] ?? 0), 'maps' => (int) ($stats[$d]['map_open'] ?? 0), 'photos' => $photos, 'past' => $d <= date('Y-m-d')];
    if ($tracked) { $tot['miles'] += $dist / 1609.34; $tot['moving'] += $moving; $tot['rounds']++; if ($approx) $tot['approx']++; }
}
// Nights before peak viewers were recorded (15 Dec 2026): estimate the peak as the same share of that day's home page
// visits as on the nights with a real peak (Tom, 16 Dec). The share updates itself as more nights are recorded.
$pk = $pv = 0;
foreach ($rows as $r) if ($r['peak'] && $r['views'] > 0) { $pk += (int) $r['peak']['peak']; $pv += $r['views']; }
$share = $pv > 0 ? $pk / $pv : 0;
$firstPeak = min(array_keys(array_filter($rows, fn($r) => (bool) $r['peak'])) ?: ['9999']);
foreach ($rows as $d => $r) $rows[$d]['peak_est'] = (!$r['peak'] && $d < $firstPeak && $r['views'] > 0 && $share > 0) ? (int) round($r['views'] * $share) : null;
$topReal = max(array_map(fn($r) => (int) ($r['peak']['peak'] ?? 0), $rows ?: [['peak' => null]]));
$topEst = max(array_map(fn($r) => (int) ($r['peak_est'] ?? 0), $rows ?: [['peak_est' => null]]));
$sum = fn(string $k) => array_sum(array_map(fn($ev) => (int) ($ev[$k] ?? 0), array_filter($stats, fn($d) => str_starts_with($d, (string) $year), ARRAY_FILTER_USE_KEY)));
$hm = fn(int $s) => $s >= 3600 ? intdiv($s, 3600) . ' hr ' . intdiv($s % 3600, 60) . ' min' : intdiv($s, 60) . ' min';
$totals = [
    ['🏠', 'Home page visits', $sum('view_home')], ['📍', 'Times the live map was opened', $sum('map_open')],
    ['🔎', 'Street / postcode searches', $sum('finder_search') + $sum('finder_location')], ['🗺️', 'Planned-roads lists viewed', $sum('roads_view')],
    ['🔔', 'Reminder sign-ups (now)', count($subs)], ['📅', 'Rounds added to calendars', $sum('calendar_add')],
    ['📲', 'App installs', $sum('install')], ['🎮', 'Games played', $sum('game_start')],
    ['📸', 'Photos and videos in the gallery', count($gallery)], ['🖼️', 'Gallery visits', $sum('view_gallery')],
];
?><!doctype html>
<html lang="en-GB"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow"><title>Season report | Huntingdon Santa</title>
<link rel="icon" href="/icons/favicon-32.png" type="image/png"><link rel="stylesheet" href="admin.css">
<style>
  table { width: 100%; border-collapse: collapse; font-size: .9rem; } th, td { text-align: left; padding: 7px 6px; border-bottom: 1px solid #eee; vertical-align: top; }
  th { font-size: .75rem; text-transform: uppercase; color: #8a7a72; } td.n { text-align: right; white-space: nowrap; }
  .big { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 10px; }
  .big div { background: #fff8ef; border-radius: 12px; padding: 10px 12px; } .big b { display: block; font-size: 1.5rem; }
  .muted { color: #9a8a82; } @media print { nav, .noprint { display: none; } }
</style></head><body><main>
<nav class="who"><a href="./">← Admin home</a><a href="/">Website</a></nav>
<h1>📈 Season report <?= $h($year) ?></h1>
<div class="card">
  <h2>The sleigh</h2>
  <div class="big">
    <div><b><?= $tot['rounds'] ?></b>rounds</div>
    <div><b><?= number_format($tot['miles'], 1) ?></b>miles</div>
    <div><b><?= $h($hm($tot['moving'])) ?></b>on the move</div>
    <div><b><?= $topEst > $topReal ? '≈ ' . $topEst : ($topReal ?: '–') ?></b>most people watching the map at once</div>
  </div>
  <p class="small muted">Live tracking started on 14 December <?= $h($year) ?>.<?php if ($tot['approx']): ?> The <?= $tot['approx'] ?> rounds before that (marked ≈) are estimated from the planned route at the usual length (about 2 hours, 4 for long rounds), so the totals are approximate.<?php endif; ?> Miles leave out the van's drive to and from the round.<?php if ($share > 0): ?> Peak viewers were first recorded on 15 December; earlier nights (≈) are estimated as <?= $h(number_format($share * 100, 1)) ?>% of that day's home page visits, the share seen on the nights with a recorded peak.<?php endif; ?></p>
</div>
<div class="card">
  <h2>Round by round</h2>
  <table><thead><tr><th>Round</th><th class="n">Miles</th><th class="n">Moving</th><th class="n">Peak viewers</th><th class="n">Visits that day</th><th class="n">Photos</th></tr></thead><tbody>
  <?php foreach ($rows as $d => $r): ?>
    <tr<?= $r['past'] ? '' : ' class="muted"' ?>><td><b><?= $h(preg_replace('~\s+\d+$~', '', $r['area'])) ?></b><br><span class="small"><?= $h(date('D j M', strtotime($d))) ?></span></td>
      <?php $ap = $r['approx'] ? '<span class="muted">≈ </span>' : ''; ?>
      <td class="n"><?= $r['tracked'] ? $ap . number_format($r['miles'], 1) : '–' ?></td><td class="n"><?= $r['tracked'] ? $ap . $h($hm($r['moving'])) : '–' ?></td>
      <td class="n"><?= $r['peak'] ? (int) $r['peak']['peak'] . ' <span class="small muted">at ' . $h($r['peak']['at']) . '</span>' : ($r['peak_est'] ? '<span class="muted">≈ </span>' . $r['peak_est'] : '–') ?></td>
      <td class="n"><?= $r['past'] ? number_format($r['views']) : '–' ?></td><td class="n"><?= $r['photos'] ?: '–' ?></td></tr>
  <?php endforeach; ?>
  </tbody></table>
</div>
<div class="card">
  <h2>The website this season</h2>
  <table><tbody><?php foreach ($totals as [$i, $label, $n]): ?><tr><td><?= $i ?> <?= $h($label) ?></td><td class="n"><b><?= number_format((int) $n) ?></b></td></tr><?php endforeach; ?></tbody></table>
  <p class="small muted">Counted without cookies (see the privacy page). Reminder sign-ups by area: <?php
    $by = array_count_values(array_map(fn($s) => (string) ($s['area'] ?? '?'), $subs)); arsort($by);
    echo $h(implode(', ', array_map(fn($a, $n) => "$a $n", array_keys($by), $by))); ?>.</p>
</div>
<p class="noprint"><button class="go" onclick="window.print()">🖨️ Print or save as PDF</button></p>
<nav class="who" style="margin-top:16px"><a href="./">← Admin home</a><a href="/">Website</a></nav>
</main></body></html>
