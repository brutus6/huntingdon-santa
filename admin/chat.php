<?php
// Chat (admins): the "Ask Santa's helpers" chat on the website. Off / Practice (only signed-in admins see it) / Live
// (everyone, 8am-10pm). Shows the last 30 days of conversations, flags the ones passed to a volunteer, and lets an admin
// answer in the chat as "a volunteer" (the visitor sees it if they still have the website open, or when they come back).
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
$data = __DIR__ . '/../update/data';
santa_private_dir($data);
$file = $data . '/chat.json';
$setFile = $data . '/chat-settings.json';
$notice = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && santa_csrf_ok()) {
    $act = (string) ($_POST['action'] ?? '');
    $id = (string) ($_POST['conv'] ?? '');
    if (in_array($act, ['off', 'practice', 'live'], true)) {
        santa_json_update($setFile, function (array &$s) use ($act) { $s['mode'] = $act; });
        $notice = ['off' => '⏸️ The chat is switched off: nobody sees it.', 'practice' => '📝 Practice: only signed-in admins see the chat button (any time of day).',
                   'live' => '💬 The chat is LIVE: everyone sees it from 8am to 10pm.'][$act];
        @file_put_contents($data . '/admin-signins.log', date('c') . " $who set the chat to $act\n", FILE_APPEND | LOCK_EX);
    } elseif ($act === 'answer' && preg_match('~^[a-f0-9]{24}$~', $id)) {
        $text = santa_clean((string) ($_POST['text'] ?? ''), 800);
        if ($text !== '') {
            santa_json_update($file, function (array &$d) use ($id, $text, $who) {
                if (!isset($d['convs'][$id])) return;
                $d['convs'][$id]['msgs'][] = ['who' => 'team', 'text' => $text, 't' => time(), 'by' => $who];
                $d['convs'][$id]['last'] = time(); $d['convs'][$id]['pending'] = false; $d['convs'][$id]['human'] = false;
            });
            $notice = '✅ Your answer is in the chat.';
        }
    } elseif ($act === 'done' && preg_match('~^[a-f0-9]{24}$~', $id)) {
        santa_json_update($file, function (array &$d) use ($id) { if (isset($d['convs'][$id])) $d['convs'][$id]['human'] = false; });
        $notice = '✅ Marked as dealt with.';
    } elseif ($act === 'delete' && preg_match('~^[a-f0-9]{24}$~', $id)) {
        santa_json_update($file, function (array &$d) use ($id) { unset($d['convs'][$id]); });
        $notice = '🗑️ Conversation deleted.';
    }
}
$mode = (json_decode((string) @file_get_contents($setFile), true) ?: [])['mode'] ?? 'off';
$d = json_decode((string) @file_get_contents($file), true) ?: [];
$convs = $d['convs'] ?? [];
uasort($convs, fn($a, $b) => (($b['human'] ?? false) <=> ($a['human'] ?? false)) ?: (($b['last'] ?? 0) <=> ($a['last'] ?? 0)));
$needs = count(array_filter($convs, fn($c) => !empty($c['human'])));
$today = ($d['day'] ?? '') === date('Y-m-d') ? (int) ($d['today'] ?? 0) : 0;
$show = (int) ($_GET['all'] ?? 0) ? $convs : array_slice($convs, 0, 40, true);
$csrf = $h($_SESSION['csrf'] ?? '');
$when = fn(int $t) => date('Y-m-d') === date('Y-m-d', $t) ? date('H:i', $t) : date('D j M H:i', $t);
?><!doctype html>
<html lang="en-GB"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow"><title>Chat | Huntingdon Santa</title>
<link rel="icon" href="/icons/favicon-32.png" type="image/png">
<link rel="stylesheet" href="admin.css">
<style>
.msg { margin: 6px 0; padding: 8px 12px; border-radius: 14px; max-width: 88%; white-space: pre-wrap; overflow-wrap: anywhere; }
.msg.you { background: #f3ece4; } .msg.helper { background: #e3f6e9; margin-left: auto; } .msg.team { background: #fff3cd; margin-left: auto; }
.msg small { display: block; color: #7a6a62; font-size: .75rem; }
.conv textarea { width: 100%; font: inherit; padding: 8px; border-radius: 10px; border: 2px solid #e6d9cc; min-height: 64px; }
.conv.flag { border: 3px solid #d7263d; }
</style>
</head><body><main>
<nav class="who"><a href="./">← Admin home</a><a href="/">Website</a></nav>
<h1>💬 Chat</h1>
<?php if ($notice): ?><p class="card notice"><?= $h($notice) ?></p><?php endif; ?>

<div class="card">
  <h2>Ask Santa's helpers</h2>
  <p><?= $mode === 'live' ? '<span class="badge ok">LIVE</span> Everyone sees the 💬 chat button on the website from 8am to 10pm.'
       : ($mode === 'practice' ? '<span class="badge grey">PRACTICE</span> Only signed-in admins see the chat button (any time). Try it on the website in this browser.'
       : '<span class="badge grey">OFF</span> Nobody sees the chat.') ?></p>
  <p class="small">Answers come from the NAS: simple questions (where's Santa, hello, thank you) straight away, anything else from Claude using the website,
     tonight's planned roads, the live sleigh position and the leaders' status. Complaints, upset people, special requests and anything it isn't sure about
     are passed to a volunteer: Tom gets a Home Assistant notification and the conversation is flagged here, so you can answer below.
     <?= $today ?> visitor message<?= $today === 1 ? '' : 's' ?> today (limit 400).</p>
  <form method="post" class="row"><input type="hidden" name="csrf" value="<?= $csrf ?>">
    <?php if ($mode !== 'live'): ?><button class="go green" name="action" value="live" onclick="return confirm('Show the chat to everyone on the website (8am to 10pm)?')">Switch on for everyone (live)</button><?php endif; ?>
    <?php if ($mode !== 'practice'): ?><button class="go draft" name="action" value="practice">Practice (admins only)</button><?php endif; ?>
    <?php if ($mode !== 'off'): ?><button class="go" name="action" value="off">Switch off</button><?php endif; ?>
  </form>
</div>

<h2 style="color:#fff">Conversations<?= $needs ? ' <span class="badge">' . $needs . ' need a volunteer</span>' : '' ?></h2>
<?php if (!$convs): ?><p class="card small">No conversations yet. They're kept for 30 days.</p><?php endif; ?>
<?php foreach ($show as $id => $c): ?>
  <div class="card conv<?= !empty($c['human']) ? ' flag' : '' ?>" id="c<?= $h($id) ?>">
    <p class="small"><?= !empty($c['human']) ? '<span class="badge">Needs a volunteer</span> ' : '' ?><?= !empty($c['test']) ? '<span class="badge grey">admin test</span> ' : '' ?>
      Started <?= $h($when((int) ($c['started'] ?? 0))) ?><?= !empty($c['email']) ? ' · email: <a href="mailto:' . $h($c['email']) . '?subject=' . rawurlencode('Your question to Huntingdon Santa') . '">' . $h($c['email']) . '</a>' : '' ?><?= !empty($c['pending']) ? ' · <i>waiting for the helper…</i>' : '' ?></p>
    <?php foreach ($c['msgs'] ?? [] as $m): ?>
      <div class="msg <?= $h($m['who']) ?>"><small><?= $m['who'] === 'you' ? 'Visitor' : ($m['who'] === 'team' ? 'Volunteer (' . $h($m['by'] ?? '') . ')' : 'Automatic helper') ?> · <?= $h($when((int) $m['t'])) ?></small><?= $h($m['text']) ?><?= !empty($m['buttons']) ? '<small>Buttons: ' . $h(implode(', ', $m['buttons'])) . '</small>' : '' ?></div>
    <?php endforeach; ?>
    <details<?= !empty($c['human']) ? ' open' : '' ?>><summary class="small">Answer as a volunteer</summary>
      <form method="post"><input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="conv" value="<?= $h($id) ?>">
        <textarea name="text" maxlength="800" placeholder="Your answer (shown in their chat as 'one of the team')"></textarea>
        <div class="row"><button class="go green" name="action" value="answer">Send answer</button>
          <?php if (!empty($c['human'])): ?><button class="mini" name="action" value="done">Mark as dealt with</button><?php endif; ?>
          <button class="mini danger" name="action" value="delete" onclick="return confirm('Delete this conversation?')">Delete</button></div>
      </form>
    </details>
  </div>
<?php endforeach; ?>
<?php if (count($show) < count($convs)): ?><p><a class="mini" href="?all=1">Show all <?= count($convs) ?></a></p><?php endif; ?>
<nav class="who" style="margin-top:16px"><a href="./">← Admin home</a><a href="/">Website</a></nav>
</main></body></html>
