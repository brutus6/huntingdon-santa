<?php
// Run by the GitHub deploy before uploading: php update/selftest.php (never uploaded to the website).
require __DIR__ . '/lib.php';

$blocked = [
    'This is shit', 'sh1t weather', 'f.u.c.k', 'f u c k this', 'FUUUCK', 'bullshit', 'what the fuck', 'motherfucker',
    'You twat', 'wanker', 'bloody cold tonight', '$hite', 'b0ll0cks', 'piss off', 'arse', 'a$$', 'C.U.N.T',
];
$allowed = [
    'Running about 20 minutes late, sorry!', 'Back on track in Sawtry', 'Cancelled tonight due to ice',
    'The sleigh is in Hartford now', 'Hello everyone, Santa is on his way', 'Class of 2026 says thanks',
    'Assessing the weather', 'Passing Scotland Road', 'Cocktail party? No, mince pies', 'Dickens Close next',
    'Arsenal fans welcome', 'Sussex Road and Essex Close', 'Shell garage stop', 'Hitchin Road', 'is hit by rain',
    'Mince pies at 6:30 & carols', 'Thanks for 100% support', '',
];
$fail = 0;
foreach ($blocked as $t) if (!santa_has_swearing($t)) { echo "NOT BLOCKED (should be): $t\n"; $fail++; }
foreach ($allowed as $t) if (santa_has_swearing($t)) { echo "BLOCKED (shouldn't be): $t\n"; $fail++; }
if (santa_clean("<b>Hi</b>\n\tthere   ", 140) !== 'Hi there') { echo "santa_clean failed\n"; $fail++; }
if (strlen(santa_clean(str_repeat('a', 300), 140)) !== 140) { echo "length limit failed\n"; $fail++; }
// Visitor address: only trust Cloudflare's header when the request came from Cloudflare
$ipChecks = [
    [['REMOTE_ADDR' => '172.70.85.10', 'HTTP_CF_CONNECTING_IP' => '81.2.3.4'], '81.2.3.4'],       // via Cloudflare
    [['REMOTE_ADDR' => '2a06:98c1::5', 'HTTP_CF_CONNECTING_IP' => '81.2.3.4'], '81.2.3.4'],        // via Cloudflare (IPv6)
    [['REMOTE_ADDR' => '81.2.3.4', 'HTTP_CF_CONNECTING_IP' => '9.9.9.9'], '81.2.3.4'],             // faked header, direct
    [['REMOTE_ADDR' => '81.2.3.4'], '81.2.3.4'],
    [['REMOTE_ADDR' => '172.70.85.10', 'HTTP_CF_CONNECTING_IP' => 'nonsense'], '172.70.85.10'],
];
foreach ($ipChecks as [$srv, $want]) {
    $got = santa_client_ip($srv);
    if ($got !== $want) { echo "IP check failed: wanted $want, got $got\n"; $fail++; }
}
echo $fail ? "$fail problem(s)\n" : "Swear-word filter, cleaning and visitor-address: all " . (count($blocked) + count($allowed) + 2 + count($ipChecks)) . " checks passed\n";
exit($fail ? 1 : 0);
