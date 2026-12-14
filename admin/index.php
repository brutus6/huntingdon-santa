<?php
// Huntingdon Santa admin area: sign in (email + password), then one page linking to every admin tool.
// First time only (no accounts yet): the leaders' PIN opens it so the owner can create their account.
// Owners add other admins in /admin/users.php; new admins get a temporary password they must change.
declare(strict_types=1);
require __DIR__ . '/../update/lib.php';
date_default_timezone_set('Europe/London');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');

$cfg = is_file(__DIR__ . '/../update/config.php') ? require __DIR__ . '/../update/config.php' : null;
santa_session();
$dataDir = __DIR__ . '/../update/data';
santa_private_dir($dataDir);
$ipKey = hash('sha256', 'admin|' . santa_client_ip($_SERVER));
$error = ''; $notice = '';
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$log = fn($msg) => @file_put_contents($dataDir . '/admin-signins.log', date('c') . " $msg\n", FILE_APPEND | LOCK_EX);

if (isset($_POST['signout'])) { $_SESSION = []; session_destroy(); header('Location: ./'); exit; }

$accounts = santa_accounts_exist();
// ---- Sign in ----
if (isset($_POST['email'], $_POST['password']) && !isset($_POST['new1'])) {
    if (!santa_rate_ok($dataDir . '/admin-rate.json', $ipKey, 20, 900)) $error = 'Too many tries. Please wait 15 minutes.';
    else {
        $email = strtolower(trim((string) $_POST['email']));
        $error = santa_check_login($email, (string) $_POST['password']);
        if ($error === '') { santa_sign_in_as($email); $log("sign-in $email"); header('Location: ./'); exit; }
        $log("failed sign-in $email");
    }
}
// ---- First-time setup: leaders' PIN, only while there are no accounts ----
if (isset($_POST['pin']) && !$accounts) {
    if (!santa_rate_ok($dataDir . '/admin-rate.json', $ipKey, 5, 900)) $error = 'Too many tries. Please wait 15 minutes.';
    elseif (is_array($cfg) && password_verify((string) $_POST['pin'], (string) ($cfg['pin_hash'] ?? ''))) {
        session_regenerate_id(true);
        $_SESSION = ['santa_ok' => time(), 'santa_pin' => 1, 'csrf' => bin2hex(random_bytes(16))];
    } else $error = 'Wrong PIN.';
}
// ---- Create the owner account (first time) ----
if (isset($_POST['create_owner']) && !$accounts && !empty($_SESSION['santa_pin']) && santa_csrf_ok()) {
    $name = santa_clean((string) ($_POST['name'] ?? ''), 60);
    $email = strtolower(trim((string) ($_POST['email_new'] ?? '')));
    $p1 = (string) ($_POST['new1'] ?? ''); $p2 = (string) ($_POST['new2'] ?? '');
    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) $error = 'Please enter your name and a valid email address.';
    elseif ($p1 !== $p2) $error = "The two passwords don't match.";
    elseif ($problem = santa_password_problem($p1, $email)) $error = $problem;
    else {
        santa_admins_update(function (array &$users) use ($name, $email, $p1) {
            if ($users) return; // someone beat us to it
            $users[$email] = ['name' => $name, 'role' => 'owner', 'hash' => password_hash($p1, PASSWORD_DEFAULT), 'created' => date('c'), 'must_change' => false];
        });
        santa_sign_in_as($email); $log("owner account created $email");
        header('Location: ./'); exit;
    }
}
// ---- Change my password (forced after a temporary password, or by choice) ----
$me = santa_current_admin();
if ($me && isset($_POST['new1']) && !isset($_POST['create_owner']) && santa_csrf_ok()) {
    $cur = (string) ($_POST['current'] ?? ''); $p1 = (string) ($_POST['new1'] ?? ''); $p2 = (string) ($_POST['new2'] ?? '');
    if (!password_verify($cur, (string) $me['hash'])) $error = 'Your current password is wrong.';
    elseif ($p1 !== $p2) $error = "The two new passwords don't match.";
    elseif ($p1 === $cur) $error = 'Please choose a different password from the old one.';
    elseif ($problem = santa_password_problem($p1, $me['email'])) $error = $problem;
    else {
        $email = $me['email'];
        santa_admins_update(function (array &$users) use ($email, $p1) {
            $users[$email]['hash'] = password_hash($p1, PASSWORD_DEFAULT); $users[$email]['must_change'] = false; $users[$email]['changed'] = date('c');
        });
        $log("password changed $email");
        $notice = '✅ Password changed.';
        $me = santa_current_admin();
    }
}

$accounts = santa_accounts_exist();
$ok = santa_is_admin($cfg);
$mustChange = $me && !empty($me['must_change']);
$wantChange = $me && (isset($_GET['password']) || ($error !== '' && isset($_POST['new1'])));

// Numbers for the tiles
if ($ok) {
    $pending = count(glob($dataDir . '/gallery-pending/*.json') ?: []);
    $openReports = count(array_filter(json_decode((string) @file_get_contents($dataDir . '/gallery-reports.json'), true) ?: [], fn($r) => !empty($r['open'])));
    $live = count(json_decode((string) @file_get_contents(__DIR__ . '/../gallery/media/items.json'), true) ?: []);
    $subs = json_decode((string) @file_get_contents(__DIR__ . '/../api/data/push-subscriptions.json'), true) ?: [];
    $perArea = [];
    foreach ($subs as $s) $perArea[$s['area'] ?? '?'] = ($perArea[$s['area'] ?? '?'] ?? 0) + 1;
    arsort($perArea);
    $today = date('Y-m-d');
    $stats = json_decode((string) @file_get_contents(__DIR__ . '/../api/data/stats-' . date('Y-m') . '.json'), true) ?: [];
    $views = $stats[$today]['view_home'] ?? 0;
    $chatMode = (json_decode((string) @file_get_contents($dataDir . '/chat-settings.json'), true) ?: [])['mode'] ?? 'off';
    $chatNeeds = count(array_filter((json_decode((string) @file_get_contents($dataDir . '/chat.json'), true) ?: [])['convs'] ?? [], fn($c) => !empty($c['human'])));
    $status = json_decode((string) @file_get_contents(__DIR__ . '/../sleigh-status.json'), true);
    if (is_array($status) && substr((string) ($status['updated'] ?? ''), 0, 10) !== $today) $status = null; // resets at midnight
    $level = $status['level'] ?? 'green';
    // "Still to do" list at the top of the dashboard
    $todo = [];
    $days = fn($d) => (int) round((strtotime($d) - strtotime($today)) / 86400);
    foreach (santa_routes_todo() as [$round, $date, $why]) {
        $n = $days($date);
        $todo[] = ['href' => 'routes.php?round=' . rawurlencode($round) . '#' . santa_round_anchor($round), 'soon' => $n <= 3,
            'text' => "Roads for <b>" . $h($round) . "</b>", 'more' => date('D j M', strtotime($date)) . ($n === 0 ? ' (today!)' : ($n === 1 ? ' (tomorrow)' : " (in $n days)")) . " · $why"];
    }
    if ($openReports) $todo[] = ['href' => '/update/gallery.php', 'soon' => true, 'text' => "🚩 <b>$openReports reported</b> gallery item" . ($openReports === 1 ? '' : 's') . ' to review', 'more' => ''];
    if ($pending) $todo[] = ['href' => '/update/gallery.php', 'soon' => false, 'text' => "<b>$pending</b> gallery item" . ($pending === 1 ? '' : 's') . ' waiting for approval', 'more' => ''];
    if ($me && ($me['role'] ?? '') === 'owner') {
        $waiting = array_keys(array_filter(santa_admins(), fn($u) => !empty($u['must_change'])));
        if ($waiting) $todo[] = ['href' => 'users.php', 'soon' => false, 'text' => count($waiting) . ' admin' . (count($waiting) === 1 ? " hasn't" : "s haven't") . ' signed in yet', 'more' => 'they still need their temporary password'];
    }
}
?><!doctype html>
<html lang="en-GB"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow"><title>Admin | Huntingdon Santa</title>
<link rel="icon" href="/icons/favicon-32.png" type="image/png">
<link rel="stylesheet" href="admin.css">
</head><body><main>
<h1>🔒 Huntingdon Santa admin</h1>
<?php if ($notice): ?><p class="card notice"><?= $h($notice) ?></p><?php endif; ?>

<?php if (!$me && !$ok && $accounts): ?>
  <!-- Sign in -->
  <form class="card" method="post" autocomplete="on">
    <label>Email <input type="email" name="email" autocomplete="username" required autofocus></label>
    <label>Password <input type="password" name="password" autocomplete="current-password" required></label>
    <button class="go">Sign in</button>
    <?php if ($error): ?><p class="err"><?= $h($error) ?></p><?php endif; ?>
    <p class="small">Forgotten your password? Ask Tom to reset it.</p>
  </form>

<?php elseif (!$accounts && empty($_SESSION['santa_pin'])): ?>
  <!-- First time: PIN -->
  <form class="card" method="post"><p><b>First-time setup.</b> Enter the leaders' PIN to create the owner account.</p>
    <input type="password" name="pin" inputmode="numeric" autofocus aria-label="PIN"> <button class="go">Continue</button>
    <?php if ($error): ?><p class="err"><?= $h($error) ?></p><?php endif; ?></form>

<?php elseif (!$accounts): ?>
  <!-- First time: create the owner account -->
  <form class="card" method="post" autocomplete="on">
    <h2>Create the owner account</h2>
    <p class="small">This is your own sign-in. As owner you can add other admins and reset their passwords. After this, the PIN no longer opens the admin area.</p>
    <input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf'] ?? '') ?>"><input type="hidden" name="create_owner" value="1">
    <label>Your name <input type="text" name="name" autocomplete="name" required value="<?= $h($_POST['name'] ?? '') ?>"></label>
    <label>Email <input type="email" name="email_new" autocomplete="username" required value="<?= $h($_POST['email_new'] ?? '') ?>"></label>
    <label>Password (at least 10 characters) <input type="password" name="new1" autocomplete="new-password" required minlength="10"></label>
    <label>Password again <input type="password" name="new2" autocomplete="new-password" required minlength="10"></label>
    <button class="go">Create my account</button>
    <?php if ($error): ?><p class="err"><?= $h($error) ?></p><?php endif; ?>
  </form>

<?php elseif ($mustChange || $wantChange): ?>
  <!-- Change password -->
  <form class="card" method="post" autocomplete="on">
    <h2><?= $mustChange ? 'Welcome! Please choose your own password' : 'Change my password' ?></h2>
    <?php if ($mustChange): ?><p class="small">You signed in with a temporary password. Choose your own to carry on.</p><?php endif; ?>
    <input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf'] ?? '') ?>">
    <input type="email" name="email" autocomplete="username" value="<?= $h($me['email']) ?>" hidden>
    <label><?= $mustChange ? 'Temporary password' : 'Current password' ?> <input type="password" name="current" autocomplete="current-password" required></label>
    <label>New password (at least 10 characters) <input type="password" name="new1" autocomplete="new-password" required minlength="10"></label>
    <label>New password again <input type="password" name="new2" autocomplete="new-password" required minlength="10"></label>
    <button class="go">Save my password</button>
    <?php if ($error): ?><p class="err"><?= $h($error) ?></p><?php endif; ?>
    <?php if (!$mustChange): ?><p class="small"><a href="./">← Back</a></p><?php endif; ?>
  </form>
  <form method="post" class="center"><button class="link" name="signout" value="1">Sign out</button></form>

<?php else: ?>
  <!-- Dashboard -->
  <div class="who"><span><?= $me ? 'Signed in as ' . $h($me['name'] ?? $me['email']) : 'Signed in with the PIN (first-time setup)' ?></span>
    <span class="row"><?php if ($me): ?><a href="?password=1">Change my password</a><?php endif; ?>
    <form method="post" style="display:inline"><button class="link light" name="signout" value="1">Sign out</button></form></span></div>

  <div class="card todo">
    <h2>📝 Still to do</h2>
    <?php if ($todo): ?><ul>
      <?php foreach ($todo as $t): ?><li class="<?= $t['soon'] ? 'soon' : '' ?>"><a href="<?= $h($t['href']) ?>"><?= $t['text'] ?></a><?php if ($t['more']): ?><br><span class="small"><?= $h($t['more']) ?></span><?php endif; ?></li><?php endforeach; ?>
    </ul><?php else: ?><p class="small" style="margin:0">✅ All done: every upcoming round's roads are on the website and nothing is waiting.</p><?php endif; ?>
  </div>

  <div class="card now <?= $h($level) ?>"><span class="dot"></span>
    <div><b>Sleigh status now:</b> <?= $h($status['message'] ?? 'No reported issues') ?>
      <span class="small"><?= $status ? '· ' . $h(date('D j M, H:i', strtotime((string) $status['updated']) ?: time())) : '' ?></span></div></div>

  <div class="tiles">
    <a class="tile" href="/update/"><span class="i">🛷</span><b>Post a sleigh update</b><small>Green, amber or red message for tonight</small></a>
    <a class="tile" href="/update/gallery.php"><span class="i">📸</span><b>Gallery approvals</b>
      <small><?= $openReports ? '<span class="badge">🚩 ' . $openReports . ' reported</span> ' : '' ?><?= $pending ? '<span class="badge">' . $pending . ' waiting</span>' : '<span class="badge ok">none waiting</span>' ?> · <?= $live ?> live</small></a>
    <a class="tile" href="/update/stats.php"><span class="i">📊</span><b>Visitor counts</b><small><?= $views ?> main page views today</small></a>
    <a class="tile" href="routes.php"><span class="i">🗺️</span><b>Route planner</b><small>Rough list of roads for each round</small></a>
    <a class="tile" href="sleigh.php"><span class="i">📡</span><b>Sleigh tracker</b><small>Position feed and "Santa's nearby" alerts</small></a>
    <a class="tile" href="chat.php"><span class="i">💬</span><b>Chat<?= $chatNeeds ? ' <span class="badge">' . $chatNeeds . '</span>' : '' ?></b><small>SantAI: <?= htmlspecialchars($chatMode) ?><?= $chatNeeds ? ', ' . $chatNeeds . ' need a volunteer' : '' ?></small></a>
    <?php if ($me && ($me['role'] ?? '') === 'owner'): ?>
    <a class="tile" href="users.php"><span class="i">👥</span><b>Manage admin users</b><small>Add people, reset passwords</small></a>
    <?php endif; ?>
    <?php $ownMap = (santa_sleigh_settings()['map'] ?? 'own') !== 'greenalp'; ?>
    <form method="post" action="sleigh.php" class="tile" style="margin:0"><input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf'] ?? '') ?>">
      <span class="i">📍</span><b>Live map: <?= $ownMap ? 'our own map' : 'GreenAlp (back-up)' ?></b>
      <small><?= $ownMap ? '<span class="badge ok">OUR MAP</span>' : '<span class="badge">GREENALP</span>' ?> · <a href="/#track" target="_blank" rel="noopener">open it</a></small>
      <?php if ($ownMap): ?><button class="go" name="action" value="map_greenalp" style="margin-top:8px" onclick="return confirm('Switch the website to the GreenAlp map?')">Switch to GreenAlp</button>
      <?php else: ?><button class="go green" name="action" value="map_own" style="margin-top:8px" onclick="return confirm('Switch the website to our own map?')">Switch to our map</button><?php endif; ?>
    </form>
    <a class="tile" href="/wp-admin/" target="_blank" rel="noopener"><span class="i">🧩</span><b>WordPress</b><small>Donate page, cookie policy, users</small></a>
    <a class="tile" href="/gallery/" target="_blank" rel="noopener"><span class="i">🖼️</span><b>Public gallery</b><small>See it as visitors do</small></a>
    <a class="tile" href="https://search.google.com/search-console" target="_blank" rel="noopener"><span class="i">🔎</span><b>Search Console</b><small>Google indexing and sitemap</small></a>
    <a class="tile" href="https://github.com/brutus6/huntingdon-santa" target="_blank" rel="noopener"><span class="i">🛠️</span><b>Website code</b><small>GitHub: changes, deploys and secrets</small></a>
    <a class="tile" href="https://my.bluehost.com/" target="_blank" rel="noopener"><span class="i">🗄️</span><b>Bluehost</b><small>Hosting, File Manager, DNS</small></a>
    <a class="tile" href="https://dash.cloudflare.com/" target="_blank" rel="noopener"><span class="i">🛡️</span><b>Cloudflare</b><small>Turnstile (gallery robot check)</small></a>
  </div>
  <?php if (!$me): ?><p class="card small">👉 Next step: <a href="./">refresh</a> and create the owner account, so the admin area stops using the PIN.</p><?php endif; ?>

  <h2>🔔 Reminder sign-ups (<?= count($subs) ?>)</h2>
  <div class="card"><table>
    <?php foreach ($perArea as $a => $n): ?><tr><td><?= $h($a) ?></td><td><?= $n ?></td></tr><?php endforeach; ?>
    <?php if (!$perArea): ?><tr><td>No one has signed up yet</td><td></td></tr><?php endif; ?>
  </table></div>
<?php endif; ?>
<p class="small center"><a href="/">← Back to the website</a></p>
</main></body></html>
