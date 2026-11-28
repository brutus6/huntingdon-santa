<?php
// Public route plans for the website: each round's rough list of roads, as soon as it's saved
// (drafts are never included: routes-seed.json, or a round saved with "Save as draft"). Who saved it and when are never included.
declare(strict_types=1);
require __DIR__ . '/../update/lib.php';
date_default_timezone_set('Europe/London');
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: public, max-age=60');
header('X-Robots-Tag: noindex');
$rounds = santa_routes_rounds();
$out = [];
foreach (santa_routes_saved() as $round => $r) {
    if (!isset($rounds[$round]) || empty($r['roads']) || !empty($r['draft'])) continue; // drafts stay hidden
    $out[$round] = ['roads' => array_values((array) $r['roads']), 'note' => (string) ($r['note'] ?? '')];
}
echo json_encode(['rounds' => $out], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
