<?php
// Helpers for the leaders' sleigh status form (update/index.php).
// Kept separate so the GitHub deploy can test the swear-word filter (update/selftest.php).

// Whole words that are blocked (after lower-casing and undoing number/symbol swaps like sh1t, @ss).
const SANTA_BLOCKED_WORDS = [
    'arse', 'arsed', 'ass', 'asses', 'bastard', 'bastards', 'bellend', 'bint', 'bitch', 'bitches', 'bitchy',
    'bloody', 'bollock', 'bollocks', 'bugger', 'buggered', 'cock', 'cocks', 'crap', 'crappy', 'damn', 'damned',
    'dick', 'dicks', 'dickhead', 'fag', 'fags', 'feck', 'hell', 'jizz', 'knob', 'knobhead', 'minge', 'nob',
    'nobhead', 'paki', 'pakis', 'piss', 'pissed', 'pissing', 'porn', 'prick', 'pricks', 'pussy', 'retard',
    'retarded', 'sex', 'shag', 'shagged', 'slag', 'slut', 'sluts', 'spastic', 'spaz', 'spunk', 'tit', 'tits',
    'titties', 'tosser', 'tossers', 'turd', 'twat', 'twats', 'wank', 'wanker', 'wankers', 'whore', 'whores',
];
// Blocked anywhere inside a word too (so "fuckin", "bullshit", "motherfucker" are caught).
const SANTA_BLOCKED_PARTS = [
    'fuck', 'fuk', 'fck', 'cunt', 'shit', 'wank', 'twat', 'nigg', 'faggot', 'bollock', 'bellend',
    'dickhead', 'arsehole', 'asshole', 'knobhead', 'motherf', 'cocksuck', 'jizz', 'spunk',
];

function santa_lower(string $s): string
{
    return function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
}

function santa_cut(string $s, int $max): string
{
    return function_exists('mb_substr') ? mb_substr($s, 0, $max, 'UTF-8') : substr($s, 0, $max);
}

/** Plain text only: no HTML, no control characters, single spaces, at most $max characters. */
function santa_clean(string $s, int $max): string
{
    $s = strip_tags($s);
    $s = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $s) ?? '';
    $s = trim(preg_replace('/\s+/u', ' ', $s) ?? '');
    return santa_cut($s, $max);
}

/** True if the text contains a blocked word, including disguised ones (sh1t, f.u.c.k, fuuuck, $hite). */
function santa_has_swearing(string $text): bool
{
    $t = strtr(santa_lower($text), [
        '0' => 'o', '1' => 'i', '!' => 'i', '|' => 'i', '3' => 'e', '4' => 'a', '@' => 'a',
        '5' => 's', '$' => 's', '7' => 't', '+' => 't', '8' => 'b', '€' => 'e',
    ]);
    $tokens = preg_split('/[^a-z]+/', $t, -1, PREG_SPLIT_NO_EMPTY) ?: [];

    // Words to check: every word, plus runs of single letters joined up ("f u c k", "f.u.c.k" -> "fuck")
    $candidates = $tokens;
    $run = '';
    foreach (array_merge($tokens, ['']) as $tok) {
        if (strlen($tok) === 1) { $run .= $tok; continue; }
        if (strlen($run) > 2) $candidates[] = $run;
        $run = '';
    }

    foreach ($candidates as $w) {
        $squeezed = preg_replace('/(.)\1+/', '$1', $w) ?? $w; // "fuuuck" -> "fuck"
        foreach ([$w, $squeezed] as $form) {
            if (in_array($form, SANTA_BLOCKED_WORDS, true)) return true;
            foreach (SANTA_BLOCKED_PARTS as $part) {
                if (strpos($form, $part) !== false) return true;
            }
        }
    }
    return false;
}

// Cloudflare's addresses (https://www.cloudflare.com/ips/, checked 2026-11-27)
const SANTA_CLOUDFLARE = [
    '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18',
    '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
    '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
    '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
];

function santa_ip_in(string $ip, string $cidr): bool
{
    [$net, $bits] = explode('/', $cidr);
    $a = @inet_pton($ip); $b = @inet_pton($net);
    if ($a === false || $b === false || strlen($a) !== strlen($b)) return false;
    $bits = (int) $bits; $bytes = intdiv($bits, 8); $rem = $bits % 8;
    if (substr($a, 0, $bytes) !== substr($b, 0, $bytes)) return false;
    if ($rem === 0) return true;
    $mask = chr((0xFF << (8 - $rem)) & 0xFF);
    return (($a[$bytes] & $mask) === ($b[$bytes] & $mask));
}

/** The visitor's address. Cloudflare's CF-Connecting-IP is only believed when the request really came from
 *  Cloudflare; anyone going straight to the server could otherwise fake it to dodge the wrong-PIN lockout. */
function santa_client_ip(array $server): string
{
    $remote = (string) ($server['REMOTE_ADDR'] ?? '');
    $cf = (string) ($server['HTTP_CF_CONNECTING_IP'] ?? '');
    if ($cf !== '' && filter_var($cf, FILTER_VALIDATE_IP)) {
        foreach (SANTA_CLOUDFLARE as $range) {
            if (santa_ip_in($remote, $range)) return $cf;
        }
    }
    return $remote !== '' ? $remote : 'unknown';
}

/** Make a folder that the web server never serves (for the log and PIN-attempt records). */
function santa_private_dir(string $dir): void
{
    if (!is_dir($dir)) @mkdir($dir, 0750, true);
    $ht = $dir . '/.htaccess';
    if (!is_file($ht)) @file_put_contents($ht, "Require all denied\nDeny from all\n");
}

/** Write a file in one go, so the website never reads a half-written status. */
function santa_write_atomic(string $file, string $data): bool
{
    $tmp = $file . '.tmp' . getmypid();
    if (@file_put_contents($tmp, $data, LOCK_EX) === false) return false;
    return @rename($tmp, $file);
}

/** Send JSON to the Home Assistant webhook. Never blocks the post for long, and never fails it.
 *  Returns '' when it worked, otherwise a short reason (shown to the leader, so they can tell Tom). */
function santa_notify(string $url, array $payload): string
{
    $url = trim($url);
    if ($url === '') return 'not set up';
    if (!preg_match('~^https://~', $url)) return 'bad address';
    $body = json_encode($payload, JSON_UNESCAPED_UNICODE);
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 6,
        ]);
        curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($code >= 200 && $code < 300) return '';
        return $code ? "HTTP $code" : ($err !== '' ? santa_cut($err, 80) : 'no reply');
    }
    $ctx = stream_context_create(['http' => [
        'method' => 'POST', 'header' => "Content-Type: application/json\r\n", 'content' => $body, 'timeout' => 6, 'ignore_errors' => true,
    ]]);
    $ok = @file_get_contents($url, false, $ctx);
    $status = isset($http_response_header[0]) ? (string) $http_response_header[0] : '';
    if ($ok !== false && preg_match('~ 2\d\d ~', $status . ' ')) return '';
    return $status !== '' ? santa_cut($status, 40) : 'no reply';
}

// ---------------- Gallery helpers ----------------

/** Re-save a photo as JPEG no bigger than $max px: fixes the rotation and drops ALL hidden data (GPS etc.). */
function santa_save_image(string $src, string $mime, string $dest, int $max): bool
{
    $im = match ($mime) {
        'image/jpeg' => @imagecreatefromjpeg($src),
        'image/png' => @imagecreatefrompng($src),
        'image/webp' => @imagecreatefromwebp($src),
        default => false,
    };
    if (!$im) return false;
    if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
        $o = (int) ((@exif_read_data($src) ?: [])['Orientation'] ?? 1);
        $angle = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
        if ($angle) { $r = imagerotate($im, $angle, 0); if ($r) { imagedestroy($im); $im = $r; } }
    }
    $w = imagesx($im); $h = imagesy($im);
    $s = min(1, $max / max($w, $h));
    $nw = max(1, (int) round($w * $s)); $nh = max(1, (int) round($h * $s));
    $out = imagecreatetruecolor($nw, $nh);
    imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255)); // transparent PNGs get a white background
    imagecopyresampled($out, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
    imageinterlace($out, true);
    $ok = imagejpeg($out, $dest, 82);
    imagedestroy($im); imagedestroy($out);
    return $ok;
}

/** Blank out the recording location phones write into videos (ISO 6709 text like "+52.3381-000.1612+010.000/").
 *  It lives in the file's header, at the start or the end, so only those parts are searched. */
function santa_strip_video_location(string $file): void
{
    $size = filesize($file);
    $fh = fopen($file, 'r+b');
    if (!$fh) return;
    $chunk = 4 * 1024 * 1024;
    foreach (array_unique([0, max(0, $size - $chunk)]) as $start) {
        fseek($fh, $start);
        $data = (string) fread($fh, $chunk);
        $clean = preg_replace_callback('~[+-]\d{2}\.\d{2,}[+-]\d{3}\.\d{2,}(?:[+-]\d+(?:\.\d+)?)?(?:CRS[A-Z0-9:]*;?)?/~',
            fn($m) => preg_replace('/\d/', '0', $m[0]), $data);
        if ($clean !== null && $clean !== $data) { fseek($fh, $start); fwrite($fh, $clean); }
    }
    fclose($fh);
}

/** Folder the public can see files in, but where nothing can run as a program. */
function santa_media_dir(string $dir): void
{
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $ht = $dir . '/.htaccess';
    if (!is_file($ht)) @file_put_contents($ht, "Options -Indexes\n<FilesMatch \"\\.(php|phtml|phar|pl|py|cgi|sh|html?|svg|js)$\">\nRequire all denied\n</FilesMatch>\n");
}

/** Read-modify-write a JSON file under a lock. */
function santa_json_update(string $file, callable $fn): mixed
{
    $fh = fopen($file, 'c+');
    if (!$fh || !flock($fh, LOCK_EX)) return null;
    $data = json_decode((string) stream_get_contents($fh), true) ?: [];
    $result = $fn($data);
    ftruncate($fh, 0); rewind($fh);
    fwrite($fh, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    fflush($fh); flock($fh, LOCK_UN); fclose($fh);
    return $result;
}

/** Simple per-visitor limit: true if this key has done $what fewer than $max times in $seconds (and records it). */
function santa_rate_ok(string $file, string $key, int $max, int $seconds): bool
{
    $now = time();
    return (bool) santa_json_update($file, function (array &$d) use ($key, $max, $seconds, $now) {
        foreach ($d as $k => $times) { $d[$k] = array_values(array_filter((array) $times, fn($t) => $t > $now - $seconds)); if (!$d[$k]) unset($d[$k]); }
        if (count($d[$key] ?? []) >= $max) return false;
        $d[$key][] = $now;
        return true;
    });
}

/** Round names from the site's data.js (so the gallery always offers this year's rounds). */
function santa_round_names(string $dataJs): array
{
    preg_match_all('~area: "([^"]+)"~', (string) @file_get_contents($dataJs), $m);
    $names = [];
    foreach ($m[1] as $a) {
        if (stripos($a, 'world') !== false) continue;
        $names[preg_replace('~\s+\d+$~', '', $a)] = true;
    }
    return array_keys($names);
}

// ---------------- Admin sign-in ----------------

function santa_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    session_start(['cookie_httponly' => true, 'cookie_secure' => (($_SERVER['HTTPS'] ?? 'off') !== 'off'), 'cookie_samesite' => 'Lax', 'cookie_path' => '/']);
}

/** Admin pages: once Google sign-in is set up (google_client_id + admin_emails in config), only approved
 *  Google accounts get in; until then the leaders' PIN works. Sessions last 8 hours. */
function santa_google_on(?array $cfg): bool
{
    return is_array($cfg) && !empty($cfg['google_client_id']) && !empty($cfg['admin_emails']);
}
function santa_is_admin(?array $cfg): bool
{
    santa_session();
    if (empty($_SESSION['santa_ok']) || $_SESSION['santa_ok'] < time() - 8 * 3600) return false;
    return !santa_google_on($cfg) || !empty($_SESSION['santa_admin']);
}
/** Check a Google sign-in token with Google, and that the account is on the approved list. Returns the email or ''. */
function santa_google_email(array $cfg, string $credential): string
{
    if ($credential === '' || strlen($credential) > 4096) return '';
    $ch = curl_init('https://oauth2.googleapis.com/tokeninfo?id_token=' . rawurlencode($credential));
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
    $t = json_decode((string) curl_exec($ch), true);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code !== 200 || !is_array($t)) return '';
    $email = strtolower((string) ($t['email'] ?? ''));
    $approved = array_map(fn($e) => strtolower(trim($e)), (array) $cfg['admin_emails']);
    $ok = ($t['aud'] ?? '') === $cfg['google_client_id']
        && in_array($t['iss'] ?? '', ['accounts.google.com', 'https://accounts.google.com'], true)
        && (($t['email_verified'] ?? '') === 'true' || ($t['email_verified'] ?? false) === true)
        && (int) ($t['exp'] ?? 0) > time()
        && in_array($email, $approved, true);
    return $ok ? $email : '';
}
