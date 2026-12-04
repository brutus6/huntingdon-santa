#!/bin/bash
# End-to-end test of the gallery, run by the GitHub deploy before uploading (never uploaded itself).
# Uses Cloudflare's official always-pass Turnstile TEST keys and a throwaway PIN.
set -eu   # (no pipefail: "curl | grep -q" stops reading early and would look like a failure)
SITE=$(mktemp -d); cp -r . "$SITE/"; cd "$SITE"
php -r 'file_put_contents("update/config.php", "<?php return " . var_export(["pin_hash" => password_hash("999", PASSWORD_DEFAULT), "ha_webhook" => "", "turnstile_secret" => "1x0000000000000000000000000000000AA"], true) . ";");'
php -S 127.0.0.1:8099 -t "$SITE" >/tmp/php-test.log 2>&1 & PHPPID=$!; trap 'kill $PHPPID' EXIT; sleep 1
U=http://127.0.0.1:8099; T=XXXX.DUMMY.TOKEN.XXXX; fail=0
ok() { echo "  ok: $1"; }; bad() { echo "  FAIL: $1"; echo "::error title=Gallery test::$1"; fail=1; }
up() { curl -s -F "cf-turnstile-response=$T" -F "round=Sawtry" -F "message=$2" -F "name=Test" -F c_owner=yes -F c_people=yes -F c_publish=yes -F "c_age=$3" -F "media=@$1" $U/gallery/upload.php; }
echo "Gallery test:"
r=$(up update/test/gps.jpg "Lovely night" yes); echo "$r" | grep -q '"ok":true' && ok "photo accepted" || bad "photo upload: $r"
r=$(up update/test/loc.mp4 "Santa waving" yes); echo "$r" | grep -q '"ok":true' && ok "video accepted" || bad "video upload: $r"
r=$(up update/test/gps.jpg "what the f.u.c.k" yes); echo "$r" | grep -q '"ok":false' && ok "swearing refused" || bad "swearing not refused: $r"
r=$(up update/test/gps.jpg "hi" no); echo "$r" | grep -q '"ok":false' && ok "missing consent refused" || bad "missing consent not refused: $r"
P=update/data/gallery-pending
photo=$(ls $P/*-thumb.jpg 2>/dev/null | head -1 | sed 's/-thumb//'); video=$(ls $P/*.mp4 2>/dev/null | head -1)
[ -n "$photo" ] && ! grep -q "Exif" "$photo" && ! grep -q "TestPhone" "$photo" && ok "photo saved with no hidden data (no EXIF/GPS)" || bad "photo still has hidden data"
w=$(php -r "echo getimagesize('$photo')[0];"); h=$(php -r "echo getimagesize('$photo')[1];")
[ "$h" -gt "$w" ] && ok "photo turned the right way up (${w}x${h})" || bad "photo not rotated (${w}x${h})"
[ -n "$video" ] && ! grep -q "52.3381" "$video" && ok "video location blanked" || bad "video location still there"
[ -n "$(ls $P/*.json 2>/dev/null)" ] && ok "waiting for approval (not public)" || bad "no pending entries"
[ ! -f gallery/media/items.json ] && ok "nothing public before approval" || bad "something went public early"
curl -s -c /tmp/ck -b /tmp/ck -d pin=999 $U/update/gallery.php > /tmp/mod.html
csrf=$(grep -o 'name="csrf" value="[0-9a-f]*"' /tmp/mod.html | head -1 | grep -o '[0-9a-f]\{32\}'); id=$(basename "$photo" .jpg)
curl -s -c /tmp/ck -b /tmp/ck -d "action=approve&id=$id&csrf=$csrf" $U/update/gallery.php | grep -q "Approved" && ok "approve works" || bad "approve failed"
grep -q "$id" gallery/media/items.json 2>/dev/null && [ -f "gallery/media/$id.jpg" ] && ok "approved photo is on the gallery" || bad "approved photo missing"
curl -s -d "id=$id&why=test report" $U/gallery/report.php | grep -q '"ok":false' && ok "report without an email refused" || bad "report without an email accepted"
curl -s -d "id=$id&why=bad&email=a@example.com" $U/gallery/report.php | grep -q '"ok":false' && ok "report without a proper reason refused" || bad "report without a reason accepted"
curl -s -d "id=$id&why=test report reason&email=not-an-email" $U/gallery/report.php | grep -q '"ok":false' && ok "report with a bad email refused" || bad "report with a bad email accepted"
[ "$(php -r '$i=json_decode(file_get_contents("gallery/media/items.json"),true); foreach($i as $x) if($x["id"]===$argv[1]) echo empty($x["hidden"])?"shown":"hidden";' "$id")" = shown ] && ok "refused reports don't hide the item" || bad "refused report hid the item"
curl -s -d "id=$id&why=test report reason&email=reporter@example.com" $U/gallery/report.php | grep -q '"ok":true' && ok "report accepted" || bad "report refused"
hid() { php -r '$i=json_decode(file_get_contents("gallery/media/items.json"),true); foreach($i as $x) if($x["id"]===$argv[1]) echo empty($x["hidden"])?"shown":"hidden";' "$id"; }
[ "$(hid)" = hidden ] && ok "reported item hidden from the public" || bad "reported item not hidden"
curl -s -c /tmp/ck -b /tmp/ck $U/update/gallery.php > /tmp/mod2.html; grep -q "Reported (1)" /tmp/mod2.html && grep -q "test report reason" /tmp/mod2.html && grep -q "reporter@example.com" /tmp/mod2.html && ok "report shown for review" || bad "report not shown"
curl -s -c /tmp/ck -b /tmp/ck -d "action=keep&id=$id&csrf=$csrf" $U/update/gallery.php | grep -q "Kept" && [ "$(hid)" = shown ] && ok "Keep puts it back on show" || bad "Keep failed"
curl -s -d "id=20990101-000000-deadbeef&why=test report reason&email=reporter@example.com" $U/gallery/report.php | grep -q '"ok":false' && ok "reports for unknown items refused" || bad "unknown item report accepted"
curl -s -o /dev/null -w "%{http_code}" $U/update/data/gallery-consents.log | grep -q 200 && echo "  (php -S ignores .htaccess, so the private-folder check is done on the live site)" || true
[ $fail = 0 ] && echo "Gallery test: all passed" || { echo "Gallery test FAILED"; tail -20 /tmp/php-test.log; exit 1; }
