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

/** Send JSON to the Home Assistant webhook. Never blocks the post for long, and never fails it. */
function santa_notify(string $url, array $payload): bool
{
    if ($url === '' || !preg_match('~^https://~', $url)) return false;
    $body = json_encode($payload, JSON_UNESCAPED_UNICODE);
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 6,
        ]);
        curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return $code >= 200 && $code < 300;
    }
    $ctx = stream_context_create(['http' => [
        'method' => 'POST', 'header' => "Content-Type: application/json\r\n", 'content' => $body, 'timeout' => 6,
    ]]);
    return @file_get_contents($url, false, $ctx) !== false;
}
