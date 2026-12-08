<?php
// Chat (admins): the SantAI chat on the website. Off / Practice (only signed-in admins see it) / Live (everyone, 8am-10pm).
//   chat.php            the switch and the last 30 days of conversations (refreshes itself every 20 s unless you're typing)
//   chat.php?c=<id>     one conversation, live: new messages appear as they come; ✋ Take over (SantAI stops answering it and
//                       the visitor sees "One of the team has joined the chat"), reply without reloading, ↩️ Hand back to SantAI.
//                       A takeover ends by itself 30 minutes after the volunteer's last message (SANTA_CHAT_TAKEOVER_SECS).
//   chat.php?c=<id>&json=1&after=<n>   new messages for the live view
declare(strict_types=1);
require __DIR__ . '/../update/lib.php';
date_default_timezone_set('Europe/London');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');

$cfg = is_file(__DIR__ . '/../update/config.php') ? require __DIR__ . '/../update/config.php' : null;
santa_session();
$isAjax = !empty($_POST['ajax']) || !empty($_GET['json']);
if (!santa_is_admin($cfg)) {
    if ($isAjax) { http_response_code(403); header('Content-Type: application/json'); echo '{"ok":false,"error":"Please sign in again."}'; exit; }
    header('Location: ./'); exit;
}
$me = santa_current_admin();
$who = $me['name'] ?? 'PIN';
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$data = __DIR__ . '/../update/data';
santa_private_dir($data);
$file = $data . '/chat.json';
$setFile = $data . '/chat-settings.json';
$notice = '';
$validId = fn($id) => (bool) preg_match('~^[a-f0-9]{24}$~', (string) $id);
$when = fn(int $t) => date('Y-m-d') === date('Y-m-d', $t) ? date('H:i', $t) : date('D j M H:i', $t);
$label = fn(array $m) => $m['who'] === 'you' ? 'Visitor' : ($m['who'] === 'team' ? 'You / volunteer (' . ($m['by'] ?? '') . ')' : ($m['who'] === 'note' ? '' : 'SantAI'));
/** Messages for the live view, numbered from 1. */
$forView = function (array $c, int $after) use ($when, $label) {
    $out = [];
    foreach ($c['msgs'] ?? [] as $i => $m) if ($i + 1 > $after)
        $out[] = ['n' => $i + 1, 'who' => $m['who'], 'label' => $label($m), 'when' => $when((int) $m['t']), 'text' => $m['text'], 'buttons' => $m['buttons'] ?? []];
    return $out;
};
$jsonOut = function (array $a) { header('Content-Type: application/json'); echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; };

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!santa_csrf_ok()) { if ($isAjax) $jsonOut(['ok' => false, 'error' => 'Please reload the page.']); }
    else {
        $act = (string) ($_POST['action'] ?? '');
        $id = (string) ($_POST['conv'] ?? '');
        if (in_array($act, ['off', 'practice', 'live'], true)) {
            santa_json_update($setFile, function (array &$s) use ($act) { $s['mode'] = $act; });
            $notice = ['off' => '⏸️ The chat is switched off: nobody sees it.', 'practice' => '📝 Practice: only signed-in admins see the chat button (any time of day).',
                       'live' => '💬 The chat is LIVE: everyone sees it from 8am to 10pm.'][$act];
            @file_put_contents($data . '/admin-signins.log', date('c') . " $who set the chat to $act\n", FILE_APPEND | LOCK_EX);
        } elseif ($act === 'answer' && $validId($id)) {
            $text = santa_clean((string) ($_POST['text'] ?? ''), 800);
            if ($text !== '') {
                santa_json_update($file, function (array &$d) use ($id, $text, $who) {
                    if (!isset($d['convs'][$id])) return;
                    $c = &$d['convs'][$id];
                    $c['msgs'][] = ['who' => 'team', 'text' => $text, 't' => time(), 'by' => $who];
                    $c['last'] = time(); $c['pending'] = false; $c['human'] = false;
                    if (!empty($c['takeover'])) $c['takeover']['t'] = time();      // keeps the takeover going
                });
                $notice = '✅ Your answer is in the chat.';
            }
        } elseif ($act === 'takeover' && $validId($id)) {
            santa_json_update($file, function (array &$d) use ($id, $who) {
                if (!isset($d['convs'][$id])) return;
                $c = &$d['convs'][$id];
                if (!santa_chat_taken($c)) $c['msgs'][] = ['who' => 'note', 'text' => 'One of the team has joined the chat 🙂', 't' => time()];
                $c['takeover'] = ['by' => $who, 't' => time()]; $c['human'] = false; $c['last'] = time();
            });
            $notice = "✋ You've taken over: SantAI won't answer this chat until you hand it back (or 30 minutes after your last message).";
        } elseif ($act === 'handback' && $validId($id)) {
            santa_json_update($file, function (array &$d) use ($id) {
                if (!isset($d['convs'][$id])) return;
                $c = &$d['convs'][$id];
                if (!empty($c['takeover'])) $c['msgs'][] = ['who' => 'note', 'text' => 'SantAI is back to help 🎅', 't' => time()];
                unset($c['takeover']); $c['last'] = time();
            });
            $notice = '↩️ Handed back to SantAI.';
        } elseif ($act === 'done' && $validId($id)) {
            santa_json_update($file, function (array &$d) use ($id) { if (isset($d['convs'][$id])) $d['convs'][$id]['human'] = false; });
            $notice = '✅ Marked as dealt with.';
        } elseif ($act === 'delete' && $validId($id)) {
            santa_json_update($file, function (array &$d) use ($id) { unset($d['convs'][$id]); });
            $notice = '🗑️ Conversation deleted.';
            if (!$isAjax) { header('Location: chat.php'); exit; }
        }
        if ($isAjax) {
            $d = json_decode((string) @file_get_contents($file), true) ?: [];
            $c = $d['convs'][$id] ?? [];
            $jsonOut(['ok' => true, 'notice' => $notice, 'taken' => santa_chat_taken($c), 'by' => $c['takeover']['by'] ?? '',
                      'msgs' => $forView($c, max(0, (int) ($_POST['after'] ?? 0)))]);
        }
    }
}

$d = json_decode((string) @file_get_contents($file), true) ?: [];
$convs = $d['convs'] ?? [];
$one = (string) ($_GET['c'] ?? '');
if ($one !== '' && (!$validId($one) || !isset($convs[$one]))) { header('Location: chat.php'); exit; }

// ---- live view: new messages since n ----
if ($one !== '' && !empty($_GET['json'])) {
    $c = $convs[$one];
    $jsonOut(['ok' => true, 'msgs' => $forView($c, max(0, (int) ($_GET['after'] ?? 0))), 'taken' => santa_chat_taken($c),
              'by' => $c['takeover']['by'] ?? '', 'pending' => !empty($c['pending'])]);
}

$mode = (json_decode((string) @file_get_contents($setFile), true) ?: [])['mode'] ?? 'off';
uasort($convs, fn($a, $b) => (($b['human'] ?? false) <=> ($a['human'] ?? false)) ?: (($b['last'] ?? 0) <=> ($a['last'] ?? 0)));
$needs = count(array_filter($convs, fn($c) => !empty($c['human'])));
$today = ($d['day'] ?? '') === date('Y-m-d') ? (int) ($d['today'] ?? 0) : 0;
$show = (int) ($_GET['all'] ?? 0) ? $convs : array_slice($convs, 0, 40, true);
$csrf = $h($_SESSION['csrf'] ?? '');
$active = fn(array $c) => time() - (int) ($c['last'] ?? 0) < 600;
?><!doctype html>
<html lang="en-GB"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow"><title><?= $one ? 'Live chat' : 'Chat' ?> | Huntingdon Santa</title>
<link rel="icon" href="/icons/favicon-32.png" type="image/png">
<link rel="stylesheet" href="admin.css">
<style>
.msg { margin: 6px 0; padding: 8px 12px; border-radius: 14px; max-width: 88%; white-space: pre-wrap; overflow-wrap: anywhere; }
.msg.you { background: #f3ece4; } .msg.helper { background: #e3f6e9; margin-left: auto; } .msg.team { background: #fff3cd; margin-left: auto; }
.msg.note { background: none; max-width: none; text-align: center; color: #7a6a62; font-size: .85rem; font-style: italic; padding: 2px; }
.msg small { display: block; color: #7a6a62; font-size: .75rem; }
.conv textarea, #reply textarea { width: 100%; font: inherit; padding: 8px; border-radius: 10px; border: 2px solid #e6d9cc; min-height: 64px; }
.conv.flag { border: 3px solid #d7263d; }
.badge.live { background: #2bb35a; } .badge.taken { background: #e0a800; }
#log { max-height: 60vh; overflow-y: auto; }
.waiting { color: #b3121f; font-weight: 700; }
</style>
</head><body><main>
<nav class="who"><a href="<?= $one ? 'chat.php' : './' ?>">← <?= $one ? 'All chats' : 'Admin home' ?></a><a href="/">Website</a></nav>
<?php if ($notice): ?><p class="card notice" id="notice"><?= $h($notice) ?></p><?php endif; ?>

<?php if ($one): $c = $convs[$one]; $taken = santa_chat_taken($c); $n = count($c['msgs'] ?? []); ?>
<h1>💬 Live chat</h1>
<div class="card">
  <p class="small" id="status"></p>
  <div id="log">
    <?php foreach ($forView($c, 0) as $m): ?>
      <div class="msg <?= $h($m['who']) ?>"><?php if ($m['label']): ?><small><?= $h($m['label']) ?> · <?= $h($m['when']) ?></small><?php endif; ?><?= $h($m['text']) ?><?= $m['buttons'] ? '<small>Buttons: ' . $h(implode(', ', $m['buttons'])) . '</small>' : '' ?></div>
    <?php endforeach; ?>
  </div>
  <form id="reply" method="post"><input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="conv" value="<?= $h($one) ?>">
    <textarea name="text" maxlength="800" placeholder="Type your reply (the visitor sees it as 'One of the team')"></textarea>
    <div class="row">
      <button class="go green" name="action" value="answer">Send</button>
      <button class="go" name="action" value="takeover" id="btn-take"<?= $taken ? ' hidden' : '' ?>>✋ Take over</button>
      <button class="go draft" name="action" value="handback" id="btn-back"<?= $taken ? '' : ' hidden' ?>>↩️ Hand back to SantAI</button>
      <?php if (!empty($c['human'])): ?><button class="mini" name="action" value="done">Mark as dealt with</button><?php endif; ?>
      <button class="mini danger" name="action" value="delete" onclick="return confirm('Delete this conversation?')">Delete</button>
    </div>
  </form>
  <p class="small">Sending a reply doesn't stop SantAI by itself: press <b>✋ Take over</b> first if you want to carry on the conversation yourself.
    <?= !empty($c['email']) ? 'Email: <a href="mailto:' . $h($c['email']) . '?subject=' . rawurlencode('Your question to Huntingdon Santa') . '">' . $h($c['email']) . '</a>' : '' ?></p>
</div>
<script>
(function () {
  const conv = <?= json_encode($one) ?>, log = document.getElementById("log"), form = document.getElementById("reply"), status = document.getElementById("status");
  let seen = <?= $n ?>, taken = <?= $taken ? 'true' : 'false' ?>, by = <?= json_encode($c['takeover']['by'] ?? '') ?>, pending = <?= !empty($c['pending']) ? 'true' : 'false' ?>;
  const esc = (s) => String(s).replace(/[&<>"']/g, (ch) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[ch]));
  const showStatus = () => {
    status.innerHTML = (taken ? `<span class="badge taken">Taken over by ${esc(by)}</span> SantAI isn't answering. ` : `<span class="badge ok">SantAI answering</span> `)
      + (pending ? `<span class="waiting">The visitor is waiting for an answer…</span>` : "");
    document.getElementById("btn-take").hidden = taken; document.getElementById("btn-back").hidden = !taken;
  };
  const add = (msgs) => {
    const atBottom = log.scrollHeight - log.scrollTop - log.clientHeight < 40;
    (msgs || []).forEach((m) => {
      if (m.n <= seen) return; seen = m.n;
      const d = document.createElement("div"); d.className = "msg " + m.who;
      d.innerHTML = (m.label ? `<small>${esc(m.label)} · ${esc(m.when)}</small>` : "") + esc(m.text) + (m.buttons && m.buttons.length ? `<small>Buttons: ${esc(m.buttons.join(", "))}</small>` : "");
      log.appendChild(d);
    });
    if (atBottom) log.scrollTop = log.scrollHeight;
  };
  const update = (r) => { if (!r || !r.ok) return; add(r.msgs); taken = r.taken; by = r.by || by; if ("pending" in r) pending = r.pending; showStatus(); };
  async function poll() {
    try { update(await (await fetch(`chat.php?c=${conv}&json=1&after=${seen}`, { cache: "no-store", credentials: "same-origin" })).json()); } catch (_) { /* again soon */ }
    setTimeout(poll, 3000);
  }
  form.addEventListener("submit", async (e) => {
    const act = e.submitter && e.submitter.value;
    if (!["answer", "takeover", "handback"].includes(act)) return;    // delete / done: normal page post
    e.preventDefault();
    const fd = new FormData(form); fd.set("action", act); fd.set("ajax", "1"); fd.set("after", seen);
    if (act === "answer" && !fd.get("text").trim()) return;
    try {
      const r = await (await fetch("chat.php", { method: "POST", body: fd, credentials: "same-origin" })).json();
      if (!r.ok) { alert(r.error || "That didn't work. Please reload the page."); return; }
      if (act === "answer") { form.text.value = ""; pending = false; }
      update(r);
    } catch (_) { alert("Couldn't send. Check your connection and try again."); }
  });
  form.text.addEventListener("keydown", (e) => { if (e.key === "Enter" && (e.ctrlKey || e.metaKey)) form.querySelector('[value="answer"]').click(); });
  log.scrollTop = log.scrollHeight; showStatus(); setTimeout(poll, 3000);
})();
</script>

<?php else: ?>
<h1>💬 Chat</h1>
<div class="card">
  <h2>💬 SantAI</h2>
  <p><?= $mode === 'live' ? '<span class="badge ok">LIVE</span> Everyone sees the 💬 Ask SantAI button on the website from 8am to 10pm.'
       : ($mode === 'practice' ? '<span class="badge grey">PRACTICE</span> Only signed-in admins see the chat button (any time). Try it on the website in this browser.'
       : '<span class="badge grey">OFF</span> Nobody sees the chat.') ?></p>
  <p class="small">SantAI answers from the NAS. Complaints, upset people, special requests and anything it isn't sure about are passed to a volunteer:
     Tom gets a notification and the conversation is flagged here. Open any conversation to watch it live, <b>take it over</b> and reply yourself.
     Conversations are kept for 30 days. <?= $today ?> visitor message<?= $today === 1 ? '' : 's' ?> today (limit 400).</p>
  <form method="post" class="row"><input type="hidden" name="csrf" value="<?= $csrf ?>">
    <?php if ($mode !== 'live'): ?><button class="go green" name="action" value="live" onclick="return confirm('Show the chat to everyone on the website (8am to 10pm)?')">Switch on for everyone (live)</button><?php endif; ?>
    <?php if ($mode !== 'practice'): ?><button class="go draft" name="action" value="practice">Practice (admins only)</button><?php endif; ?>
    <?php if ($mode !== 'off'): ?><button class="go" name="action" value="off">Switch off</button><?php endif; ?>
  </form>
</div>

<h2 style="color:#fff">Conversations<?= $needs ? ' <span class="badge">' . $needs . ' need a volunteer</span>' : '' ?></h2>
<?php if (!$convs): ?><p class="card small">No conversations yet. They're kept for 30 days.</p><?php endif; ?>
<?php foreach ($show as $id => $c): $last = end($c['msgs']) ?: null; $firstQ = ''; foreach ($c['msgs'] as $m) if ($m['who'] === 'you') { $firstQ = $m['text']; break; } ?>
  <a class="card conv<?= !empty($c['human']) ? ' flag' : '' ?>" href="?c=<?= $h($id) ?>" style="display:block;color:inherit;text-decoration:none">
    <p class="small" style="margin:0 0 4px">
      <?= $active($c) ? '<span class="badge live">Active now</span> ' : '' ?><?= santa_chat_taken($c) ? '<span class="badge taken">Taken over by ' . $h($c['takeover']['by'] ?? '') . '</span> ' : '' ?><?= !empty($c['human']) ? '<span class="badge">Needs a volunteer</span> ' : '' ?><?= !empty($c['pending']) ? '<span class="waiting">Waiting for an answer</span> ' : '' ?><?= !empty($c['test']) ? '<span class="badge grey">admin test</span> ' : '' ?>
      <?= $h($when((int) ($c['last'] ?? $c['started'] ?? 0))) ?> · <?= count(array_filter($c['msgs'], fn($m) => $m['who'] === 'you')) ?> question(s)<?= !empty($c['email']) ? ' · 📧 left an email' : '' ?></p>
    <b><?= $h(santa_cut($firstQ, 120)) ?></b>
    <?php if ($last && $last['text'] !== $firstQ): ?><p class="small" style="margin:4px 0 0"><?= $h($label($last) ?: 'Note') ?>: <?= $h(santa_cut($last['text'], 140)) ?></p><?php endif; ?>
  </a>
<?php endforeach; ?>
<?php if (count($show) < count($convs)): ?><p><a class="mini" href="?all=1">Show all <?= count($convs) ?></a></p><?php endif; ?>
<script>setTimeout(function again() { if (document.hidden) return setTimeout(again, 20000); location.reload(); }, 20000);</script>
<?php endif; ?>
<nav class="who" style="margin-top:16px"><a href="<?= $one ? 'chat.php' : './' ?>">← <?= $one ? 'All chats' : 'Admin home' ?></a><a href="/">Website</a></nav>
</main></body></html>
