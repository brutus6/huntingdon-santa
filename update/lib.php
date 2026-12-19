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

/** Leaders' status message with a little basic HTML (Tom, 19 Dec 2026): <br>, <b>/<strong>, <i>/<em> and <a href="...">.
 *  Everything else is dropped (tags) or escaped (text). Links: http(s), mailto, tel or /paths only; "tinyurl.com/x" gets https://;
 *  they open in a new tab; class="button" makes one a button. New lines typed in the box become <br>. $max counts the VISIBLE text only. */
function santa_clean_html(string $s, int $max): string
{
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', ' ', $s) ?? '';
    $s = preg_replace('~<\s*br\s*/?\s*>[ \t]*\R~iu', '<br>', $s) ?? '';      // "<br>" then Enter = one line break
    $s = preg_replace('~\R~u', '<br>', trim($s)) ?? '';
    $s = preg_replace('~<\s*(script|style)\b[^>]*>.*?<\s*/\s*\1\s*>~isu', '', $s) ?? '';   // and whatever was inside them
    $parts = preg_split('~(<\s*/?\s*[a-z][^<>]*>)~iu', $s, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: []; // "5 < 6" isn't a tag
    $out = ''; $open = []; $left = $max;
    foreach ($parts as $p) {
        if ($left <= 0) break;
        if (preg_match('~^<\s*/?\s*[a-z][^<>]*>$~iu', $p)) {
            if (preg_match('~^<\s*br\s*/?\s*>$~i', $p)) { $out .= '<br>'; continue; }
            if (preg_match('~^<\s*(b|strong|i|em)\s*>$~i', $p, $m)) { $t = strtolower($m[1]); $out .= "<$t>"; $open[] = $t; continue; }
            if (preg_match('~^<\s*/\s*(b|strong|i|em|a)\s*>$~i', $p, $m)) {
                $t = strtolower($m[1]);
                if (in_array($t, $open, true)) { while ($open) { $x = array_pop($open); $out .= "</$x>"; if ($x === $t) break; } }
                continue;
            }
            if (!in_array('a', $open, true) && preg_match('~^<\s*a\s[^>]*?href\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))~i', $p, $m)) {
                $u = trim(html_entity_decode($m[1] !== '' ? $m[1] : ($m[2] ?? '') . ($m[3] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if (!preg_match('~^(https?://|mailto:|tel:|/(?!/))~i', $u)) $u = preg_match('~^[a-z0-9][a-z0-9.-]*\.[a-z]{2,}(?:[/?#]|$)~i', $u) ? 'https://' . $u : '';
                $btn = preg_match('~\bclass\s*=\s*["\']?[^"\'>]*\bbutton\b~i', $p) ? ' class="button"' : ''; // shown as a button (19 Dec 2026)
                if ($u !== '') { $out .= '<a href="' . htmlspecialchars($u, ENT_QUOTES | ENT_HTML5, 'UTF-8') . '" target="_blank" rel="noopener"' . $btn . '>'; $open[] = 'a'; }
            }
            continue; // any other tag: dropped
        }
        $text = preg_replace('/\s+/u', ' ', html_entity_decode($p, ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '';
        $len = fn(string $t): int => function_exists('mb_strlen') ? mb_strlen($t, 'UTF-8') : strlen($t);
        if ($len($text) > $left) $text = santa_cut($text, $left);
        $left -= $len($text);
        $out .= htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    while ($open) $out .= '</' . array_pop($open) . '>';
    $out = preg_replace('~(?:<br>\s*){3,}~', '<br><br>', $out) ?? '';
    return trim(preg_replace('~^(?:\s*<br>)+|(?:<br>\s*)+$~', '', $out) ?? '');
}
/** The same message as plain text (phone notifications, admin lists): line breaks become spaces, tags go. */
function santa_html_text(string $s): string
{
    $s = preg_replace('~<br\s*/?>~i', ' ', $s) ?? '';
    return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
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

// ---------------- Admin accounts ----------------
// Admins sign in with email + password (accounts in update/data/admins.json, passwords hashed).
// Until the first account exists, the leaders' PIN opens the admin area once so the owner can create it.

function santa_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    session_start(['cookie_httponly' => true, 'cookie_secure' => (($_SERVER['HTTPS'] ?? 'off') !== 'off'), 'cookie_samesite' => 'Lax', 'cookie_path' => '/']);
}
function santa_admins_file(): string { return __DIR__ . '/data/admins.json'; }
function santa_admins(): array
{
    return json_decode((string) @file_get_contents(santa_admins_file()), true)['users'] ?? [];
}
/** Change the accounts under a lock. $fn gets the users array by reference. */
function santa_admins_update(callable $fn): mixed
{
    santa_private_dir(__DIR__ . '/data');
    return santa_json_update(santa_admins_file(), function (array &$d) use ($fn) {
        $d['users'] ??= [];
        return $fn($d['users']);
    });
}
function santa_accounts_exist(): bool { return count(santa_admins()) > 0; }
/** The signed-in admin's account (with 'email'), or null. Sessions last 8 hours. */
function santa_current_admin(): ?array
{
    santa_session();
    $email = (string) ($_SESSION['santa_user'] ?? '');
    if ($email === '' || ($_SESSION['santa_ok'] ?? 0) < time() - 8 * 3600) return null;
    $u = santa_admins()[$email] ?? null;
    return $u ? $u + ['email' => $email] : null;
}
/** Allowed into admin pages: a signed-in admin who has set their own password, or (before any account
 *  exists) someone who entered the leaders' PIN. */
function santa_is_admin(?array $cfg = null): bool
{
    santa_session();
    if (santa_accounts_exist()) { $u = santa_current_admin(); return $u !== null && empty($u['must_change']); }
    return !empty($_SESSION['santa_ok']) && $_SESSION['santa_ok'] > time() - 8 * 3600 && !empty($_SESSION['santa_pin']);
}
function santa_sign_in_as(string $email): void
{
    santa_session();
    session_regenerate_id(true);
    $_SESSION = ['santa_user' => $email, 'santa_ok' => time(), 'csrf' => bin2hex(random_bytes(16))];
}
function santa_csrf_ok(): bool
{
    santa_session();
    return !empty($_SESSION['csrf']) && hash_equals((string) $_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''));
}
/** A friendly temporary password, e.g. "Tinsel-Sleigh-58". */
function santa_temp_password(): string
{
    $w = ['Tinsel', 'Sleigh', 'Reindeer', 'Snowy', 'Holly', 'Jingle', 'Frosty', 'Cracker', 'Mistletoe', 'Bauble', 'Gingerbread',
          'Sparkle', 'Carol', 'Stocking', 'Chimney', 'Elf', 'Robin', 'Candle', 'Twinkle', 'Pudding', 'Snowflake', 'Lantern'];
    return $w[random_int(0, count($w) - 1)] . '-' . $w[random_int(0, count($w) - 1)] . '-' . random_int(10, 99);
}
/** Problems with a new password, or ''. */
function santa_password_problem(string $pw, string $email): string
{
    if (strlen($pw) < 10) return 'Please use at least 10 characters.';
    if (stripos($pw, explode('@', $email)[0]) !== false) return "Please don't use your email name in your password.";
    if (in_array(strtolower($pw), ['password123', '1234567890', 'qwertyuiop', 'huntingdon', 'santaclaus1', 'christmas1'], true)) return 'That password is too easy to guess.';
    return '';
}
/** Check email + password. Wrong passwords lock that account for 15 minutes after 5 tries. Returns '' or a message. */
function santa_check_login(string $email, string $pw): string
{
    $email = strtolower(trim($email));
    $now = time();
    return (string) santa_admins_update(function (array &$users) use ($email, $pw, $now) {
        if (!isset($users[$email])) { password_verify($pw, '$2y$10$abcdefghijklmnopqrstuuJZr3b0e7l5qEp3sLzVQ0r1cQdF2W5lG'); return 'Wrong email or password.'; }
        $u = &$users[$email];
        if (($u['locked_until'] ?? 0) > $now) return 'Too many wrong passwords. Please wait 15 minutes, or ask Tom to reset it.';
        if (!password_verify($pw, (string) $u['hash'])) {
            $u['fails'] = ($u['fails'] ?? 0) + 1;
            if ($u['fails'] >= 5) { $u['locked_until'] = $now + 900; $u['fails'] = 0; }
            return 'Wrong email or password.';
        }
        $u['fails'] = 0; unset($u['locked_until']);
        $u['last_login'] = date('c');
        if (password_needs_rehash((string) $u['hash'], PASSWORD_DEFAULT)) $u['hash'] = password_hash($pw, PASSWORD_DEFAULT);
        return '';
    });
}

// ---------------- Route plans (rough list of roads per round) ----------------
// Saved plans live in update/data/routes.json. The website gets them from /api/routes.php as soon as
// they're saved. routes-seed.json holds drafts (shown in the planners as a starting point; never on the website).

function santa_routes_file(): string { return __DIR__ . '/data/routes.json'; }
/** Saved plans: [round => ['roads' => [...], 'note' => '', 'updated' => ISO, 'by' => name]] */
function santa_routes_saved(): array
{
    $file = santa_routes_file();
    $old = dirname(__DIR__) . '/routes.json'; // where plans were kept before 2026-11-28 (public)
    if (is_file($old)) {
        santa_private_dir(dirname($file));
        if (!is_file($file)) @copy($old, $file);
        if (is_file($file)) @unlink($old);
    }
    return json_decode((string) @file_get_contents($file), true)['rounds'] ?? [];
}
function santa_routes_seed(): array
{
    return json_decode((string) @file_get_contents(dirname(__DIR__) . '/routes-seed.json'), true)['rounds'] ?? [];
}
/** This year's rounds from data.js, in order: [round => 'YYYY-MM-DD'] (Oxmoor 1 and 2 are separate). */
function santa_routes_rounds(): array
{
    preg_match_all('~\{ date: "(\d{4}-\d{2}-\d{2})", area: "([^"]+)"~', (string) @file_get_contents(dirname(__DIR__) . '/data.js'), $m, PREG_SET_ORDER);
    $rounds = [];
    foreach ($m as $r) if (stripos($r[2], 'world') === false) $rounds[$r[2]] = $r[1];
    return $rounds;
}
/** Save one round's roads (one per line; bullets/numbers and repeats removed). Returns how many roads.
 *  $draft = keep it but hide it from the website (e.g. if there's a problem with the route). */
function santa_routes_save(string $round, string $text, string $note, string $who, bool $draft = false): int
{
    $roads = [];
    foreach (preg_split('~\R~', $text) as $line) {
        $line = santa_clean(preg_replace('~^\s*[-*•\d.)]+\s*~u', '', $line) ?? '', 60);
        if ($line !== '' && !in_array($line, $roads, true)) $roads[] = $line;
    }
    $roads = array_slice($roads, 0, 300);
    $note = santa_clean($note, 400);
    santa_routes_saved(); // moves an old public routes.json across first
    santa_private_dir(dirname(santa_routes_file()));
    santa_json_update(santa_routes_file(), function (array &$d) use ($round, $roads, $note, $who, $draft) {
        $d['rounds'][$round] = ['roads' => $roads, 'note' => $note, 'updated' => date('c'), 'by' => $who] + ($draft ? ['draft' => true] : []);
        $d['updated'] = date('c');
    });
    @file_put_contents(__DIR__ . '/data/admin-signins.log', date('c') . " $who saved roads for $round (" . count($roads) . ($draft ? ', draft' : '') . ")\n", FILE_APPEND | LOCK_EX);
    return count($roads);
}
/** Tell Tom (Home Assistant, event "roads") that a round's roads were saved. Returns '' or why it couldn't. */
function santa_routes_notify(?array $cfg, string $round, int $n, bool $draft, string $who): string
{
    $what = $draft ? "saved $round as a draft (hidden from the website), $n road" . ($n === 1 ? '' : 's')
        : ($n ? "saved $n road" . ($n === 1 ? '' : 's') . " for $round (on the website now)" : "saved $round with no roads (none on the website)");
    return santa_notify((string) ($cfg['ha_webhook'] ?? ''), [
        'event' => 'roads', 'round' => $round, 'name' => $who, 'time' => date('H:i'), 'message' => $what,
        'link' => 'https://huntingdonsanta.co.uk/admin/routes.php?round=' . rawurlencode($round) . '#' . santa_round_anchor($round),
    ]);
}
/** "✅ Saved …" message after a save, saying when it reaches the website. */
function santa_routes_saved_text(string $round, string $date, int $n, bool $draft = false): string
{
    $what = "✅ Saved $n road" . ($n === 1 ? '' : 's') . " for $round.";
    if ($draft) return $what . " It's a draft, so it's hidden from the website until someone presses Save.";
    if ($n === 0) return $what . ' No roads will show on the website for this round.';
    return $what . " It's on the website now.";
}
/** id for a round's planner box, e.g. "round-houghton-wyton" */
function santa_round_anchor(string $round): string { return 'round-' . trim((string) preg_replace('~[^a-z0-9]+~', '-', strtolower($round)), '-'); }
/** Upcoming rounds whose roads aren't on the website yet: [[round, date, why], …] soonest first. */
function santa_routes_todo(): array
{
    $saved = santa_routes_saved(); $seed = santa_routes_seed(); $todo = [];
    foreach (santa_routes_rounds() as $round => $date) {
        if ($date < date('Y-m-d')) continue;
        $r = $saved[$round] ?? null; $n = count($seed[$round]['roads'] ?? []);
        if ($r && !empty($r['draft'])) $why = 'hidden from the website (saved as a draft)';
        elseif ($r) { if ($r['roads']) continue; $why = 'saved with no roads'; }
        else $why = $n ? "draft ready ($n roads), not saved yet" : 'roads to be confirmed';
        $todo[] = [$round, $date, $why];
    }
    return $todo;
}
/** The editing form for one round (used by admin/routes.php and the leaders' page). */
function santa_routes_form(string $round, string $date, array $saved, array $seed, bool $open, string $csrf, string $action = ''): string
{
    $h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    $r = $saved[$round] ?? null;
    $draft = !$r && !empty($seed[$round]);
    $roads = $r['roads'] ?? ($seed[$round]['roads'] ?? []);
    $note = $r['note'] ?? ($seed[$round]['note'] ?? '');
    $state = $roads ? count($roads) . ' roads' . ($draft ? ' (draft, not saved)' : '') : ($draft ? 'roads to be confirmed' : 'no roads yet');
    $hidden = $r && !empty($r['draft']);
    $live = $r && $r['roads'] ? ($hidden ? ' · draft, hidden from the website' : ' · on the website') : '';
    $o = '<details class="round" id="' . $h(santa_round_anchor($round)) . '"' . ($open ? ' open' : '') . '><summary><span>' . $h($round) . ' <span class="small">· ' . $h(date('D j M', strtotime($date) ?: time())) . '</span></span>'
       . '<span class="small">' . $h($state . $live) . '</span></summary>'
       . '<form method="post"><input type="hidden" name="csrf" value="' . $h($csrf) . '"><input type="hidden" name="round" value="' . $h($round) . '">'
       . ($action !== '' ? '<input type="hidden" name="action" value="' . $h($action) . '">' : '')
       . '<label>Roads, in rough order (one per line)<textarea name="roads" placeholder="Green End Road&#10;Fen Lane&#10;…">' . $h(implode("\n", $roads)) . '</textarea></label>'
       . '<label>Note for the public (optional) <textarea class="note" name="note" rows="3" maxlength="400" placeholder="e.g. Starts at the village hall">' . $h($note) . '</textarea></label>'
       . '<div class="saves"><button class="go green" name="publish" value="1">Save ' . $h($round) . '</button>'
       . '<button class="go draft" name="publish" value="0">Save as draft (hide from website)</button></div>';
    if ($hidden) $o .= '<p class="small hidden-note">🙈 Hidden from the website. Press <b>Save ' . $h($round) . '</b> to put it back.</p>';
    if ($r) $o .= '<p class="small">Last saved ' . $h(date('D j M, H:i', strtotime((string) $r['updated']) ?: time())) . ' by ' . $h($r['by'] ?? '?') . '</p>';
    elseif ($draft) $o .= '<p class="small">This is a draft: it isn\'t on the website until someone presses Save.</p>';
    return $o . '</form></details>';
}

// ---------------- Our own sleigh tracker (for the "Santa's nearby" alerts) ----------------
// update/data/sleigh-settings.json: {key: secret in the tracking app's address, live: alerts really sent (else practice)}
function santa_sleigh_settings(): array
{
    return json_decode((string) @file_get_contents(__DIR__ . '/data/sleigh-settings.json'), true) ?: [];
}
function santa_sleigh_settings_update(callable $fn): mixed
{
    santa_private_dir(__DIR__ . '/data');
    return santa_json_update(__DIR__ . '/data/sleigh-settings.json', $fn);
}

// ---------------- SantAI chat (api/chat.php, admin/chat.php) ----------------
const SANTA_CHAT_TAKEOVER_SECS = 1800;   // a volunteer's takeover ends by itself 30 minutes after their last message
/** True while a volunteer has taken the conversation over (SantAI doesn't answer it). */
function santa_chat_taken(array $c): bool
{
    return !empty($c['takeover']) && time() - (int) ($c['takeover']['t'] ?? 0) < SANTA_CHAT_TAKEOVER_SECS;
}
