<?php
// Gallery upload: checks (Turnstile, consent, round, swear words, file type/size), cleans the file
// (photos re-saved without hidden data; video location blanked) and puts it in the PRIVATE approval queue
// (update/data/gallery-pending). Nothing is public until approved at /update/gallery.php.
declare(strict_types=1);
require __DIR__ . '/../update/lib.php';
date_default_timezone_set('Europe/London');
header('Content-Type: application/json');
header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');

function out(int $code, string $msg, bool $ok = false): never
{
    http_response_code($code);
    echo json_encode(['ok' => $ok, 'message' => $msg]);
    exit;
}
register_shutdown_function(function () {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        if (!headers_sent()) { http_response_code(500); header('Content-Type: application/json'); }
        echo json_encode(['ok' => false, 'message' => 'Sorry, something went wrong on our side. Please try again later.']);
    }
});

const CONSENT_VERSION = '2026-11-28';
const CONSENTS = [
    'c_owner' => 'I took this photo/video, or I have permission from the person who did.',
    'c_people' => 'Everyone who can be recognised in it is happy for it to be shared. For anyone under 18, their parent or guardian agrees.',
    'c_publish' => 'I give Huntingdon Santa CIC permission to show it on this website and our social media. I can ask for it to be removed at any time.',
    'c_age' => "I'm 16 or over (or I'm a parent/guardian uploading for my child).",
];
const MAX_IMAGE = 25 * 1024 * 1024;
const MAX_VIDEO = 60 * 1024 * 1024;

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') out(405, 'Please use the upload form.');
$cfgFile = __DIR__ . '/../update/config.php';
$cfg = is_file($cfgFile) ? require $cfgFile : [];
if (empty($cfg['turnstile_secret'])) out(503, "Uploads aren't switched on yet. Please try again soon!");
// an upload over the server limit arrives with no form fields and no files at all
if (empty($_FILES) && empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) out(413, 'That file is too big. Videos can be up to 60 MB and photos up to 25 MB.');

$ip = santa_client_ip($_SERVER);
$ipKey = hash('sha256', 'santa-gallery|' . $ip);
$dataDir = __DIR__ . '/../update/data';
santa_private_dir($dataDir);

// 1. Are you human? (Cloudflare Turnstile)
$token = (string) ($_POST['cf-turnstile-response'] ?? '');
if ($token === '') out(400, "Please complete the 'are you human' check.");
$ch = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10,
    CURLOPT_POSTFIELDS => http_build_query(['secret' => $cfg['turnstile_secret'], 'response' => $token, 'remoteip' => $ip])]);
$verify = json_decode((string) curl_exec($ch), true);
curl_close($ch);
if (empty($verify['success'])) out(400, "The 'are you human' check didn't work. Please try it again.");

// 2. Not too many uploads from one connection
if (!santa_rate_ok($dataDir . '/gallery-rate.json', $ipKey, 10, 3600)) out(429, "You've shared lots already, thank you! Please wait an hour before sharing more.");

// 3. Details and consent
$rounds = santa_round_names(__DIR__ . '/../data.js');
$round = santa_clean((string) ($_POST['round'] ?? ''), 40);
$name = santa_clean((string) ($_POST['name'] ?? ''), 40);
$message = santa_clean((string) ($_POST['message'] ?? ''), 140);
$email = trim((string) ($_POST['email'] ?? ''));
if (!in_array($round, $rounds, true)) out(400, 'Please choose which round your photo or video is from.');
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) out(400, "That email address doesn't look right. You can leave it blank.");
foreach (CONSENTS as $k => $_) if (($_POST[$k] ?? '') !== 'yes') out(400, 'Please tick all four boxes to agree before sharing.');
if (santa_has_swearing($name . ' ' . $message)) out(400, "Your message has language we can't put on the website. Please reword it.");

// 4. The file
$f = $_FILES['media'] ?? null;
if (!$f || !is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) out(400, 'Please choose a photo or video.');
if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) out(413, 'That file is too big. Videos can be up to 60 MB and photos up to 25 MB.');
if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) out(400, "The upload didn't finish. Please try again.");
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) ?: '';
$images = ['image/jpeg', 'image/png', 'image/webp'];
$videos = ['video/mp4' => 'mp4', 'video/quicktime' => 'mov', 'video/webm' => 'webm', 'video/x-m4v' => 'm4v'];
if (in_array($mime, ['image/heic', 'image/heif'], true)) out(415, "That's an iPhone HEIC photo, which websites can't show. Please share it as a JPEG: on iPhone, open it in Photos and use Share, or set Settings > Camera > Formats to 'Most Compatible'.");
$isImage = in_array($mime, $images, true);
if (!$isImage && !isset($videos[$mime])) out(415, 'Please share a photo (JPEG, PNG or WebP) or a video (MP4, MOV or WebM).');
if ($isImage && $f['size'] > MAX_IMAGE) out(413, 'That photo is too big (25 MB at most).');
if (!$isImage && $f['size'] > MAX_VIDEO) out(413, 'That video is too big (60 MB at most). Try a shorter clip.');

$id = date('Ymd-His') . '-' . bin2hex(random_bytes(4));
$pending = $dataDir . '/gallery-pending';
santa_private_dir($pending);
if ($isImage) {
    $file = "$id.jpg";
    if (!santa_save_image($f['tmp_name'], $mime, "$pending/$file", 1600)) out(415, "We couldn't open that photo. Please try a different one.");
    santa_save_image("$pending/$file", 'image/jpeg', "$pending/$id-thumb.jpg", 520);
} else {
    $file = "$id." . $videos[$mime];
    if (!move_uploaded_file($f['tmp_name'], "$pending/$file")) out(500, "Sorry, we couldn't save that. Please try again.");
    santa_strip_video_location("$pending/$file");
}

$consents = [];
foreach (CONSENTS as $k => $text) $consents[$k] = $text;
$meta = [
    'id' => $id, 'type' => $isImage ? 'image' : 'video', 'file' => $file, 'thumb' => $isImage ? "$id-thumb.jpg" : null,
    'round' => $round, 'name' => $name, 'message' => $message, 'email' => $email,
    'uploaded' => date('c'), 'consent_version' => CONSENT_VERSION, 'consents' => $consents, 'visitor' => substr($ipKey, 0, 16),
    'original_type' => $mime, 'original_bytes' => (int) $f['size'],
];
file_put_contents("$pending/$id.json", json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
@file_put_contents($dataDir . '/gallery-consents.log', json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);

santa_notify((string) ($cfg['ha_webhook'] ?? ''), [
    'event' => 'gallery', 'name' => $name !== '' ? $name : 'Someone', 'level' => 'green', 'time' => date('H:i'),
    'message' => ($isImage ? 'Photo' : 'Video') . " from $round" . ($message !== '' ? ": \"$message\"" : ''),
]);
out(200, "Thank you for sharing! 🎉 We check everything before it goes on the website, so it'll appear here soon.", true);
