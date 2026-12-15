<?php
// "Remind me on the night" alerts: stores which phones want alerts for which round area.
//   POST action=subscribe   subscription=<JSON from the browser>  area=<round area>
//   POST action=unsubscribe subscription=<JSON from the browser>
//   GET  action=list        (NAS sender only: header X-Santa-Token)
//   POST action=remove      ids=<comma list> (NAS sender only: removes phones that have gone away)
// Stored: the browser's push address and keys, the chosen area and (for the "Santa's nearby" alerts) a rough location
// for their street (~10 m for a typed street/postcode plus its name, ~100 m for GPS), deleted after 30 days. No names, no IP addresses.
declare(strict_types=1);
require __DIR__ . '/../update/lib.php';
date_default_timezone_set('Europe/London');
header('Content-Type: application/json');
header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');
function reply(int $code, array $a): never { http_response_code($code); echo json_encode($a); exit; }
/** Street locations (point and street name) are only kept for 30 days. */
function santa_push_forget_old_locations(array &$subs): void
{
    $cut = date('Y-m-d', strtotime('-30 days'));
    foreach ($subs as &$s) if (isset($s['pt']) && ($s['pt_since'] ?? '') < $cut) unset($s['pt'], $s['pt_since'], $s['street']);
}

$cfg = is_file(__DIR__ . '/../update/config.php') ? require __DIR__ . '/../update/config.php' : [];
$dir = __DIR__ . '/data';
santa_private_dir($dir);
$file = $dir . '/push-subscriptions.json';
$action = (string) ($_POST['action'] ?? $_GET['action'] ?? '');
$isSender = !empty($cfg['push_token']) && hash_equals((string) $cfg['push_token'], (string) ($_SERVER['HTTP_X_SANTA_TOKEN'] ?? ''));

if ($action === 'list') {
    if (!$isSender) reply(403, ['ok' => false]);
    santa_json_update($file, function (array &$subs) { santa_push_forget_old_locations($subs); });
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
    // "Next year": off-season sign-ups, told once when next year's rounds are announced (node send.js nextyear on the NAS)
    if (!in_array($area, $areas, true) && $area !== 'Next year') reply(400, ['ok' => false, 'message' => 'Please choose your area first.']);
    $id = hash('sha256', $endpoint);
    $lat = $_POST['lat'] ?? null; $lon = $_POST['lon'] ?? null;
    $pt = is_numeric($lat) && is_numeric($lon) && abs((float) $lat - 52.3) < 0.6 && abs((float) $lon + 0.2) < 0.6
        ? [round((float) $lat, 4), round((float) $lon, 4)] : null;                       // around Huntingdon only (the app sends ~10 m for a typed street/postcode, ~100 m for GPS)
    $street = $pt ? santa_clean((string) ($_POST['street'] ?? ''), 60) : '';            // the street they searched, for "he's on your road"
    santa_json_update($file, function (array &$subs) use ($id, $sub, $area, $pt, $street) {
        $subs[$id] = ['endpoint' => $sub['endpoint'], 'keys' => ['p256dh' => (string) $sub['keys']['p256dh'], 'auth' => (string) $sub['keys']['auth']],
                      'area' => $area, 'since' => date('Y-m-d')] + ($pt ? ['pt' => $pt, 'pt_since' => date('Y-m-d')] + ($street !== '' ? ['street' => $street] : []) : []);
        santa_push_forget_old_locations($subs);
    });
    reply(200, ['ok' => true]);
}
reply(400, ['ok' => false]);
