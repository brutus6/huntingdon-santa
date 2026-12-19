<?php
// Leaders' page: https://huntingdonsanta.co.uk/update/
// The leaders' PIN (or an admin sign-in) opens the page for 12 hours. Then leaders can post green / amber /
// red + a short message to ../sleigh-status.json (read by the app; Tom is notified through Home Assistant)
// and check or change the rough list of roads for upcoming rounds (same plans as Admin → Route planner). Needs update/config.php, which the GitHub deploy writes from the repository
// secrets UPDATE_PIN and HA_WEBHOOK_URL (it is never in the repository).
declare(strict_types=1);

// Never leave a leader with a blank screen: if PHP stops with an error, say so (the update wasn't posted)
register_shutdown_function(function () {
    $e = error_get_last();
    if (!$e || !in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_RECOVERABLE_ERROR], true)) return;
    if (!headers_sent()) { http_response_code(500); header('Content-Type: text/html; charset=UTF-8'); }
    $why = basename((string) $e['file']) . ' line ' . $e['line'] . ': ' . substr((string) $e['message'], 0, 200);
    echo '<div style="font:17px/1.5 system-ui,sans-serif;max-width:520px;margin:30px auto;padding:18px;border:2px solid #d7263d;'
       . 'border-radius:14px;background:#fde8e8">❌ Sorry, something went wrong and the update was <b>not</b> posted. '
       . 'Please tell Tom.<br><small style="color:#7a6a62">' . htmlspecialchars($why, ENT_QUOTES, 'UTF-8') . '</small>'
       . '<p><a href="./">Try again</a></p></div>';
});

require __DIR__ . '/lib.php';

date_default_timezone_set('Europe/London');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');

const SANTA_LEVELS = ['green' => 'All good', 'amber' => 'Delay or change', 'red' => 'Cancelled / serious'];
const SANTA_MAX_MESSAGE = 140;
const SANTA_PIN_LENGTH = 3;       // number of PIN boxes on the form (the PIN itself is the UPDATE_PIN secret)
const SANTA_MAX_FAILS = 5;        // wrong PINs allowed…
const SANTA_LOCK_SECONDS = 900;   // …per 15 minutes, per connection
const SANTA_LEADER_HOURS = 12;    // the PIN opens the page for this long

$cfgFile = __DIR__ . '/config.php';
$cfg = is_file($cfgFile) ? require $cfgFile : null;
$statusFile = dirname(__DIR__) . '/sleigh-status.json';
$dataDir = __DIR__ . '/data';
santa_private_dir($dataDir);

$ip = santa_client_ip($_SERVER);
$failFile = $dataDir . '/pin-fails.json';
$fails = is_file($failFile) ? (json_decode((string) file_get_contents($failFile), true) ?: []) : [];
$now = time();
foreach ($fails as $k => $times) {
    $fails[$k] = array_values(array_filter((array) $times, fn($t) => $t > $now - SANTA_LOCK_SECONDS));
    if (!$fails[$k]) unset($fails[$k]);
}
$ipKey = hash('sha256', $ip);

$result = null; // ['ok' => bool, 'text' => string]
$name = ''; $level = 'green'; $message = '';

function santa_log(string $dir, array $row): void
{
    @file_put_contents($dir . '/log.txt', date('Y-m-d H:i:s') . ' ' . json_encode($row, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
}

santa_session();
$admin = santa_is_admin($cfg) ? santa_current_admin() : null;
$isLeader = fn() => santa_is_admin($cfg) || (int) ($_SESSION['santa_leader'] ?? 0) > time() - SANTA_LEADER_HOURS * 3600;
$who = fn() => (string) ($admin['name'] ?? ($_SESSION['santa_leader_name'] ?? ''));
$rounds = santa_routes_rounds();
$roadsNotice = ''; $openRound = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $action = (string) ($_POST['action'] ?? 'status');
    if ($action === 'lock') {
        unset($_SESSION['santa_leader'], $_SESSION['santa_leader_name']);
        header('Location: ./'); exit;
    }
    // Opening the page with the PIN (an old cached form that sends the PIN with the post works too)
    if (!$isLeader() && isset($_POST['pin'])) {
        $name = santa_clean((string) ($_POST['name'] ?? ''), 40);
        $pin = (string) $_POST['pin'];
        if (!is_array($cfg) || empty($cfg['pin_hash'])) {
            $result = ['ok' => false, 'text' => "This page isn't set up yet. Please tell Tom."];
        } elseif (count($fails[$ipKey] ?? []) >= SANTA_MAX_FAILS) {
            $result = ['ok' => false, 'text' => 'Too many wrong PINs. Please wait 15 minutes and try again.'];
        } elseif (!password_verify($pin, (string) $cfg['pin_hash'])) {
            $fails[$ipKey][] = $now;
            $left = SANTA_MAX_FAILS - count($fails[$ipKey]);
            $result = ['ok' => false, 'text' => 'Wrong PIN.' . ($left > 0 ? " $left more " . ($left === 1 ? 'try' : 'tries') . ' before a 15-minute wait.' : ' Please wait 15 minutes.')];
            santa_log($dataDir, ['event' => 'wrong-pin', 'name' => $name]);
        } elseif ($name === '') {
            $result = ['ok' => false, 'text' => 'Please put your name, so we know who posted.'];
        } else {
            session_regenerate_id(true);
            $_SESSION['santa_leader'] = time();
            $_SESSION['santa_leader_name'] = $name;
            $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
            santa_log($dataDir, ['event' => 'opened', 'name' => $name]);
            if ($action === 'unlock') { santa_write_atomic($failFile, json_encode($fails)); header('Location: ./'); exit; }
            $_POST['csrf'] = $_SESSION['csrf']; // the old one-step form: carry on and post it
        }
        santa_write_atomic($failFile, json_encode($fails));
    }
    if ($result === null && $isLeader() && !santa_csrf_ok()) {
        $result = ['ok' => false, 'text' => 'That page was out of date, so nothing was saved. Please try again.'];
    } elseif ($result === null && $isLeader() && $action === 'roads') {
        $round = (string) ($_POST['round'] ?? '');
        if (isset($rounds[$round]) && $rounds[$round] >= date('Y-m-d')) {
            $draft = ($_POST['publish'] ?? '1') === '0';
            $n = santa_routes_save($round, (string) ($_POST['roads'] ?? ''), (string) ($_POST['note'] ?? ''), $who() . ' (leader)', $draft);
            $roadsNotice = santa_routes_saved_text($round, $rounds[$round], $n, $draft);
            $why = santa_routes_notify($cfg, $round, $n, $draft, $who() . ' (leader)');
            $roadsNotice .= $why === '' ? ' 📲 Tom has been notified.' : " ⚠️ Couldn't notify Tom ($why).";
            santa_log($dataDir, ['event' => 'roads', 'name' => $who(), 'round' => $round, 'roads' => $n, 'draft' => $draft]);
            $openRound = $round;
        }
    } elseif ($result === null && $isLeader() && $action === 'status') {
        $name = santa_clean((string) ($_POST['name'] ?? ''), 40);
        if ($name === '') $name = santa_clean($who(), 40);
        $reset = !empty($_POST['reset']); // the Reset button: back to green "No reported issues"
        $level = $reset ? 'green' : (string) ($_POST['level'] ?? '');
        $message = $reset ? '' : santa_clean_html((string) ($_POST['message'] ?? ''), SANTA_MAX_MESSAGE); // basic HTML allowed (19 Dec 2026)
        if ($name === '') {
            $result = ['ok' => false, 'text' => 'Please put your name, so we know who posted.'];
        } elseif (!isset(SANTA_LEVELS[$level])) {
            $result = ['ok' => false, 'text' => 'Please choose green, amber or red.'];
        } elseif ($level !== 'green' && $message === '') {
            $result = ['ok' => false, 'text' => 'Please write a short message saying what has happened.'];
        } elseif (santa_has_swearing($name . ' ' . $message)) {
            $result = ['ok' => false, 'text' => "Not posted: the message has language we can't put on the website. Please reword it and try again."];
            $why = santa_notify((string) ($cfg['ha_webhook'] ?? ''), [
                'event' => 'blocked', 'name' => $name, 'level' => $level, 'message' => santa_html_text($message), 'time' => date('H:i'),
            ]);
            santa_log($dataDir, ['event' => 'blocked', 'name' => $name, 'level' => $level, 'message' => $message, 'notify' => $why ?: 'ok']);
        } else {
            $status = [
                'level' => $level,
                'message' => $message !== '' ? $message : 'No reported issues',
                'updated' => date('c'),
            ];
            if (santa_write_atomic($statusFile, json_encode($status, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT))) {
                $result = ['ok' => true, 'text' => ($reset ? 'Reset to "No reported issues" at ' : 'Posted at ') . date('H:i') . '. It shows on the website within a minute.'];
                $why = santa_notify((string) ($cfg['ha_webhook'] ?? ''), [
                    'event' => 'posted', 'name' => $name, 'level' => $level, 'message' => santa_html_text($status['message']), 'time' => date('H:i'),
                ]);
                $result['text'] .= $why === '' ? ' 📲 Tom has been notified.' : " ⚠️ Couldn't notify Tom ($why), so please message him.";
                santa_log($dataDir, ['event' => 'posted', 'name' => $name, 'level' => $level, 'message' => $status['message'], 'notify' => $why ?: 'ok']);
                $message = '';
            } else {
                $result = ['ok' => false, 'text' => "Sorry, it couldn't be saved on the website. Please tell Tom."];
            }
        }
    }
}
$leader = $isLeader();
if ($name === '') $name = $who();
// Upcoming rounds for the roads section: none open until a leader picks one from the menu (or just saved one)
$upcoming = array_filter($rounds, fn($d) => $d >= date('Y-m-d'));
if ($openRound === '' && isset($upcoming[$_GET['round'] ?? ''])) $openRound = (string) $_GET['round'];
// Banner at the top: today's round, or the next one, so everyone knows which round they're posting about
$roundToday = array_search(date('Y-m-d'), $rounds, true);
$roundNext = $roundToday === false && $upcoming ? (string) array_key_first($upcoming) : null;

$current = is_file($statusFile) ? json_decode((string) file_get_contents($statusFile), true) : null;
// Every message only lasts for the day it was posted: at midnight the site goes back to "No reported issues"
$expired = is_array($current) && ($current['message'] ?? 'No reported issues') !== 'No reported issues'
    && substr((string) ($current['updated'] ?? ''), 0, 10) !== date('Y-m-d');
if ($expired) $current = ['level' => 'green', 'message' => 'No reported issues', 'updated' => $current['updated']];
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
?><!doctype html>
<html lang="en-GB">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow, noarchive">
<title>Leaders' page | Huntingdon Santa</title>
<link rel="icon" href="../icons/favicon-32.png" type="image/png">
<style>
  :root { --red: #b3121f; --red-dark: #7d0b15; --ink: #2a1a14; --muted: #7a6a62; --cream: #fff8ef; }
  * { box-sizing: border-box; }
  body { margin: 0; font: 16px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: var(--ink);
         background: linear-gradient(180deg, var(--red) 0, var(--red-dark) 220px, #f6ede2 220px); min-height: 100vh; }
  main { max-width: 520px; margin: 0 auto; padding: 18px 14px 40px; }
  h1 { color: #fff; font-size: 1.5rem; margin: 6px 0 14px; text-align: center; }
  .card { background: #fff; border-radius: 18px; padding: 18px; margin: 12px 0; box-shadow: 0 6px 20px rgba(60,10,10,.15); }
  label.f { display: block; font-weight: 700; margin: 14px 0 6px; }
  input[type=text], input[type=password], textarea { width: 100%; font: inherit; padding: 12px; border-radius: 12px; border: 2px solid #e6d9cc; background: var(--cream); }
  textarea { min-height: 90px; resize: vertical; }
  input:focus, textarea:focus { outline: none; border-color: #f2c14e; }
  .levels { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; }
  .levels input { position: absolute; opacity: 0; pointer-events: none; }
  .levels label { display: flex; flex-direction: column; align-items: center; gap: 6px; padding: 12px 6px; border: 3px solid #eee;
                  border-radius: 16px; cursor: pointer; text-align: center; font-size: .85rem; font-weight: 600; }
  .dot { width: 46px; height: 46px; border-radius: 50%; box-shadow: inset 0 -4px 0 rgba(0,0,0,.15); }
  .g .dot { background: #2bb35a; } .a .dot { background: #f0a30a; } .r .dot { background: #d7263d; }
  .levels input:checked + label { border-color: var(--ink); background: var(--cream); }
  .levels input:focus-visible + label { outline: 3px solid #f2c14e; }
  .presets { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
  .presets button { width: auto; margin: 0; padding: 10px 8px; font-size: .88rem; font-weight: 600; color: var(--ink); background: var(--cream);
                    border: 2px solid #e6d9cc; border-radius: 12px; box-shadow: none; }
  .presets button:active { border-color: var(--ink); }
  .count { text-align: right; font-size: .8rem; color: var(--muted); }
  .pin { display: flex; gap: 12px; }
  .pin-box { width: 58px !important; height: 64px; text-align: center; font-size: 1.8rem !important; font-weight: 700; padding: 0 !important; }
  .remember { display: flex; gap: 8px; align-items: center; margin-top: 12px; font-size: .9rem; }
  button { width: 100%; font: inherit; font-weight: 700; font-size: 1.1rem; color: #fff; background: var(--red); border: 0;
           border-radius: 999px; padding: 15px; margin-top: 16px; cursor: pointer; box-shadow: 0 4px 0 var(--red-dark); }
  .msg { border-radius: 14px; padding: 14px; font-weight: 600; }
  .msg.ok { background: #e3f6e9; border: 2px solid #2bb35a; }
  .msg.bad { background: #fde8e8; border: 2px solid #d7263d; }
  .now { display: flex; gap: 10px; align-items: center; }
  .now .dot { width: 22px; height: 22px; flex: none; }
  .now.green .dot { background: #2bb35a; } .now.amber .dot { background: #f0a30a; } .now.red .dot { background: #d7263d; }
  .small { font-size: .85rem; color: var(--muted); }
  a { color: var(--red-dark); }
  .adminnav { display: flex; justify-content: space-between; gap: 10px; margin: 0 0 6px; }
  .adminnav a { display: inline-block; background: rgba(255,255,255,.95); color: var(--red-dark); font-weight: 700; text-decoration: none; padding: 8px 14px; border-radius: 999px; }
  details.round { background: #fff; border-radius: 18px; margin: 10px 0; box-shadow: 0 6px 20px rgba(60,10,10,.15); }
  details.round summary { padding: 14px 16px; cursor: pointer; font-weight: 700; color: var(--red-dark); display: flex; justify-content: space-between; gap: 10px; }
  details.round[open] summary { border-bottom: 1px solid #f0e6dc; }
  details.round form { padding: 12px 16px 16px; }
  details.round label { display: block; font-weight: 700; margin: 10px 0 6px; }
  details.round textarea { min-height: 220px; margin-top: 6px; }
  details.round textarea.note { min-height: 80px; }
  details.round input[type=text] { margin-top: 6px; }
  details.round .go { margin-top: 10px; }
  .hello { display: flex; justify-content: space-between; align-items: center; gap: 8px; color: var(--ink); font-size: .9rem; margin: 0 0 6px; }
  .hello > span { background: #fff; padding: 7px 14px; border-radius: 999px; font-weight: 700; box-shadow: 0 2px 8px rgba(60,10,10,.15); }
  .hello button { width: auto; margin: 0; padding: 7px 14px; font-size: .85rem; background: #fff; color: var(--red-dark); box-shadow: 0 2px 8px rgba(60,10,10,.15); }
  h2 { font-size: 1.15rem; color: var(--red-dark); margin: 26px 0 4px; }
  .current-round { background: #fff; border: 4px solid #2bb35a; border-radius: 18px; padding: 12px 16px; margin: 0 0 12px; text-align: center; box-shadow: 0 6px 20px rgba(60,10,10,.15); }
  .current-round .small { display: block; text-transform: uppercase; letter-spacing: .06em; font-weight: 700; color: #1d6b3a; }
  .current-round b { display: block; font-size: 1.9rem; line-height: 1.15; color: var(--red-dark); margin: 2px 0; }
  .current-round span:last-child { font-weight: 600; }
  .current-round.next { border-color: #e6d9cc; } .current-round.next .small { color: var(--muted); }
  select { width: 100%; font: inherit; padding: 12px; border-radius: 12px; border: 2px solid #e6d9cc; background: var(--cream); }
  .roundpick details.round summary { cursor: default; pointer-events: none; }
  .jump { display: block; text-align: center; background: #fff; color: var(--red-dark); font-weight: 700; text-decoration: none;
          padding: 12px 16px; border-radius: 999px; margin: 0 0 12px; box-shadow: 0 2px 8px rgba(60,10,10,.15); border: 2px solid #f2c14e; }
  .postrow { display: flex; gap: 10px; }
  .postrow button { flex: 2; }
  .postrow button.reset { flex: 1; background: #fff; color: var(--ink); border: 2px solid #e6d9cc; box-shadow: 0 4px 0 #e6d9cc; }
  .go.green { background: #2bb35a; box-shadow: 0 4px 0 #1d7a3d; }
  .go.draft { background: #fff; color: var(--ink); border: 2px solid #e6d9cc; box-shadow: none; font-size: .95rem; margin-top: 10px; padding: 11px; }
  .hidden-note { background: #fff4d6; border-radius: 10px; padding: 8px 10px; }
</style>
</head>
<body>
<main>
  <?php if (santa_is_admin($cfg)): ?><nav class="adminnav"><a href="/admin/">← Admin home</a><a href="/">Website</a></nav><?php endif; ?>
  <h1>🎅 Leaders' page</h1>
  <?php if ($roundToday !== false): ?>
    <div class="current-round"><span class="small">Current round</span><b><?= $h($roundToday) ?></b><span>Tonight, <?= $h(date('D j M')) ?></span></div>
  <?php elseif ($roundNext !== null): ?>
    <div class="current-round next"><span class="small">No round tonight. Next round</span><b><?= $h($roundNext) ?></b><span><?= $h(date('l j F', strtotime($rounds[$roundNext]) ?: time())) ?></span></div>
  <?php endif; ?>

  <?php if ($result): ?>
    <div class="card msg <?= $result['ok'] ? 'ok' : 'bad' ?>" role="alert"><?= $result['ok'] ? '✅ ' : '❌ ' ?><?= $h($result['text']) ?></div>
  <?php endif; ?>

<?php if (!$leader): ?>
  <form class="card" method="post" autocomplete="off" id="unlock">
    <input type="hidden" name="action" value="unlock">
    <p style="margin-top:0">For round leaders: post the sleigh status and check tonight's roads.</p>
    <label class="f" for="name">Your name <span class="small">(not shown on the website)</span></label>
    <input type="text" id="name" name="name" maxlength="40" required value="<?= $h($name) ?>" autocomplete="name">

    <label class="f" for="pin-1">Leaders' PIN</label>
    <div class="pin" role="group" aria-label="Leaders' PIN, <?= SANTA_PIN_LENGTH ?> numbers">
      <?php for ($i = 1; $i <= SANTA_PIN_LENGTH; $i++): ?>
        <input type="password" id="pin-<?= $i ?>" class="pin-box" inputmode="numeric" pattern="[0-9]" maxlength="1"
          required autocomplete="off" aria-label="PIN number <?= $i ?> of <?= SANTA_PIN_LENGTH ?>">
      <?php endfor; ?>
    </div>
    <input type="hidden" name="pin" id="pin">

    <label class="remember"><input type="checkbox" id="remember"> Remember my name and PIN on this phone</label>
    <button type="submit">Open the leaders' page</button>
    <p class="small">The page stays open on this phone for <?= SANTA_LEADER_HOURS ?> hours.</p>
  </form>
<?php else: ?>
  <form class="hello" method="post"><span>Hi <?= $h($who() ?: 'there') ?> 👋</span>
    <?php if (!$admin): ?><input type="hidden" name="action" value="lock"><button type="submit">🔒 Lock</button><?php endif; ?></form>
  <?php $jump = $roundToday !== false ? $roundToday : $roundNext; if ($upcoming): ?>
    <a class="jump" href="?round=<?= $h(rawurlencode((string) ($jump ?? array_key_first($upcoming)))) ?>#roads">🗺️ Edit planned roads<?= $jump ? ': ' . $h($jump) : '' ?></a>
  <?php endif; ?>

  <div class="card">
    <div class="small">Sleigh status on the website now:</div>
    <?php if (is_array($current) && isset(SANTA_LEVELS[$current['level'] ?? ''])): ?>
      <div class="now <?= $h($current['level']) ?>"><span class="dot"></span>
        <div><b><?= santa_clean_html((string) ($current['message'] ?? ''), 1000) ?></b><br><span class="small"><?= $expired ? "cleared at midnight" : 'since ' . $h(date('D j M, H:i', strtotime((string) ($current['updated'] ?? '')) ?: time())) ?></span></div></div>
    <?php else: ?>
      <div class="now green"><span class="dot"></span><b>No reported issues</b></div>
    <?php endif; ?>
  </div>

  <form class="card" method="post" autocomplete="off" id="status">
    <input type="hidden" name="action" value="status"><input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf'] ?? '') ?>">
    <label class="f">How's it going?</label>
    <div class="levels">
      <?php foreach (SANTA_LEVELS as $k => $label): ?>
        <input type="radio" name="level" id="lv-<?= $k ?>" value="<?= $k ?>" <?= $level === $k ? 'checked' : '' ?>>
        <label for="lv-<?= $k ?>" class="<?= $k[0] ?>"><span class="dot"></span><?= $h(ucfirst($k)) ?><br><span class="small"><?= $h($label) ?></span></label>
      <?php endforeach; ?>
    </div>

    <label class="f">Quick messages <span class="small">(tap one, check it, then post)</span></label>
    <div class="presets">
      <button type="button" data-level="green" data-msg="Santa's on his way!">🟢 On his way</button>
      <button type="button" data-level="green" data-msg="Back on track!">🟢 Back on track</button>
      <button type="button" data-level="amber" data-msg="Running about 15 minutes late, sorry!">🟠 15 min late</button>
      <button type="button" data-level="amber" data-msg="Running about 30 minutes late, sorry!">🟠 30 min late</button>
      <button type="button" data-level="red" data-msg="Cancelled tonight due to the weather. Sorry!">🔴 Cancelled: weather</button>
      <button type="button" data-level="red" data-msg="Cancelled tonight, sorry! More news on our Facebook page.">🔴 Cancelled</button>
    </div>

    <label class="f" for="message">Short message <span class="small">(optional for green)</span></label>
    <textarea id="message" name="message" maxlength="600" data-max="<?= SANTA_MAX_MESSAGE ?>" placeholder="e.g. Running about 20 minutes late, sorry!"><?= $h($message) ?></textarea>
    <div class="count"><span id="left"><?= SANTA_MAX_MESSAGE ?></span> characters left</div>
    <div class="small">Basic HTML is OK: press Enter or type <code>&lt;br&gt;</code> for a new line, <code>&lt;b&gt;bold&lt;/b&gt;</code>, and links like
      <code>&lt;a href="tinyurl.com/wa-oxmr"&gt;Join our WhatsApp group&lt;/a&gt;</code>. Add <code>class="button"</code> inside the &lt;a&gt; to show the link as a button. Links open in a new tab.</div>

    <label class="f" for="name">Your name <span class="small">(not shown on the website)</span></label>
    <input type="text" id="name" name="name" maxlength="40" required value="<?= $h($name) ?>" autocomplete="name">

    <div class="postrow">
      <button type="submit">Post to the website</button>
      <button type="submit" class="reset" name="reset" value="1" formnovalidate
        onclick="return confirm('Reset the website to green: No reported issues?')">🔄 Reset</button>
    </div>
    <p class="small">Green with no message, or <b>🔄 Reset</b>, shows "No reported issues". Any message also shows as a banner at the top of the website, and everything resets to "No reported issues" at midnight. Messages are checked for bad language before they go live. Tom gets a notification for every post.</p>
  </form>

  <h2 id="roads">🗺️ Planned roads</h2>
  <p class="small">The website shows each round's roads as a <b>rough plan</b> as soon as they're saved. Check them and change them if you need to (if there's a problem, <b>Save as draft</b> hides that round's roads from the website): one road per line, in rough order, full names (like <i>Green End Road</i>) so the street finder can match them.</p>
  <?php if ($roadsNotice): ?><div class="card msg ok" role="status"><?= $h($roadsNotice) ?></div><?php endif; ?>
  <?php $saved = santa_routes_saved(); $seed = santa_routes_seed(); if ($upcoming): ?>
    <form class="card pickround" method="get" action="./#roads">
      <label class="f" for="round-pick" style="margin-top:0">Which round?</label>
      <select id="round-pick" name="round">
        <option value="">Choose a round…</option>
        <?php foreach ($upcoming as $round => $date):
          $r = $saved[$round] ?? null; $n = count($r['roads'] ?? ($seed[$round]['roads'] ?? []));
          $tag = $r ? (!empty($r['draft']) ? 'draft, hidden' : ($n ? "$n roads" : 'no roads')) : ($n ? "$n roads, not saved" : 'to be confirmed'); ?>
          <option value="<?= $h($round) ?>" <?= $round === $openRound ? 'selected' : '' ?>><?= $h($round . ' · ' . date('D j M', strtotime($date) ?: time()) . " ($tag)") ?></option>
        <?php endforeach; ?>
      </select>
      <noscript><button type="submit">Show</button></noscript>
    </form>
    <?php foreach ($upcoming as $round => $date): ?>
      <div class="roundpick" data-round="<?= $h($round) ?>" <?= $round === $openRound ? '' : 'hidden' ?>><?= santa_routes_form($round, $date, $saved, $seed, true, (string) ($_SESSION['csrf'] ?? ''), 'roads') ?></div>
    <?php endforeach; ?>
  <?php else: ?><p class="card small">No more rounds this year.</p><?php endif; ?>
<?php endif; ?>
  <p class="small" style="text-align:center"><a href="../">See the website</a><?php if (santa_is_admin($cfg)): ?> · <a href="/admin/">Admin home</a><?php endif; ?></p>
</main>
<script>
  // Status form: character count and quick messages (the leader still taps Post)
  const msg = document.getElementById("message"), left = document.getElementById("left");
  if (msg) {
    // counts the words people will see, not the HTML (19 Dec 2026)
    const count = () => (left.textContent = Number(msg.dataset.max) - msg.value.replace(/<[^<>]*>/g, "").replace(/\s+/g, " ").trim().length);
    msg.addEventListener("input", count); count();
    document.querySelectorAll(".presets button").forEach((b) => b.addEventListener("click", () => {
      document.getElementById("lv-" + b.dataset.level).checked = true;
      msg.value = b.dataset.msg; count(); msg.focus();
    }));
  }
  // Roads: show only the round picked from the menu
  const pick = document.getElementById("round-pick");
  if (pick) pick.addEventListener("change", () => {
    document.querySelectorAll(".roundpick").forEach((d) => (d.hidden = d.dataset.round !== pick.value));
    history.replaceState(null, "", pick.value ? "?round=" + encodeURIComponent(pick.value) + "#roads" : "./#roads");
  });
  // PIN boxes: one number each, jump to the next box as you type, back on Backspace, paste fills them all
  const boxes = [...document.querySelectorAll(".pin-box")], pin = document.getElementById("pin");
  if (boxes.length) {
    const fill = (digits, from = 0) => {
      [...String(digits).replace(/\D/g, "")].forEach((d, k) => { if (boxes[from + k]) boxes[from + k].value = d; });
      const next = boxes.find((b) => !b.value) || boxes[boxes.length - 1];
      next.focus();
    };
    boxes.forEach((b, i) => {
      b.addEventListener("input", () => {
        const v = b.value.replace(/\D/g, "");
        if (v.length > 1) { b.value = ""; fill(v, i); return; } // fast typing or autofill
        b.value = v;
        if (v && boxes[i + 1]) boxes[i + 1].focus();
      });
      b.addEventListener("keydown", (e) => {
        if (e.key === "Backspace" && !b.value && boxes[i - 1]) { boxes[i - 1].value = ""; boxes[i - 1].focus(); e.preventDefault(); }
        if (e.key === "ArrowLeft" && boxes[i - 1]) boxes[i - 1].focus();
        if (e.key === "ArrowRight" && boxes[i + 1]) boxes[i + 1].focus();
      });
      b.addEventListener("paste", (e) => { e.preventDefault(); fill((e.clipboardData || window.clipboardData).getData("text"), i); });
      b.addEventListener("focus", () => b.select());
    });
    // Remember name + PIN on this phone only if asked
    const name = document.getElementById("name"), remember = document.getElementById("remember");
    const saved = JSON.parse(localStorage.getItem("santa-leader") || "null");
    if (saved) {
      remember.checked = true;
      if (!name.value) name.value = saved.name || "";
      [...String(saved.pin || "")].forEach((d, k) => { if (boxes[k]) boxes[k].value = d; });
    }
    document.getElementById("unlock").addEventListener("submit", () => {
      pin.value = boxes.map((b) => b.value).join("");
      if (remember.checked) localStorage.setItem("santa-leader", JSON.stringify({ name: name.value, pin: pin.value }));
      else localStorage.removeItem("santa-leader");
    });
  }
</script>
</body>
</html>
