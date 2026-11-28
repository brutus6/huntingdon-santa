<?php
// "Report" on a gallery item: tells Tom through Home Assistant. Limited to 5 reports an hour per connection.
declare(strict_types=1);
require __DIR__ . '/../update/lib.php';
date_default_timezone_set('Europe/London');
header('Content-Type: application/json');
header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');
$cfg = is_file(__DIR__ . '/../update/config.php') ? require __DIR__ . '/../update/config.php' : [];
$id = (string) ($_POST['id'] ?? '');
$why = santa_clean((string) ($_POST['why'] ?? ''), 200);
$dataDir = __DIR__ . '/../update/data';
santa_private_dir($dataDir);
if (!preg_match('~^\d{8}-\d{6}-[0-9a-f]{8}$~', $id)) { http_response_code(400); echo '{"ok":false}'; exit; }
if (!santa_rate_ok($dataDir . '/gallery-report-rate.json', hash('sha256', santa_client_ip($_SERVER)), 5, 3600)) { http_response_code(429); echo '{"ok":false}'; exit; }
@file_put_contents($dataDir . '/gallery-reports.log', date('c') . ' ' . json_encode(['id' => $id, 'why' => $why], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
santa_notify((string) ($cfg['ha_webhook'] ?? ''), ['event' => 'report', 'name' => 'A visitor', 'level' => 'amber', 'time' => date('H:i'),
    'message' => "Gallery item $id" . ($why !== '' ? ": $why" : '')]);
echo '{"ok":true}';
