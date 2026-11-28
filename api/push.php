<?php
// "Remind me on the night" alerts: stores which phones want alerts for which round area.
//   POST action=subscribe   subscription=<JSON from the browser>  area=<round area>
//   POST action=unsubscribe subscription=<JSON from the browser>
//   GET  action=list        (NAS sender only: header X-Santa-Token)
//   POST action=remove      ids=<comma list> (NAS sender only: removes phones that have gone away)
// Only the browser's push address and keys are stored, with the chosen area. No names, no IP addresses.
declare(strict_types=1);
require __DIR__ . '/../update/lib.php';
date_default_timezone_set('Europe/London');
header('Content-Type: application/json');
header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');
function reply(int $code, array $a): never { http_response_code($code); echo json_encode($a); exit; }

$cfg = is_file(__DIR__ . '/../update/config.php') ? require __DIR__ . '/../update/config.php' : [];
$dir = __DIR__ . '/data';
santa_private_dir($dir);
$file = $dir . '/push-subscriptions.json';
$action = (string) ($_POST['action'] ?? $_GET['action'] ?? '');
$isSender = !empty($cfg['push_token']) && hash_equals((string) $cfg['push_token'], (string) ($_SERVER['HTTP_X_SANTA_TOKEN'] ?? ''));

if ($action === 'list') {
    if (!$isSender) reply(403, ['ok' => false]);
    reply(200, ['ok' => true, 'subscriptions' => json_decode((string) @file_get_contents($file), true) ?: new stdClass()]);
}
if ($action === 'remove') {
    if (!$isSender) reply(403, ['ok' => false]);
    $ids = array_filter(explode(',', (string) ($_POST['ids'] ?? '')));
    $n = santa_json_update($file, function (array &$subs) use ($ids) { $n = 0; foreach ($ids as $id) if (isset($subs[$id])) { unset($subs[$id]); $n++; } return $n; });
    reply(200, ['ok' => true, 'removed' => $n]);
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') reply(405, ['ok' => false]);
if (!santa_rate_ok($dir . '/push-rate.json', hash('sha256', 'push|' . santa_client_ip($_SERVER)), 20, 3600)) reply(429, ['ok' => false, 'message' => 'Too many tries. Please wait a bit.']);

if ($action === 'unsubscribe') {
    // the browser's subscription JSON (a bare URL as a form value is blocked by Bluehost's ModSecurity)
    $sub = json_decode((string) ($_POST['subscription'] ?? ''), true);
    $id = hash('sha256', (string) ($sub['endpoint'] ?? ''));
    santa_json_update($file, function (array &$subs) use ($id) { unset($subs[$id]); });
    reply(200, ['ok' => true]);
}
if ($action === 'subscribe') {
    $sub = json_decode((string) ($_POST['subscription'] ?? ''), true);
    $endpoint = (string) ($sub['endpoint'] ?? '');
    $host = (string) parse_url($endpoint, PHP_URL_HOST);
    // only real browser push services
    if (!preg_match('~^https://~', $endpoint) || !preg_match('~(^|\.)(fcm\.googleapis\.com|push\.services\.mozilla\.com|push\.apple\.com|notify\.windows\.com|push\.api\.chromium\.org)$~', $host)
        || empty($sub['keys']['p256dh']) || empty($sub['keys']['auth']) || strlen($endpoint) > 1000) reply(400, ['ok' => false, 'message' => "Your browser's alert details didn't look right."]);
    $areas = santa_round_names(__DIR__ . '/../data.js');
    $area = santa_clean((string) ($_POST['area'] ?? ''), 40);
    if (!in_array($area, $areas, true)) reply(400, ['ok' => false, 'message' => 'Please choose your area first.']);
    $id = hash('sha256', $endpoint);
    santa_json_update($file, function (array &$subs) use ($id, $sub, $area) {
        $subs[$id] = ['endpoint' => $sub['endpoint'], 'keys' => ['p256dh' => (string) $sub['keys']['p256dh'], 'auth' => (string) $sub['keys']['auth']],
                      'area' => $area, 'since' => date('Y-m-d')];
    });
    reply(200, ['ok' => true]);
}
reply(400, ['ok' => false]);
