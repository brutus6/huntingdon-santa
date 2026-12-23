<?php
// Cookie-free visitor counter: adds 1 to today's tally for one event (e.g. "view_home", "map_open").
// Nothing about the visitor is stored: no cookies, no IP address, no device ID. Totals: /update/stats.php
declare(strict_types=1);
require __DIR__ . '/../update/lib.php';
date_default_timezone_set('Europe/London');
header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');

const SANTA_EVENTS = [
    'view_home', 'view_game', 'view_privacy', 'view_gallery', 'view_404',
    'map_open', 'map_resting', 'finder_search', 'finder_location', 'area_pick', 'calendar_add',
    'install', 'share', 'kind_more', 'tips_open', 'whatsapp', 'facebook', 'game_link', 'view_gallery_link',
    'donate_bank', 'donate_paypal', 'donate_gofundme',
    'game_start', 'game_end', 'gallery_upload', 'alerts_on', 'alerts_off', 'roads_view',
    'alertpop_show', 'alertpop_close', 'alertpop_on', 'alerts_map', 'map_me', 'view_round', 'view_rounds', 'alerts_nextyear', 'map_auto', 'map_fallback', 'gallery_share', 'inapp_show', 'inapp_open', 'inapp_close',
    'wrapped_link', 'view_wrapped', 'wrapped_end', 'view_rounds_map', 'view_about', 'view_donate', 'about_find', 'about_rounds', 'about_donate', 'donate_find', 'donate_about',
];
$e = (string) ($_POST['e'] ?? $_GET['e'] ?? '');
$ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
if (in_array($e, SANTA_EVENTS, true) && $ua !== '' && !preg_match('~bot|crawl|spider|slurp|preview|lighthouse|headless|curl|wget|python~i', $ua)) {
    $dir = __DIR__ . '/data';
    santa_private_dir($dir);
    $file = $dir . '/stats-' . date('Y-m') . '.json';
    $fh = @fopen($file, 'c+');
    if ($fh && flock($fh, LOCK_EX)) {
        $all = json_decode((string) stream_get_contents($fh), true) ?: [];
        $day = date('Y-m-d');
        $all[$day][$e] = ($all[$day][$e] ?? 0) + 1;
        ftruncate($fh, 0); rewind($fh);
        fwrite($fh, json_encode($all));
        fflush($fh); flock($fh, LOCK_UN);
    }
    if ($fh) fclose($fh);
}
http_response_code(204);
