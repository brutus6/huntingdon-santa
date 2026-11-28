<?php
// Manage admin users (owners only): add people (they get a temporary password to change on first
// sign-in), reset someone's password, make someone an owner, or remove them.
declare(strict_types=1);
require __DIR__ . '/../update/lib.php';
date_default_timezone_set('Europe/London');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');

santa_session();
$me = santa_current_admin();
if (!$me || !empty($me['must_change']) || ($me['role'] ?? '') !== 'owner') { header('Location: ./'); exit; }
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$log = fn($msg) => @file_put_contents(__DIR__ . '/../update/data/admin-signins.log', date('c') . " $msg\n", FILE_APPEND | LOCK_EX);
$error = ''; $shown = null; // $shown = [name, email, temp password] to display once

if ($_SERVER['REQUEST_METHOD'] === 'POST' && santa_csrf_ok()) {
    $action = (string) ($_POST['action'] ?? '');
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    if ($action === 'add') {
        $name = santa_clean((string) ($_POST['name'] ?? ''), 60);
        $role = ($_POST['role'] ?? '') === 'owner' ? 'owner' : 'admin';
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) $error = 'Please enter a name and a valid email address.';
        else {
            $temp = santa_temp_password();
            $added = santa_admins_update(function (array &$users) use ($email, $name, $role, $temp) {
                if (isset($users[$email])) return false;
                $users[$email] = ['name' => $name, 'role' => $role, 'hash' => password_hash($temp, PASSWORD_DEFAULT), 'must_change' => true, 'created' => date('c')];
                return true;
            });
            if ($added) { $shown = [$name, $email, $temp]; $log("{$me['email']} added $email ($role)"); }
            else $error = 'There is already an admin with that email.';
        }
    } elseif ($action === 'reset' && $email !== $me['email']) {
        $temp = santa_temp_password();
        $done = santa_admins_update(function (array &$users) use ($email, $temp) {
            if (!isset($users[$email])) return null;
            $users[$email]['hash'] = password_hash($temp, PASSWORD_DEFAULT); $users[$email]['must_change'] = true;
            $users[$email]['fails'] = 0; unset($users[$email]['locked_until']);
            return $users[$email]['name'];
        });
        if ($done !== null) { $shown = [$done, $email, $temp]; $log("{$me['email']} reset password for $email"); }
    } elseif ($action === 'remove' && $email !== $me['email']) {
        santa_admins_update(function (array &$users) use ($email) { unset($users[$email]); });
        $log("{$me['email']} removed $email");
    } elseif ($action === 'role' && $email !== $me['email']) {
        $role = ($_POST['role'] ?? '') === 'owner' ? 'owner' : 'admin';
        santa_admins_update(function (array &$users) use ($email, $role) { if (isset($users[$email])) $users[$email]['role'] = $role; });
        $log("{$me['email']} set $email to $role");
    }
}
$users = santa_admins();
uasort($users, fn($a, $b) => strcmp(($a['role'] ?? '') . $a['name'], ($b['role'] ?? '') . $b['name']));
?><!doctype html>
<html lang="en-GB"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow"><title>Admin users | Huntingdon Santa</title>
<link rel="icon" href="/icons/favicon-32.png" type="image/png">
<link rel="stylesheet" href="admin.css">
</head><body><main>
<h1>👥 Admin users</h1>
<p class="small" style="color:#fff"><a href="./" style="color:#fff">← Admin home</a></p>

<?php if ($shown): ?>
  <div class="card notice">
    <b>Temporary password for <?= $h($shown[0]) ?></b> (<?= $h($shown[1]) ?>):<br>
    <span class="temp"><?= $h($shown[2]) ?></span><br>
    <span class="small">Send it to them privately, with the link <b>huntingdonsanta.co.uk/admin/</b>. They sign in with their email and this password, then choose their own. <b>It won't be shown again.</b></span>
  </div>
<?php endif; ?>
<?php if ($error): ?><p class="card err"><?= $h($error) ?></p><?php endif; ?>

<div class="card">
  <h2>Admins (<?= count($users) ?>)</h2>
  <table>
    <?php foreach ($users as $email => $u): ?>
      <tr><td><b><?= $h($u['name']) ?></b><?= $email === $me['email'] ? ' <span class="badge grey">you</span>' : '' ?><br>
        <span class="small"><?= $h($email) ?> · <?= ($u['role'] ?? '') === 'owner' ? 'Owner' : 'Admin' ?>
        <?= !empty($u['must_change']) ? ' · <span class="badge">waiting for first sign-in</span>' : '' ?>
        <?= !empty($u['locked_until']) && $u['locked_until'] > time() ? ' · <span class="badge">locked for 15 min</span>' : '' ?>
        <br>Last signed in: <?= !empty($u['last_login']) ? $h(date('D j M, H:i', strtotime($u['last_login']) ?: time())) : 'never' ?></span>
        <?php if ($email !== $me['email']): ?>
          <div class="row" style="margin-top:6px">
            <form method="post"><input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf']) ?>"><input type="hidden" name="email" value="<?= $h($email) ?>">
              <button class="mini" name="action" value="reset" onclick="return confirm('Give this person a new temporary password?')">Reset password</button></form>
            <form method="post"><input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf']) ?>"><input type="hidden" name="email" value="<?= $h($email) ?>">
              <input type="hidden" name="role" value="<?= ($u['role'] ?? '') === 'owner' ? 'admin' : 'owner' ?>">
              <button class="mini" name="action" value="role"><?= ($u['role'] ?? '') === 'owner' ? 'Make admin' : 'Make owner' ?></button></form>
            <form method="post"><input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf']) ?>"><input type="hidden" name="email" value="<?= $h($email) ?>">
              <button class="mini danger" name="action" value="remove" onclick="return confirm('Remove this admin? They will no longer be able to sign in.')">Remove</button></form>
          </div>
        <?php endif; ?>
      </td></tr>
    <?php endforeach; ?>
  </table>
</div>

<form class="card" method="post" autocomplete="off">
  <h2>Add an admin</h2>
  <p class="small"><b>Admins</b> can post sleigh updates, approve gallery photos and see visitor counts. <b>Owners</b> can also add and remove admins.</p>
  <input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="add">
  <label>Name <input type="text" name="name" required></label>
  <label>Email <input type="email" name="email" required></label>
  <label>Role <select name="role"><option value="admin">Admin</option><option value="owner">Owner</option></select></label>
  <button class="go green">Add and make a temporary password</button>
</form>
</main></body></html>
