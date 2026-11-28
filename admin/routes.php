<?php
// Route planner (admins): the rough list of roads for each round, in order, with an optional note.
// Saved to /routes.json (public: the website shows it as a ROUGH plan and the street finder uses it).
// If a round has nothing saved yet, /routes-seed.json (from the GitHub repo) is used as a starting point.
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
$who = $me['name'] ?? 'PIN';
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$file = dirname(__DIR__) . '/routes.json';
$seed = json_decode((string) @file_get_contents(dirname(__DIR__) . '/routes-seed.json'), true)['rounds'] ?? [];

// This year's rounds, in order, from data.js (Oxmoor 1 and Oxmoor 2 are separate nights with their own roads)
preg_match_all('~\{ date: "(\d{4}-\d{2}-\d{2})", area: "([^"]+)"~', (string) @file_get_contents(dirname(__DIR__) . '/data.js'), $m, PREG_SET_ORDER);
$rounds = [];
foreach ($m as $r) if (stripos($r[2], 'world') === false) $rounds[$r[2]] = $r[1];

$notice = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && santa_csrf_ok() && isset($rounds[$_POST['round'] ?? ''])) {
    $round = (string) $_POST['round'];
    $roads = [];
    foreach (preg_split('~\R~', (string) ($_POST['roads'] ?? '')) as $line) {
        $line = santa_clean(preg_replace('~^\s*[-*•\d.)]+\s*~u', '', $line) ?? '', 60); // drop list bullets/numbers
        if ($line !== '' && !in_array($line, $roads, true)) $roads[] = $line;
    }
    $note = santa_clean((string) ($_POST['note'] ?? ''), 200);
    santa_json_update($file, function (array &$d) use ($round, $roads, $note, $who) {
        $d['rounds'][$round] = ['roads' => array_slice($roads, 0, 300), 'note' => $note, 'updated' => date('c'), 'by' => $who];
        $d['updated'] = date('c');
    });
    @file_put_contents(__DIR__ . '/../update/data/admin-signins.log', date('c') . " $who saved roads for $round (" . count($roads) . ")\n", FILE_APPEND | LOCK_EX);
    $notice = "✅ Saved " . count($roads) . " road" . (count($roads) === 1 ? '' : 's') . " for $round. It's on the website now.";
}
$saved = json_decode((string) @file_get_contents($file), true)['rounds'] ?? [];
$open = (string) ($_POST['round'] ?? $_GET['round'] ?? '');
?><!doctype html>
<html lang="en-GB"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow"><title>Route planner | Huntingdon Santa</title>
<link rel="icon" href="/icons/favicon-32.png" type="image/png">
<link rel="stylesheet" href="admin.css">
<style>
  details.round { background: #fff; border-radius: 16px; margin: 10px 0; box-shadow: 0 6px 18px rgba(60,10,10,.12); }
  details.round summary { padding: 14px 16px; cursor: pointer; font-weight: 700; color: #7d0b15; display: flex; justify-content: space-between; gap: 10px; }
  details.round[open] summary { border-bottom: 1px solid #f0e6dc; }
  details.round form { padding: 12px 16px 16px; }
  textarea { width: 100%; min-height: 220px; font: inherit; padding: 12px; border-radius: 12px; border: 2px solid #e6d9cc; background: #fff8ef; }
  .warn { background: #fff4d6; border: 2px solid #e8a317; }
</style>
</head><body><main>
<nav class="who"><a href="./">← Admin home</a><a href="/">Website</a></nav>
<h1>🗺️ Route planner</h1>
<?php if ($notice): ?><p class="card notice"><?= $h($notice) ?></p><?php endif; ?>
<div class="card warn small">
  The website always calls this a <b>rough plan</b> that can change on the night. List the roads in roughly the order you'll visit them,
  one per line (bullet points and numbers are removed). Use the full name, like <i>Barn Close</i> or <i>Green End Road</i>,
  so the street finder can match it. Leave a round empty to hide its roads.
</div>
<?php foreach ($rounds as $round => $date):
  $r = $saved[$round] ?? null; $fromSeed = !$r && !empty($seed[$round]);
  $roads = $r['roads'] ?? ($seed[$round]['roads'] ?? []); $note = $r['note'] ?? ($seed[$round]['note'] ?? ''); ?>
  <details class="round" <?= $open === $round ? 'open' : '' ?>>
    <summary><span><?= $h($round) ?> <span class="small">· <?= $h(date('D j M', strtotime($date) ?: time())) ?></span></span>
      <span class="small"><?= $roads ? count($roads) . ' roads' . ($fromSeed ? ' (draft, not saved)' : '') : (!$r && !empty($seed[$round]) ? 'roads to be confirmed' : 'no roads yet') ?></span></summary>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf'] ?? '') ?>"><input type="hidden" name="round" value="<?= $h($round) ?>">
      <label>Roads, in rough order (one per line)
        <textarea name="roads" placeholder="Green End Road&#10;Fen Lane&#10;…"><?= $h(implode("\n", $roads)) ?></textarea></label>
      <label>Note for the public (optional) <input type="text" name="note" maxlength="200" value="<?= $h($note) ?>" placeholder="e.g. Starts at the village hall about 6:30pm"></label>
      <button class="go green">Save <?= $h($round) ?></button>
      <?php if ($r): ?><p class="small">Last saved <?= $h(date('D j M, H:i', strtotime((string) $r['updated']) ?: time())) ?> by <?= $h($r['by'] ?? '?') ?></p><?php endif; ?>
    </form>
  </details>
<?php endforeach; ?>
<nav class="who" style="margin-top:16px"><a href="./">← Admin home</a><a href="/">Website</a></nav>
</main></body></html>
