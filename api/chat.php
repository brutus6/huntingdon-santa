<?php
// SantAI, the chat on the website. Visitors' questions wait here; the NAS (Huntingdon Santa/chat/chat.py)
// collects them, answers (automatic helper, with Claude for anything that isn't simple) and sends the answers back.
// Volunteers can also answer from Admin → Chat.
//
//   GET  action=status                         -> {open, mode, hours, test}   (open: the chat button shows)
//   POST action=send   conv=<24 hex> text=…    -> {ok, msgs}                 (a visitor's message)
//   GET  action=poll   conv=<24 hex> after=<n>  -> {ok, msgs, waiting, open}
//   GET  action=queue  (NAS, X-Santa-Token)     -> {mode, convs: [...]}      waits up to 20 s for a new question
//   POST action=answer (NAS, X-Santa-Token)     JSON {conv, text, flag?, buttons?}  flag: human | email | busy
// A volunteer can take a conversation over in Admin → Chat: SantAI then leaves it alone (queue lists it under "held" so the
// NAS can tell Tom about new messages) until they hand it back, or 30 minutes after their last message.
//
// Modes (Admin → Chat, update/data/chat-settings.json): off; practice (only signed-in admins see the chat);
// live (everyone, 8am-10pm UK). Admins can test any time.
// Stored (update/data/chat.json, private): the messages and, only if someone types it, an email address so a volunteer can
// reply. No names asked for, no IP addresses kept (the rate limit keeps a scrambled one for a day). Deleted after 30 days.
declare(strict_types=1);
require __DIR__ . '/../update/lib.php';
date_default_timezone_set('Europe/London');
header('Content-Type: application/json');
header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');
function reply(int $code, array $a): never { http_response_code($code); echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; }

const CHAT_OPEN_HOUR = 8, CHAT_CLOSE_HOUR = 22;     // 8am-10pm UK, like the Facebook replies
const CHAT_MAX_LEN = 500;                           // characters per message
const CHAT_MAX_PER_CONV = 20;                       // visitor messages in one conversation
const CHAT_MAX_PER_DAY = 400;                       // visitor messages a day, everyone together (keeps the NAS's Claude use sensible)
const CHAT_KEEP_DAYS = 30;

$cfg = is_file(__DIR__ . '/../update/config.php') ? require __DIR__ . '/../update/config.php' : [];
$data = __DIR__ . '/../update/data';
santa_private_dir($data);
$file = $data . '/chat.json';
$ping = $data . '/chat-ping';                       // touched on every new question, so the NAS's waiting request wakes up
$action = (string) ($_POST['action'] ?? $_GET['action'] ?? '');
$isNas = !empty($cfg['push_token']) && hash_equals((string) $cfg['push_token'], (string) ($_SERVER['HTTP_X_SANTA_TOKEN'] ?? ''));

$settings = json_decode((string) @file_get_contents($data . '/chat-settings.json'), true) ?: [];
$mode = in_array($settings['mode'] ?? '', ['practice', 'live'], true) ? $settings['mode'] : 'off';
$hour = (int) date('G');
$inHours = $hour >= CHAT_OPEN_HOUR && $hour < CHAT_CLOSE_HOUR;
// Admin? Only look if the visitor already has a session cookie (so ordinary visitors never get one).
$admin = false;
if (!$isNas && isset($_COOKIE[session_name()])) { $admin = santa_is_admin($cfg); session_write_close(); }
$open = $mode !== 'off' && ($admin || ($mode === 'live' && $inHours));

/** Messages a visitor may see: theirs, the helper's and volunteers' answers (numbered, so polling can ask for "after n"). */
function chat_public(array $c, int $after = 0): array
{
    $out = [];
    foreach ($c['msgs'] ?? [] as $i => $m) if ($i + 1 > $after) $out[] = ['n' => $i + 1, 'who' => $m['who'], 'text' => $m['text'], 't' => $m['t'], 'buttons' => $m['buttons'] ?? []];
    return $out;
}
function chat_conv_id(): string
{
    $id = (string) ($_POST['conv'] ?? $_GET['conv'] ?? '');
    if (!preg_match('~^[a-f0-9]{24}$~', $id)) reply(400, ['ok' => false, 'error' => 'Please reload the page and try again.']);
    return $id;
}
/** Drop conversations nobody has written in for 30 days (messages and any email address go with them). */
function chat_forget_old(array &$d): void
{
    $cut = time() - CHAT_KEEP_DAYS * 86400;
    foreach ($d['convs'] ?? [] as $id => $c) if (($c['last'] ?? 0) < $cut) unset($d['convs'][$id]);
}

// ---------------- visitors ----------------
if ($action === 'status') {
    reply(200, ['ok' => true, 'open' => $open, 'mode' => $mode, 'test' => $admin && $mode !== 'off',
                'hours' => sprintf('%dam to %dpm', CHAT_OPEN_HOUR, CHAT_CLOSE_HOUR - 12), 'inHours' => $inHours]);
}

if ($action === 'poll') {
    $id = chat_conv_id();
    $after = max(0, (int) ($_GET['after'] ?? 0));
    $d = json_decode((string) @file_get_contents($file), true) ?: [];
    $c = $d['convs'][$id] ?? null;
    reply(200, ['ok' => true, 'msgs' => $c ? chat_public($c, $after) : [], 'waiting' => !empty($c['pending']), 'open' => $open, 'taken' => $c && santa_chat_taken($c)]);
}

if ($action === 'send') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') reply(405, ['ok' => false]);
    $id = chat_conv_id();
    if (!$open) reply(200, ['ok' => false, 'error' => $mode === 'live' ? "Our helpers answer questions from 8am to 10pm. Please come back then, or have a look around the website 🎅" : "The chat isn't open at the moment, sorry."]);
    $text = santa_clean((string) ($_POST['text'] ?? ''), CHAT_MAX_LEN);
    if ($text === '') reply(400, ['ok' => false, 'error' => 'Please type a question first.']);
    $ipKey = substr(hash('sha256', santa_client_ip($_SERVER) . date('Y-m-d') . ($cfg['push_token'] ?? '')), 0, 16);
    $rates = $data . '/chat-rate.json';
    if (!$admin && (!santa_rate_ok($rates, 'm' . $ipKey, 8, 600) || !santa_rate_ok($rates, 'd' . $ipKey, 40, 86400)))
        reply(429, ['ok' => false, 'error' => "That's a lot of questions! Please wait a few minutes and try again."]);
    if (santa_has_swearing($text)) reply(200, ['ok' => false, 'error' => "Please keep it friendly: lots of children use this website 🙂"]);
    $res = santa_json_update($file, function (array &$d) use ($id, $text, $admin) {
        chat_forget_old($d);
        $today = date('Y-m-d');
        if (($d['day'] ?? '') !== $today) { $d['day'] = $today; $d['today'] = 0; }
        if (($d['today'] ?? 0) >= CHAT_MAX_PER_DAY && !$admin) return 'busy';
        $c = $d['convs'][$id] ?? ['started' => time(), 'msgs' => []];
        $mine = count(array_filter($c['msgs'], fn($m) => $m['who'] === 'you'));
        if ($mine >= CHAT_MAX_PER_CONV && !$admin) return 'long';
        $c['msgs'][] = ['who' => 'you', 'text' => $text, 't' => time()];   // (several before an answer are answered together)
        $c['pending'] = true; $c['last'] = time();
        if ($admin) $c['test'] = true;
        $d['convs'][$id] = $c;
        $d['today'] = ($d['today'] ?? 0) + 1;
        return chat_public($c);
    });
    if ($res === 'busy') reply(200, ['ok' => false, 'error' => "We've had so many questions today that our helper needs a rest! Most answers are on this website, or ask us on Facebook 🎅"]);
    if ($res === 'long') reply(200, ['ok' => false, 'error' => "That's as many questions as our helper can answer in one chat. For anything else, please message us on Facebook 🎅"]);
    if (!is_array($res)) reply(500, ['ok' => false, 'error' => 'Sorry, something went wrong. Please try again.']);
    @file_put_contents($ping, sprintf('%.4f', microtime(true)), LOCK_EX);
    reply(200, ['ok' => true, 'msgs' => $res]);
}

// ---------------- the NAS ----------------
if ($action === 'queue') {
    if (!$isNas) reply(403, ['ok' => false]);
    $wait = min(20, max(0, (int) ($_GET['wait'] ?? 0)));
    $since = (string) ($_GET['since'] ?? '');
    for ($i = 0; $i < $wait * 2; $i++) {                     // hold the request until a question arrives (or $wait seconds)
        if ((string) @file_get_contents($ping) !== $since) break;
        usleep(500000);
    }
    $d = json_decode((string) @file_get_contents($file), true) ?: [];
    $convs = $held = [];
    foreach ($d['convs'] ?? [] as $id => $c) {
        if (empty($c['pending'])) continue;
        if (santa_chat_taken($c)) {                           // a volunteer has taken over: SantAI stays out, the NAS just tells Tom
            $lastYou = '';
            foreach ($c['msgs'] as $m) if ($m['who'] === 'you') $lastYou = $m['text'];
            $held[] = ['id' => $id, 'n' => count($c['msgs']), 'text' => $lastYou, 'by' => $c['takeover']['by'] ?? '', 'test' => !empty($c['test'])];
            continue;
        }
        $convs[] = ['id' => $id, 'msgs' => array_slice($c['msgs'], -12), 'test' => !empty($c['test']), 'human' => !empty($c['human']),
                    'email' => $c['email'] ?? '', 'started' => $c['started'] ?? 0];
    }
    reply(200, ['ok' => true, 'mode' => $mode, 'ping' => (string) @file_get_contents($ping), 'today' => (int) ($d['today'] ?? 0), 'convs' => $convs, 'held' => $held]);
}

if ($action === 'answer') {
    if (!$isNas) reply(403, ['ok' => false]);
    $in = json_decode((string) file_get_contents('php://input'), true) ?: [];
    $id = (string) ($in['conv'] ?? '');
    $text = trim(str_replace("\r", '', (string) ($in['text'] ?? '')));
    if (!preg_match('~^[a-f0-9]{24}$~', $id) || $text === '') reply(400, ['ok' => false]);
    $flag = (string) ($in['flag'] ?? '');
    $email = (string) ($in['email'] ?? '');
    // Buttons under the answer (the website knows what each one does): track, alerts, finder, donate, tips, rounds,
    // volunteer, gallery, game, install, roads:<round name>, or alerts:<postcode or street> (opens the alerts pop-up already filled in). At most 3.
    $buttons = [];
    foreach ((array) ($in['buttons'] ?? []) as $b) {
        if (is_string($b) && preg_match("~^(track|alerts|finder|donate|tips|rounds|volunteer|gallery|game|install|roads:[A-Za-z0-9 &'().-]{1,40}|alerts:[A-Za-z0-9 ,'&.-]{2,60})$~", $b)) $buttons[] = $b;
    }
    $buttons = array_slice(array_values(array_unique($buttons)), 0, 3);
    $ok = santa_json_update($file, function (array &$d) use ($id, $text, $flag, $email, $buttons) {
        if (!isset($d['convs'][$id]) || santa_chat_taken($d['convs'][$id])) return false;   // (taken over meanwhile: the volunteer answers)
        $c = &$d['convs'][$id];
        $c['msgs'][] = ['who' => 'helper', 'text' => santa_cut($text, 1000), 't' => time()] + ($buttons ? ['buttons' => $buttons] : []);
        $c['pending'] = false; $c['last'] = time();
        if ($flag === 'human') $c['human'] = true;                    // passed to a volunteer
        if ($flag === 'email' && filter_var($email, FILTER_VALIDATE_EMAIL)) { $c['email'] = $email; $c['human'] = true; }
        return true;
    });
    reply($ok ? 200 : 404, ['ok' => (bool) $ok]);
}

reply(400, ['ok' => false]);
