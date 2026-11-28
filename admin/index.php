<?php
// Huntingdon Santa admin area: one page linking to every admin tool.
// Sign-in: "Sign in with Google" for approved accounts once set up (GitHub secrets GOOGLE_CLIENT_ID and
// ADMIN_EMAILS); until then the leaders' PIN. The sign-in also opens gallery approvals and visitor counts.
declare(strict_types=1);
require __DIR__ . '/../update/lib.php';
date_default_timezone_set('Europe/London');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');

$cfg = is_file(__DIR__ . '/../update/config.php') ? require __DIR__ . '/../update/config.php' : null;
santa_session();
$google = santa_google_on($cfg);
$dataDir = __DIR__ . '/../update/data';
santa_private_dir($dataDir);
$ipKey = hash('sha256', 'admin|' . santa_client_ip($_SERVER));
$error = '';

// Sign in with Google (the page's script posts the token here)
if (isset($_POST['credential']) && $google) {
    header('Content-Type: application/json');
    if (!santa_rate_ok($dataDir . '/admin-rate.json', $ipKey, 10, 900)) { echo '{"ok":false,"message":"Too many tries. Please wait 15 minutes."}'; exit; }
    $email = santa_google_email($cfg, (string) $_POST['credential']);
    if ($email === '') { echo '{"ok":false,"message":"That Google account isn\'t on the approved list."}'; exit; }
    session_regenerate_id(true);
    $_SESSION['santa_ok'] = time(); $_SESSION['santa_admin'] = $email; $_SESSION['csrf'] = bin2hex(random_bytes(16));
    @file_put_contents($dataDir . '/admin-signins.log', date('c') . " $email\n", FILE_APPEND | LOCK_EX);
    echo '{"ok":true}'; exit;
}
// Leaders' PIN (only until Google sign-in is set up)
if (isset($_POST['pin']) && !$google) {
    if (!santa_rate_ok($dataDir . '/admin-rate.json', $ipKey, 5, 900)) $error = 'Too many tries. Please wait 15 minutes.';
    elseif (is_array($cfg) && password_verify((string) $_POST['pin'], (string) ($cfg['pin_hash'] ?? ''))) {
        session_regenerate_id(true);
        $_SESSION['santa_ok'] = time(); $_SESSION['csrf'] = bin2hex(random_bytes(16));
    } else $error = 'Wrong PIN.';
}
if (isset($_POST['signout'])) { $_SESSION = []; session_destroy(); header('Location: ./'); exit; }
$ok = santa_is_admin($cfg);
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');

// Numbers for the tiles
$pending = $ok ? count(glob($dataDir . '/gallery-pending/*.json') ?: []) : 0;
$live = $ok ? count(json_decode((string) @file_get_contents(__DIR__ . '/../gallery/media/items.json'), true) ?: []) : 0;
$subs = $ok ? (json_decode((string) @file_get_contents(__DIR__ . '/../api/data/push-subscriptions.json'), true) ?: []) : [];
$perArea = [];
foreach ($subs as $s) $perArea[$s['area'] ?? '?'] = ($perArea[$s['area'] ?? '?'] ?? 0) + 1;
arsort($perArea);
$today = date('Y-m-d');
$stats = $ok ? (json_decode((string) @file_get_contents(__DIR__ . '/../api/data/stats-' . date('Y-m') . '.json'), true) ?: []) : [];
$views = $stats[$today]['view_home'] ?? 0;
$status = $ok ? json_decode((string) @file_get_contents(__DIR__ . '/../sleigh-status.json'), true) : null;
if (is_array($status) && ($status['level'] ?? 'green') !== 'green' && substr((string) ($status['updated'] ?? ''), 0, 10) !== $today) $status = null;
$level = $status['level'] ?? 'green';
?><!doctype html>
<html lang="en-GB"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow"><title>Admin | Huntingdon Santa</title>
<link rel="icon" href="/icons/favicon-32.png" type="image/png">
<style>
  :root { --red: #b3121f; --red-dark: #7d0b15; --ink: #2a1a14; --muted: #7a6a62; --cream: #fff8ef; }
  * { box-sizing: border-box; }
  body { margin: 0; font: 16px/1.45 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: var(--ink);
         background: linear-gradient(180deg, var(--red) 0, var(--red-dark) 200px, #f6ede2 200px); min-height: 100vh; }
  main { max-width: 760px; margin: 0 auto; padding: 18px 14px 40px; }
  h1 { color: #fff; margin: 4px 0 14px; font-size: 1.5rem; }
  .card { background: #fff; border-radius: 16px; padding: 16px; margin: 12px 0; box-shadow: 0 6px 18px rgba(60,10,10,.14); }
  .who { display: flex; justify-content: space-between; align-items: center; gap: 10px; color: #fff; margin-bottom: 6px; font-size: .9rem; }
  .who button { background: rgba(255,255,255,.2); color: #fff; border: 0; border-radius: 999px; padding: 6px 12px; font: inherit; cursor: pointer; }
  .tiles { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
  @media (min-width: 620px) { .tiles { grid-template-columns: repeat(3, 1fr); } }
  .tile { display: block; background: #fff; border-radius: 16px; padding: 14px; text-decoration: none; color: inherit; box-shadow: 0 6px 18px rgba(60,10,10,.12); border: 2px solid transparent; }
  .tile:hover { border-color: #f2c14e; }
  .tile .i { font-size: 1.8rem; display: block; }
  .tile b { display: block; color: var(--red-dark); margin: 4px 0 2px; }
  .tile small { color: var(--muted); }
  .badge { display: inline-block; background: #d7263d; color: #fff; border-radius: 999px; padding: 0 8px; font-size: .78rem; font-weight: 700; }
  .badge.ok { background: #2bb35a; }
  h2 { font-size: 1.05rem; color: var(--red-dark); margin: 20px 0 6px; }
  .now { display: flex; gap: 10px; align-items: center; } .dot { width: 18px; height: 18px; border-radius: 50%; flex: none; }
  .green .dot { background: #2bb35a; } .amber .dot { background: #f0a30a; } .red .dot { background: #d7263d; }
  table { width: 100%; border-collapse: collapse; } td { padding: 4px 0; border-bottom: 1px solid #f0e6dc; } td:last-child { text-align: right; font-weight: 700; }
  input[type=password] { font: inherit; padding: 12px; border-radius: 12px; border: 2px solid #e6d9cc; width: 160px; }
  .go { font: inherit; font-weight: 700; padding: 12px 18px; border-radius: 999px; border: 0; background: var(--red); color: #fff; cursor: pointer; }
  .err { color: #a3172b; font-weight: 600; } .small { color: var(--muted); font-size: .85rem; }
</style></head><body><main>
<h1>🔒 Huntingdon Santa admin</h1>
<?php if (!$ok): ?>
  <div class="card">
    <?php if ($google): ?>
      <p>Sign in with an approved Google account.</p>
      <div id="g_id_onload" data-client_id="<?= $h($cfg['google_client_id']) ?>" data-callback="onGoogle" data-auto_prompt="false"></div>
      <div class="g_id_signin" data-type="standard" data-size="large" data-text="signin_with" data-shape="pill"></div>
      <p class="err" id="gerr"></p>
      <script src="https://accounts.google.com/gsi/client" async></script>
      <script>
        function onGoogle(r) {
          fetch("./", { method: "POST", body: new URLSearchParams({ credential: r.credential }) }).then((x) => x.json())
            .then((j) => (j.ok ? location.reload() : (document.getElementById("gerr").textContent = j.message)))
            .catch(() => (document.getElementById("gerr").textContent = "Sign-in failed. Please try again."));
        }
      </script>
    <?php else: ?>
      <form method="post"><p>Enter the PIN to open the admin area.</p>
        <input type="password" name="pin" inputmode="numeric" autofocus aria-label="PIN"> <button class="go">Open</button></form>
      <?php if ($error): ?><p class="err"><?= $h($error) ?></p><?php endif; ?>
    <?php endif; ?>
  </div>
  <p class="small" style="text-align:center"><a href="/">← Back to the website</a></p>
<?php else: ?>
  <div class="who"><span><?= !empty($_SESSION['santa_admin']) ? 'Signed in as ' . $h($_SESSION['santa_admin']) : 'Signed in with the PIN' ?></span>
    <form method="post"><button name="signout" value="1">Sign out</button></form></div>

  <div class="card now <?= $h($level) ?>"><span class="dot"></span>
    <div><b>Sleigh status now:</b> <?= $h($status['message'] ?? 'No reported issues') ?>
      <span class="small"><?= $status ? '· ' . $h(date('D j M, H:i', strtotime((string) $status['updated']) ?: time())) : '' ?></span></div></div>

  <div class="tiles">
    <a class="tile" href="/update/"><span class="i">🛷</span><b>Post a sleigh update</b><small>Green, amber or red message for tonight</small></a>
    <a class="tile" href="/update/gallery.php"><span class="i">📸</span><b>Gallery approvals</b>
      <small><?= $pending ? '<span class="badge">' . $pending . ' waiting</span>' : '<span class="badge ok">none waiting</span>' ?> · <?= $live ?> live</small></a>
    <a class="tile" href="/update/stats.php"><span class="i">📊</span><b>Visitor counts</b><small><?= $views ?> main page views today</small></a>
    <a class="tile" href="https://live.greenalp.com/HuntingdonSanta" target="_blank" rel="noopener"><span class="i">📍</span><b>Live tracker map</b><small>GreenAlp, full screen</small></a>
    <a class="tile" href="/wp-admin/" target="_blank" rel="noopener"><span class="i">🧩</span><b>WordPress</b><small>Donate page, cookie policy, users</small></a>
    <a class="tile" href="/gallery/" target="_blank" rel="noopener"><span class="i">🖼️</span><b>Public gallery</b><small>See it as visitors do</small></a>
    <a class="tile" href="https://search.google.com/search-console" target="_blank" rel="noopener"><span class="i">🔎</span><b>Search Console</b><small>Google indexing and sitemap</small></a>
    <a class="tile" href="https://github.com/brutus6/huntingdon-santa" target="_blank" rel="noopener"><span class="i">🛠️</span><b>Website code</b><small>GitHub: changes, deploys and secrets</small></a>
    <a class="tile" href="https://my.bluehost.com/" target="_blank" rel="noopener"><span class="i">🗄️</span><b>Bluehost</b><small>Hosting, File Manager, DNS</small></a>
    <a class="tile" href="https://dash.cloudflare.com/" target="_blank" rel="noopener"><span class="i">🛡️</span><b>Cloudflare</b><small>Turnstile (gallery robot check)</small></a>
  </div>

  <h2>🔔 Reminder sign-ups (<?= count($subs) ?>)</h2>
  <div class="card"><table>
    <?php foreach ($perArea as $a => $n): ?><tr><td><?= $h($a) ?></td><td><?= $n ?></td></tr><?php endforeach; ?>
    <?php if (!$perArea): ?><tr><td>No one has signed up yet</td><td></td></tr><?php endif; ?>
  </table></div>
  <p class="small" style="text-align:center"><a href="/">← Back to the website</a></p>
<?php endif; ?>
</main></body></html>
