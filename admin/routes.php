<?php
// Route planner (admins): the rough list of roads for each round, in order, with an optional note.
// Saved to update/data/routes.json. The website shows it (as a ROUGH plan) as soon as it's saved,
// through /api/routes.php. Leaders can also edit upcoming rounds on /update/.
// If a round has nothing saved yet, /routes-seed.json (from the GitHub repo) is used as a draft.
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
$rounds = santa_routes_rounds();

$notice = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && santa_csrf_ok() && isset($rounds[$_POST['round'] ?? ''])) {
    $round = (string) $_POST['round'];
    $draft = ($_POST['publish'] ?? '1') === '0';
    $n = santa_routes_save($round, (string) ($_POST['roads'] ?? ''), (string) ($_POST['note'] ?? ''), $who, $draft);
    $notice = santa_routes_saved_text($round, $rounds[$round], $n, $draft);
    santa_routes_notify($cfg, $round, $n, $draft, $who);
}
$saved = santa_routes_saved();
$seed = santa_routes_seed();
$open = (string) ($_POST['round'] ?? $_GET['round'] ?? '');
?><!doctype html>
<html lang="en-GB"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow"><title>Route planner | Huntingdon Santa</title>
<link rel="icon" href="/icons/favicon-32.png" type="image/png">
<link rel="stylesheet" href="admin.css">
</head><body><main>
<nav class="who"><a href="./">← Admin home</a><a href="/">Website</a></nav>
<h1>🗺️ Route planner</h1>
<?php if ($notice): ?><p class="card notice"><?= $h($notice) ?></p><?php endif; ?>
<div class="card warn small">
  The website always calls this a <b>rough plan</b> that can change on the night. It shows as soon as you press Save. List the roads in roughly the order you'll visit them, one per line
  (bullet points and numbers are removed). Use the full name, like <i>Barn Close</i> or <i>Green End Road</i>, so the street finder
  can match it. Leave a round empty to show no roads. If there's a problem with a round's roads, press <b>Save as draft</b>:
  it keeps them here but hides them from the website until someone presses Save again. Leaders can also change upcoming rounds on the <a href="/update/">leaders' page</a>.
</div>
<?php foreach ($rounds as $round => $date) echo santa_routes_form($round, $date, $saved, $seed, $open === $round, (string) ($_SESSION['csrf'] ?? '')); ?>
<nav class="who" style="margin-top:16px"><a href="./">← Admin home</a><a href="/">Website</a></nav>
</main></body></html>
