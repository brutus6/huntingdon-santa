<?php
// Public route plans for the website: each round's rough list of roads, but only from 8am on the day of
// the round (before that the site says "Roads are posted at 8am on the morning of the round").
// Who saved it and when are never included.
declare(strict_types=1);
require __DIR__ . '/../update/lib.php';
date_default_timezone_set('Europe/London');
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: public, max-age=60');
header('X-Robots-Tag: noindex');
$rounds = santa_routes_rounds();
$out = [];
foreach (santa_routes_saved() as $round => $r) {
    if (!isset($rounds[$round]) || !santa_roads_released($rounds[$round]) || empty($r['roads'])) continue;
    $out[$round] = ['roads' => array_values((array) $r['roads']), 'note' => (string) ($r['note'] ?? '')];
}
echo json_encode(['rounds' => $out, 'release' => SANTA_ROADS_RELEASE], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
