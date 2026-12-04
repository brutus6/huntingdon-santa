<?php
// "Report" on a gallery item: records the report, HIDES the item from the public gallery until an admin
// reviews it (Gallery approvals → Reported: Keep or Remove), and tells Tom through Home Assistant.
// A reason (10+ characters) and a contact email are required (too many reports came with no reason, 4 Dec 2026).
// The email is private: only admins see it, on Gallery approvals. Limited to 5 reports an hour per connection.
declare(strict_types=1);
require __DIR__ . '/../update/lib.php';
date_default_timezone_set('Europe/London');
header('Content-Type: application/json');
header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');
$cfg = is_file(__DIR__ . '/../update/config.php') ? require __DIR__ . '/../update/config.php' : [];
$id = (string) ($_POST['id'] ?? '');
$why = santa_clean((string) ($_POST['why'] ?? ''), 300);
$email = trim((string) ($_POST['email'] ?? ''));
function report_refuse(string $msg): never { http_response_code(400); echo json_encode(['ok' => false, 'error' => $msg]); exit; }
$dataDir = __DIR__ . '/../update/data';
$itemsFile = __DIR__ . '/media/items.json';
santa_private_dir($dataDir);
if (!preg_match('~^\d{8}-\d{6}-[0-9a-f]{8}$~', $id)) { http_response_code(400); echo '{"ok":false}'; exit; }
$whyLen = function_exists('mb_strlen') ? mb_strlen($why, 'UTF-8') : strlen($why);
if ($whyLen < 10) report_refuse("Please tell us what's wrong with it (a sentence is fine).");
if ($email === '' || strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) report_refuse('Please give an email address so we can contact you about your report.');
if (!santa_rate_ok($dataDir . '/gallery-report-rate.json', hash('sha256', santa_client_ip($_SERVER)), 5, 3600)) { http_response_code(429); echo json_encode(['ok' => false, 'error' => "You've sent several reports already. Please email us instead."]); exit; }
// only items that are really on the gallery; hide it until reviewed
$item = is_file($itemsFile) ? santa_json_update($itemsFile, function (array &$items) use ($id) {
    foreach ($items as &$it) if (($it['id'] ?? '') === $id) { $it['hidden'] = true; return $it; }
    return null;
}) : null;
if (!$item) { http_response_code(404); echo json_encode(['ok' => false, 'error' => "We couldn't find that one. It may already have been taken down."]); exit; }
santa_json_update($dataDir . '/gallery-reports.json', function (array &$r) use ($id, $why, $email) {
    $r[$id] ??= ['first' => date('c'), 'reports' => []];
    $r[$id]['reports'][] = ['time' => date('c'), 'why' => $why, 'email' => $email];
    $r[$id]['open'] = true;
});
@file_put_contents($dataDir . '/gallery-reports.log', date('c') . ' ' . json_encode(['id' => $id, 'why' => $why, 'email' => $email], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
santa_notify((string) ($cfg['ha_webhook'] ?? ''), ['event' => 'report', 'name' => 'A visitor', 'level' => 'amber', 'time' => date('H:i'),
    'message' => ($item['round'] ?? '') . ' ' . (($item['type'] ?? '') === 'video' ? 'video' : 'photo') . " reported and hidden by $email: \"$why\". Please review it."]);
echo '{"ok":true}';
