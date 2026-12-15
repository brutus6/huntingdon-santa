<?php
// Nightly back-up of everything the website keeps that isn't in the app files (15 Dec 2026):
// update/data (trails, admins, routes, gallery queue, settings…), api/data (alert sign-ups, stats, chats),
// gallery/media + gallery/data (photos), sleigh-status.json and update/config.php (keys, so a restore is complete).
// NAS only (header X-Santa-Token). Streams one zip. The NAS keeps 14 days of them in ~/backups/santa-site (not on Drive).
declare(strict_types=1);
require __DIR__ . '/../update/lib.php';
header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');
$cfg = is_file(__DIR__ . '/../update/config.php') ? require __DIR__ . '/../update/config.php' : [];
if (empty($cfg['push_token']) || !hash_equals((string) $cfg['push_token'], (string) ($_SERVER['HTTP_X_SANTA_TOKEN'] ?? ''))) {
    http_response_code(403); exit;
}
@set_time_limit(600);
$root = realpath(__DIR__ . '/..');
$items = ['update/data', 'api/data', 'gallery/media', 'gallery/data', 'sleigh-status.json', 'update/config.php'];
$tmp = tempnam(sys_get_temp_dir(), 'santa-backup');
$files = [];
foreach ($items as $it) {
    $p = $root . '/' . $it;
    if (is_file($p)) { $files[$it] = $p; continue; }
    if (!is_dir($p)) continue;
    $iter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($p, FilesystemIterator::SKIP_DOTS));
    foreach ($iter as $f) if ($f->isFile()) $files[$it . '/' . substr($f->getPathname(), strlen($p) + 1)] = $f->getPathname();
}
if (class_exists('ZipArchive')) {
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) { http_response_code(500); exit('zip'); }
    foreach ($files as $name => $path) $zip->addFile($path, $name);
    $zip->setArchiveComment('Huntingdon Santa website data ' . date('c') . ', ' . count($files) . ' files');
    $zip->close();
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="santa-site-' . date('Y-m-d') . '.zip"');
} else {
    http_response_code(500); exit('no ZipArchive on this server');
}
header('Content-Length: ' . filesize($tmp));
header('X-Santa-Files: ' . count($files));
readfile($tmp);
@unlink($tmp);
