<?php
// Our own sleigh position feed, for the "Santa's nearby" alerts and our own live map on the home page.
//
// The tracking app on the sleigh phone sends its position here every few seconds. The secret key is in the
// address (Admin → Sleigh tracker shows it). Three free apps work as they are:
//   Traccar Client (Android/iPhone):  server address https://huntingdonsanta.co.uk/api/sleigh.php, device id = the key
//   GPSLogger (Android), custom URL:  .../api/sleigh.php?key=KEY&lat=%LAT&lon=%LON&time=%TIMESTAMP&spd=%SPD&dir=%DIR&acc=%ACC
//   OwnTracks (iPhone/Android), HTTP: .../api/sleigh.php?key=KEY  (JSON location messages)
// Tonight's trail is in update/data/sleigh-live.json (private); on the next day it moves to update/data/trails/DATE.json
// (private, admins only) so rounds can be compared in Admin → Sleigh tracker.
// Cloudflare's robot check blocks tracking apps, so in practice the phone sends to Home Assistant (Traccar Client
// integration, via Nabu Casa) and the NAS copies each position here with its token (header X-Santa-Token).
//
//   GET action=mode  (public) -> {map: "own" | "greenalp"}: which live map the website shows (Admin → Sleigh tracker)
//   GET action=read  (NAS only, header X-Santa-Token) -> {points, live}  (live = nearby alerts switched on)
//   POST action=where (NAS only) JSON {text, road, t}: where the sleigh is in words, worked out on the NAS
//   GET action=live[&since=T]  (public, for the live map) -> {open, area, start, where: {text, road, t}, points: [[lat, lon, t, speed m/s], ...]} (start = set-off
//        time; since = only points after T): tonight's trail, but only
//        while the map is open (round nights, trackerOpensMinutesBefore the start until trackerClosesAt, from data.js),
//        and only points from that window, so nobody sees the sleigh before the round or on its way back to base.
//        Signed-in admins get today's trail at any time (to test the map).
//   POST action=done (NAS only) JSON {date, round, done: {road: "HH:MM"}, now: road} -> tonight's planned roads already done,
//        shown ticked in the "Rough plan" pop-up via /api/routes.php (facebook/roads_done.py on the NAS works it out)
declare(strict_types=1);
require __DIR__ . '/../update/lib.php';
ini_set('serialize_precision', '-1'); // 52.31812, not 52.318120000000000402...
date_default_timezone_set('Europe/London');
header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');
function out(int $code, $body): never { http_response_code($code); header('Content-Type: application/json'); echo json_encode($body); exit; }

$cfg = is_file(__DIR__ . '/../update/config.php') ? require __DIR__ . '/../update/config.php' : [];
$dir = __DIR__ . '/../update/data';
santa_private_dir($dir);
$file = $dir . '/sleigh-live.json';

// ---- the NAS reads the trail ----
if (($_GET['action'] ?? '') === 'read') {
    if (empty($cfg['push_token']) || !hash_equals((string) $cfg['push_token'], (string) ($_SERVER['HTTP_X_SANTA_TOKEN'] ?? ''))) out(403, ['ok' => false]);
    $d = json_decode((string) @file_get_contents($file), true) ?: [];
    $s = santa_sleigh_settings();
    out(200, ['ok' => true, 'date' => $d['date'] ?? null, 'points' => $d['points'] ?? [], 'live' => !empty($s['live'])]);
}

// ---- route edits from Admin → Edit routes (19 Dec 2026): the NAS reads them and rebuilds pictures, pages and maps ----
//   GET action=routeedits (NAS only) -> {edits: {DATE: {date, saved_at, by, line: [[lon, lat], ...] | reset: true}}}
if (($_GET['action'] ?? '') === 'routeedits') {
    if (empty($cfg['push_token']) || !hash_equals((string) $cfg['push_token'], (string) ($_SERVER['HTTP_X_SANTA_TOKEN'] ?? ''))) out(403, ['ok' => false]);
    $edits = [];
    foreach (glob($dir . '/route-edits/*.json') ?: [] as $f) { $e = json_decode((string) file_get_contents($f), true); if (is_array($e) && isset($e['date'])) $edits[$e['date']] = $e; }
    out(200, ['ok' => true, 'edits' => (object) $edits]);
}

// ---- drivers' sat nav (nav/, 17 Dec 2026): today's tracker positions for whoever has the driver key, at any time of day ----
//   POST action=navkey (NAS only) JSON {key}: sets the driver key (only its hash is kept).
//   GET  action=nav&k=KEY[&since=T] -> {ok, date, now, points: [[lat, lon, t, speed m/s], ...] newer than T}
if (($_GET['action'] ?? '') === 'navkey') {
    if (empty($cfg['push_token']) || !hash_equals((string) $cfg['push_token'], (string) ($_SERVER['HTTP_X_SANTA_TOKEN'] ?? ''))) out(403, ['ok' => false]);
    $j = json_decode((string) file_get_contents('php://input'), true) ?: [];
    $k = (string) ($j['key'] ?? '');
    if (!preg_match('~^[A-Za-z0-9_-]{16,64}$~', $k)) out(400, ['ok' => false]);
    santa_sleigh_settings_update(function (array &$s) use ($k) { $s['navkey'] = hash('sha256', $k); });
    out(200, ['ok' => true]);
}
if (($_GET['action'] ?? '') === 'nav') {
    $s = santa_sleigh_settings();
    $keyOk = !empty($s['navkey']) && hash_equals((string) $s['navkey'], hash('sha256', (string) ($_GET['k'] ?? '')));
    if (!$keyOk && !santa_is_admin($cfg ?: null)) out(403, ['ok' => false]);   // signed-in admins don't need the driver key (19 Dec 2026)
    $d = json_decode((string) @file_get_contents($file), true) ?: [];
    $since = (int) ($_GET['since'] ?? 0);
    $pts = [];
    if (($d['date'] ?? '') === date('Y-m-d')) {
        foreach ($d['points'] ?? [] as $p) {
            if ($p['t'] > $since) $pts[] = [$p['lat'], $p['lon'], $p['t'], $p['spd'] ?? null];
        }
    }
    out(200, ['ok' => true, 'date' => date('Y-m-d'), 'now' => time(), 'points' => array_slice($pts, -400)]);
}

// ---- the NAS replaces a stretch of a night's trail (17 Dec 2026: frozen GPS on Owl Way rebuilt along Elizabeth Drive) ----
//   POST action=patch (NAS only) JSON {date, from, to, points: [{t, lat, lon, spd, acc}, ...]}: positions between from and to
//   are replaced by the given ones (marked fix=1). Works on tonight's trail or an archived night (trails/DATE.json).
if (($_GET['action'] ?? '') === 'patch') {
    if (empty($cfg['push_token']) || !hash_equals((string) $cfg['push_token'], (string) ($_SERVER['HTTP_X_SANTA_TOKEN'] ?? ''))) out(403, ['ok' => false]);
    $j = json_decode((string) file_get_contents('php://input'), true) ?: [];
    $date = (string) ($j['date'] ?? ''); $from = (int) ($j['from'] ?? 0); $to = (int) ($j['to'] ?? 0);
    if (!preg_match('~^\d{4}-\d{2}-\d{2}$~', $date) || $from <= 0 || $to <= $from || $to - $from > 3 * 3600
        || !is_array($j['points'] ?? null) || count($j['points']) > 2000) out(400, ['ok' => false]);
    $new = [];
    foreach ($j['points'] as $q) {
        if (!is_array($q) || !is_numeric($q['t'] ?? null) || !is_numeric($q['lat'] ?? null) || !is_numeric($q['lon'] ?? null)) continue;
        $t = (int) $q['t'];
        if ($t < $from || $t > $to || abs((float) $q['lat']) > 90 || abs((float) $q['lon']) > 180) continue;
        $new[] = ['t' => $t, 'lat' => round((float) $q['lat'], 6), 'lon' => round((float) $q['lon'], 6),
                  'spd' => is_numeric($q['spd'] ?? null) ? round((float) $q['spd'], 2) : null, 'brg' => null,
                  'acc' => is_numeric($q['acc'] ?? null) ? (int) round((float) $q['acc']) : null, 'fix' => 1];
    }
    $removed = 0;
    $apply = function (array &$d) use ($from, $to, $new, &$removed) {
        $pts = $d['points'] ?? [];
        $keep = array_values(array_filter($pts, fn($p) => $p['t'] < $from || $p['t'] > $to));
        $removed = count($pts) - count($keep);
        $d['points'] = array_merge($keep, $new);
        usort($d['points'], fn($a, $b) => $a['t'] <=> $b['t']);
    };
    $cur = json_decode((string) @file_get_contents($file), true) ?: [];
    if (($cur['date'] ?? '') === $date) {
        santa_json_update($file, function (array &$d) use ($apply, $date) { if (($d['date'] ?? '') === $date) $apply($d); });
    } else {
        $f = $dir . '/trails/' . $date . '.json';
        if (!is_file($f)) out(404, ['ok' => false, 'message' => 'No trail for that night']);
        santa_json_update($f, function (array &$d) use ($apply) { $apply($d); });
    }
    out(200, ['ok' => true, 'removed' => $removed, 'added' => count($new)]);
}

// ---- admins: how many are watching the map right now ----
if (($_GET['action'] ?? '') === 'watching') {
    if (!santa_is_admin($cfg)) out(403, ['ok' => false]);
    $v = json_decode((string) @file_get_contents($dir . '/viewers.json'), true) ?: [];
    out(200, ['ok' => true, 'now' => count(array_filter($v['now'] ?? [], fn($x) => $x > time() - 75)), 'peaks' => $v['peaks'] ?? (object) []]);
}

// ---- admins: one night's trail (tonight's or an earlier round's) and the list of nights we have ----
//   GET action=trails -> {dates: [...newest first], rounds: {date: area}};  GET action=trail&date=…&plan=1 -> that round's planned roads' shapes;  GET action=trail&date=YYYY-MM-DD -> {points: [[lat, lon, t, speed, acc, battery %], ...]}
if (in_array($_GET['action'] ?? '', ['trail', 'trails'], true)) {
    if (!santa_is_admin($cfg)) out(403, ['ok' => false]);
    $cur = json_decode((string) @file_get_contents($file), true) ?: [];
    $dates = array_map(fn($f) => basename($f, '.json'), glob($dir . '/trails/*.json') ?: []);
    if (!empty($cur['date']) && !empty($cur['points']) && !in_array($cur['date'], $dates, true)) $dates[] = $cur['date'];
    rsort($dates);
    if ($_GET['action'] === 'trails') out(200, ['ok' => true, 'dates' => $dates, 'rounds' => array_flip(santa_routes_rounds()), 'today' => date('Y-m-d')]);
    $date = (string) ($_GET['date'] ?? date('Y-m-d'));
    if (!preg_match('~^\d{4}-\d{2}-\d{2}$~', $date)) out(400, ['ok' => false]);
    if (($_GET['plan'] ?? '') === '1') { // that night's planned roads: {road: [[[lat, lon], ...], ...]}
        $area = array_flip(santa_routes_rounds())[$date] ?? '';
        $geo = json_decode((string) @file_get_contents($dir . '/plan-roads-geo.json'), true) ?: [];
        out(200, ['ok' => true, 'area' => $area, 'roads' => $geo[$area] ?? (object) []]);
    }
    $d = ($cur['date'] ?? '') === $date ? $cur : (json_decode((string) @file_get_contents($dir . '/trails/' . $date . '.json'), true) ?: []);
    $pts = [];
    foreach ($d['points'] ?? [] as $p) $pts[] = [round((float) $p['lat'], 5), round((float) $p['lon'], 5), (int) $p['t'],
        isset($p['spd']) ? round((float) $p['spd'], 1) : null, isset($p['acc']) ? (int) $p['acc'] : null, $p['bat'] ?? null];
    out(200, ['ok' => true, 'date' => $date, 'points' => $pts, 'now' => time()]);
}

// ---- which public map to show: ours or GreenAlp (switch in Admin → Sleigh tracker) ----
if (($_GET['action'] ?? '') === 'mode') {
    out(200, ['ok' => true, 'map' => (santa_sleigh_settings()['map'] ?? 'own') === 'greenalp' ? 'greenalp' : 'own']);
}

// ---- the public live map ----
// ---- Close the live map early (the round's finished; Tom, 20 Dec 2026): POST action=close (NAS only) writes
// sleigh-closed.json {date, at}; the live map then treats `at` as tonight's closing time (no positions after it are shown,
// visitors get "Santa's finished tonight's round") and the home page's where-is-Santa line is emptied. action=reopen undoes it.
if (in_array($_GET['action'] ?? '', ['close', 'reopen'], true)) {
    if (empty($cfg['push_token']) || !hash_equals((string) $cfg['push_token'], (string) ($_SERVER['HTTP_X_SANTA_TOKEN'] ?? ''))) out(403, ['ok' => false]);
    if ($_GET['action'] === 'reopen') { @unlink($dir . '/sleigh-closed.json'); out(200, ['ok' => true, 'closed' => false]); }
    $j = json_decode((string) file_get_contents('php://input'), true) ?: [];
    $at = is_numeric($j['at'] ?? null) ? (int) $j['at'] : time();
    santa_write_atomic($dir . '/sleigh-closed.json', json_encode(['date' => date('Y-m-d'), 'at' => $at]) ?: '{}');
    // every visitor's page checks this little file once a minute: "finished" makes it hide the live map
    santa_write_atomic(__DIR__ . '/../sleigh-where.json', json_encode(['date' => date('Y-m-d'), 'finished' => true]) ?: '{}');
    out(200, ['ok' => true, 'closed' => true, 'at' => $at]);
}
function santa_closed_at(string $dir): ?int {
    $c = json_decode((string) @file_get_contents($dir . '/sleigh-closed.json'), true) ?: [];
    return (($c['date'] ?? '') === date('Y-m-d') && is_numeric($c['at'] ?? null)) ? (int) $c['at'] : null;
}

if (($_GET['action'] ?? '') === 'live') {
    // "How many are watching": each open map sends a random code (made fresh on every page load, nothing personal) once a
    // minute; anyone heard from in the last 75 s counts. Tonight's peak is kept per night for the season report.
    $hb = (string) ($_GET['hb'] ?? '');
    if (preg_match('~^[a-z0-9]{8,16}$~', $hb)) {
        santa_json_update($dir . '/viewers.json', function (array &$v) use ($hb) {
            $t = time();
            $v['now'][$hb] = $t;
            $v['now'] = array_filter($v['now'], fn($x) => $x > $t - 75);
            $n = count($v['now']); $day = date('Y-m-d');
            if ($n > ($v['peaks'][$day]['peak'] ?? 0)) $v['peaks'][$day] = ['peak' => $n, 'at' => date('H:i')];
        });
    }
    $js = (string) @file_get_contents(__DIR__ . '/../data.js');
    $today = date('Y-m-d');
    $round = null;
    if (preg_match_all('~\{ date: "(\d{4}-\d{2}-\d{2})"[^}]*\}~', $js, $m)) {
        foreach ($m[0] as $i => $line) if ($m[1][$i] === $today && !preg_match('~special:\s*true~', $line)) {
            preg_match('~area: "([^"]+)"~', $line, $a); preg_match('~start: "(\d{1,2}:\d{2})"~', $line, $st);
            $round = ['area' => $a[1] ?? '', 'start' => $st[1] ?? null];
        }
    }
    $win = null;
    if ($round) {
        $weekend = in_array((int) date('N'), [6, 7], true);
        preg_match('~' . ($weekend ? 'weekend' : 'weekday') . ':\s*\{\s*time:\s*"(\d{1,2}:\d{2})"~', $js, $st);
        preg_match('~trackerOpensMinutesBefore:\s*(\d+)~', $js, $ob);
        preg_match('~trackerClosesAt:\s*"(\d{1,2}:\d{2})"~', $js, $ca);
        $start = strtotime($today . ' ' . ($round['start'] ?? ($st[1] ?? '18:30')));
        $win = [$start - 60 * (int) ($ob[1] ?? 10), strtotime($today . ' ' . ($ca[1] ?? '20:35'))];
        $closedAt = santa_closed_at($dir);
        if ($closedAt !== null && $closedAt > $win[0]) $win[1] = min($win[1], $closedAt);   // closed early
    }
    $finished = $win && isset($closedAt) && $closedAt !== null && time() >= $win[1];
    $open = $win && time() >= $win[0] && time() < $win[1];
    // Only look at the admin session if the browser already has one (no sessions for ordinary visitors)
    $admin = !$open && isset($_COOKIE[session_name()]) && santa_is_admin($cfg);
    if (!$open && !$admin) out(200, ['ok' => true, 'open' => false] + ($finished ? ['finished' => true, 'area' => $round['area'] ?? ''] : []));
    $d = json_decode((string) @file_get_contents($file), true) ?: [];
    $pts = [];
    $since = (int) ($_GET['since'] ?? 0); // the map asks only for points newer than the last one it has
    if (($d['date'] ?? '') === $today) foreach ($d['points'] ?? [] as $p) {
        if ($p['t'] <= $since) continue;
        if (!$admin && ($p['t'] < $win[0] || $p['t'] >= $win[1])) continue;
        if (isset($p['acc']) && $p['acc'] > 60) continue; // skip wild GPS fixes
        $pts[] = [round((float) $p['lat'], 5), round((float) $p['lon'], 5), (int) $p['t'], isset($p['spd']) ? round((float) $p['spd'], 1) : null];
    }
    $w = json_decode((string) @file_get_contents($dir . '/sleigh-where.json'), true) ?: [];
    $where = (($w['date'] ?? '') === $today && ($admin || ($w['t'] >= $win[0] && $w['t'] < $win[1]))) ? ['text' => $w['text'], 'road' => $w['road'], 't' => $w['t']] : null;
    out(200, ['ok' => true, 'open' => true, 'area' => $round['area'] ?? '', 'start' => $start ?? null, 'points' => $pts, 'where' => $where, 'now' => time()] + ($admin && !$open ? ['test' => true] : []));
}

// ---- the NAS sends where the sleigh is in words ("on Pound Road, near the corner of High Street") ----
if (($_GET['action'] ?? '') === 'where') {
    if (empty($cfg['push_token']) || !hash_equals((string) $cfg['push_token'], (string) ($_SERVER['HTTP_X_SANTA_TOKEN'] ?? ''))) out(403, ['ok' => false]);
    $j = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($j) || !is_numeric($j['t'] ?? null)) out(400, ['ok' => false]);
    santa_write_atomic($dir . '/sleigh-where.json', json_encode(['date' => date('Y-m-d'), 'text' => santa_cut((string) ($j['text'] ?? ''), 160),
        'road' => santa_cut((string) ($j['road'] ?? ''), 80), 't' => (int) $j['t']], JSON_UNESCAPED_UNICODE) ?: '{}');
    // Public copy for the home page with the map closed (a plain file: much cheaper to serve than this script). Only filled
    // while the map is open to the public (30 min before the start until trackerClosesAt), otherwise emptied. 15 Dec 2026.
    $js = (string) @file_get_contents(__DIR__ . '/../data.js'); $today = date('Y-m-d'); $open = false;
    if (preg_match_all('~\{ date: "(\d{4}-\d{2}-\d{2})"[^}]*\}~', $js, $m)) foreach ($m[0] as $i => $line) {
        if ($m[1][$i] !== $today || preg_match('~special:\s*true~', $line)) continue;
        preg_match('~start: "(\d{1,2}:\d{2})"~', $line, $st);
        preg_match('~' . (in_array((int) date('N'), [6, 7], true) ? 'weekend' : 'weekday') . ':\s*\{\s*time:\s*"(\d{1,2}:\d{2})"~', $js, $dt);
        preg_match('~trackerOpensMinutesBefore:\s*(\d+)~', $js, $ob); preg_match('~trackerClosesAt:\s*"(\d{1,2}:\d{2})"~', $js, $ca);
        $start = strtotime($today . ' ' . ($st[1] ?? ($dt[1] ?? '18:30')));
        $open = time() >= $start - 60 * (int) ($ob[1] ?? 30) && time() < strtotime($today . ' ' . ($ca[1] ?? '20:35'));
    }
    if (santa_closed_at($dir) !== null && time() >= santa_closed_at($dir)) {   // closed early: keep saying "finished"
        santa_write_atomic(__DIR__ . '/../sleigh-where.json', json_encode(['date' => $today, 'finished' => true]) ?: '{}');
        out(200, ['ok' => true]);
    }
    santa_write_atomic(__DIR__ . '/../sleigh-where.json', $open ? (json_encode(['date' => $today, 'text' => santa_cut((string) ($j['text'] ?? ''), 160),
        't' => (int) $j['t']], JSON_UNESCAPED_UNICODE) ?: '{}') : '{}');
    out(200, ['ok' => true]);
}

// ---- the NAS sends the planned roads' shapes (admins draw them under the trail) ----
if (($_GET['action'] ?? '') === 'plangeo') {
    if (empty($cfg['push_token']) || !hash_equals((string) $cfg['push_token'], (string) ($_SERVER['HTTP_X_SANTA_TOKEN'] ?? ''))) out(403, ['ok' => false]);
    $raw = (string) file_get_contents('php://input');
    if (!is_array(json_decode($raw, true)) || strlen($raw) > 3000000) out(400, ['ok' => false]);
    santa_write_atomic($dir . '/plan-roads-geo.json', $raw);
    out(200, ['ok' => true]);
}

// ---- the NAS sends which of tonight's planned roads are done ----
if (($_GET['action'] ?? '') === 'done') {
    if (empty($cfg['push_token']) || !hash_equals((string) $cfg['push_token'], (string) ($_SERVER['HTTP_X_SANTA_TOKEN'] ?? ''))) out(403, ['ok' => false]);
    $j = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($j) || ($j['date'] ?? '') !== date('Y-m-d') || !is_array($j['done'] ?? null)) out(400, ['ok' => false]);
    $done = [];
    foreach (array_slice($j['done'], 0, 200, true) as $road => $t) {
        if (preg_match('~^\d{2}:\d{2}$~', (string) $t)) $done[santa_cut((string) $road, 80)] = (string) $t;
    }
    $rec = ['date' => date('Y-m-d'), 'round' => santa_cut((string) ($j['round'] ?? ''), 80), 'done' => $done, 'now' => santa_cut((string) ($j['now'] ?? ''), 80)];
    santa_write_atomic($dir . '/roads-done.json', json_encode($rec, JSON_UNESCAPED_UNICODE) ?: '{}');
    out(200, ['ok' => true]);
}

// ---- a position from the sleigh phone ----
$raw = (string) file_get_contents('php://input');
$json = json_decode($raw, true);
$in = $_GET + $_POST;
if (is_array($json) && ($json['_type'] ?? '') === 'location') {          // OwnTracks
    $p = ['lat' => $json['lat'] ?? null, 'lon' => $json['lon'] ?? null, 't' => $json['tst'] ?? null,
          'spd' => isset($json['vel']) ? $json['vel'] / 3.6 : null, 'brg' => $json['cog'] ?? null, 'acc' => $json['acc'] ?? null];
    $owntracks = true;
} elseif (is_array($json) && isset($json['location']['coords'])) {        // Traccar Client (JSON)
    $c = $json['location']['coords'];
    $in['id'] = $in['id'] ?? ($json['device_id'] ?? '');
    $p = ['lat' => $c['latitude'] ?? null, 'lon' => $c['longitude'] ?? null, 't' => isset($json['location']['timestamp']) ? strtotime((string) $json['location']['timestamp']) : null,
          'spd' => $c['speed'] ?? null, 'brg' => $c['heading'] ?? null, 'acc' => $c['accuracy'] ?? null];
} else {                                                                  // Traccar (OsmAnd) or GPSLogger
    $spd = $in['spd'] ?? null;                                            // GPSLogger: metres a second
    if ($spd === null && isset($in['speed'])) $spd = (float) $in['speed'] * 0.514444; // OsmAnd: knots
    $t = $in['time'] ?? $in['timestamp'] ?? null;
    $p = ['lat' => $in['lat'] ?? null, 'lon' => $in['lon'] ?? null, 't' => is_numeric($t) ? (float) $t : (is_string($t) ? strtotime($t) : null),
          'spd' => $spd, 'brg' => $in['dir'] ?? $in['bearing'] ?? null, 'acc' => $in['acc'] ?? $in['accuracy'] ?? null];
}
// The NAS can store the Home Assistant address that Traccar Client should send to (shown to owners in Admin → Sleigh tracker)
if (!empty($cfg['push_token']) && hash_equals((string) $cfg['push_token'], (string) ($_SERVER['HTTP_X_SANTA_TOKEN'] ?? '')) && isset($_POST['app_url'])) {
    $u = (string) $_POST['app_url'];
    if (!preg_match('~^https://hooks\.nabu\.casa/[A-Za-z0-9_\-=]+$~', $u)) out(400, ['ok' => false]);
    santa_sleigh_settings_update(function (array &$s) use ($u) { $s['app_url'] = $u; });
    out(200, ['ok' => true]);
}
$key = (string) ($in['key'] ?? $in['id'] ?? '');
$s = santa_sleigh_settings();
$fromNas = !empty($cfg['push_token']) && hash_equals((string) $cfg['push_token'], (string) ($_SERVER['HTTP_X_SANTA_TOKEN'] ?? ''));
if (!$fromNas && (empty($s['key']) || !hash_equals((string) $s['key'], $key))) out(403, ['ok' => false, 'message' => 'Wrong or missing key']);
$lat = is_numeric($p['lat']) ? (float) $p['lat'] : null;
$lon = is_numeric($p['lon']) ? (float) $p['lon'] : null;
if ($lat === null || $lon === null || abs($lat) > 90 || abs($lon) > 180 || ($lat == 0 && $lon == 0)) out(400, ['ok' => false, 'message' => 'No position']);
$t = is_numeric($p['t']) ? (int) $p['t'] : time();
if ($t > 1e12) $t = intdiv($t, 1000);                                     // milliseconds
if ($t > time() + 120 || $t < time() - 6 * 3600) $t = time();
$point = ['t' => $t, 'lat' => round($lat, 6), 'lon' => round($lon, 6),
          'spd' => is_numeric($p['spd']) ? round((float) $p['spd'], 2) : null,
          'brg' => is_numeric($p['brg']) ? round((float) $p['brg']) : null,
          'acc' => is_numeric($p['acc']) ? round((float) $p['acc']) : null];
// Sleigh phone battery % and charging (Traccar via HA; the NAS sends batt/charge) for Admin → Sleigh tracker
if (isset($in['batt']) && is_numeric($in['batt']) && $in['batt'] >= 0 && $in['batt'] <= 100) $point['bat'] = (int) round((float) $in['batt']);
if (isset($in['charge']) && $in['charge'] !== '') $point['chg'] = in_array(strtolower((string) $in['charge']), ['1', 'true', 'yes'], true);
santa_json_update($file, function (array &$d) use ($point, $dir) {
    if (($d['date'] ?? '') !== date('Y-m-d')) {                           // a new night: yesterday's trail moves to trails/ (admins compare rounds)
        if (!empty($d['date']) && !empty($d['points']) && preg_match('~^\d{4}-\d{2}-\d{2}$~', (string) $d['date'])) {
            santa_private_dir($dir . '/trails');
            @file_put_contents($dir . '/trails/' . $d['date'] . '.json', json_encode(['date' => $d['date'], 'points' => $d['points']]));
        }
        $d = ['date' => date('Y-m-d'), 'points' => []];
    }
    $last = end($d['points']) ?: null;
    if ($last && $point['t'] <= $last['t']) return;                       // old or repeated
    $d['points'][] = $point;
    $d['points'] = array_slice($d['points'], -4000); // a whole night (about 11 hours at one every 10 s)
    $d['updated'] = date('c');
});
if (!empty($owntracks)) { header('Content-Type: application/json'); echo '[]'; exit; }
out(200, ['ok' => true]);
