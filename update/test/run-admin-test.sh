#!/bin/bash
# End-to-end test of the admin accounts, run by the GitHub deploy (never uploaded). Throwaway PIN 999.
set -eu   # (no pipefail: "curl | grep -q" stops reading early and would look like a failure)
SITE=$(mktemp -d); cp -r . "$SITE/"; cd "$SITE"; rm -f update/data/admins.json
php -r 'file_put_contents("update/config.php", "<?php return " . var_export(["pin_hash" => password_hash("999", PASSWORD_DEFAULT), "ha_webhook" => "", "push_token" => "testtoken"], true) . ";");'
php -S 127.0.0.1:8098 -t "$SITE" >/tmp/php-admin.log 2>&1 & PHPPID=$!; trap 'kill $PHPPID' EXIT; sleep 1
U=http://127.0.0.1:8098; fail=0
ok() { echo "  ok: $1"; }; bad() { echo "  FAIL: $1"; echo "::error title=Gallery test::$1"; fail=1; }
csrf() { grep -o 'name="csrf" value="[0-9a-f]*"' "$1" | head -1 | grep -o '[0-9a-f]\{32\}'; }
temp() { grep -o 'class="temp">[^<]*' "$1" | sed 's/class="temp">//'; }
C1=/tmp/c1; C2=/tmp/c2; C3=/tmp/c3; rm -f $C1 $C2 $C3
echo "Admin test:"
curl -s -c $C1 -b $C1 $U/admin/ | grep -q "First-time setup" && ok "first visit asks for the PIN" || bad "no first-time setup"
curl -s -c $C1 -b $C1 -d pin=999 $U/admin/ > /tmp/a1.html; grep -q "Create the owner account" /tmp/a1.html && ok "PIN leads to owner setup" || bad "PIN didn't lead to setup"
curl -s -c $C1 -b $C1 --data-urlencode "csrf=$(csrf /tmp/a1.html)" -d create_owner=1 -d "name=Tom" -d "email_new=tom@example.com" -d "new1=short" -d "new2=short" $U/admin/ | grep -q "at least 10" && ok "short password refused" || bad "short password allowed"
curl -s -c $C1 -b $C1 -L --data-urlencode "csrf=$(csrf /tmp/a1.html)" -d create_owner=1 -d "name=Tom" -d "email_new=tom@example.com" -d "new1=SantaSleigh2026!" -d "new2=SantaSleigh2026!" $U/admin/ > /tmp/a2.html
grep -q "Signed in as Tom" /tmp/a2.html && grep -q "Manage admin users" /tmp/a2.html && ok "owner created and signed in" || bad "owner not created"
curl -s -c $C3 -b $C3 -d pin=999 $U/admin/ > /tmp/a3.html; grep -q 'name="password"' /tmp/a3.html && ! grep -q "Create the owner" /tmp/a3.html && ! grep -q "Signed in" /tmp/a3.html && ok "PIN no longer opens admin" || bad "PIN still works"
curl -s -c $C3 -b $C3 -d pin=999 $U/update/stats.php | grep -q "sign in to the admin area" && ok "PIN no longer opens visitor counts" || bad "PIN still opens stats"
curl -s -c $C1 -b $C1 $U/admin/users.php > /tmp/u1.html
curl -s -c $C1 -b $C1 --data-urlencode "csrf=$(csrf /tmp/u1.html)" -d action=add -d "name=Sarah O'Brien" -d "email=sarah@example.com" -d role=admin $U/admin/users.php > /tmp/u2.html
T=$(temp /tmp/u2.html); [ -n "$T" ] && ok "admin added with temporary password ($T)" || bad "no temporary password"
curl -s -c $C2 -b $C2 -L --data-urlencode "email=sarah@example.com" --data-urlencode "password=$T" $U/admin/ > /tmp/s1.html
grep -q "choose your own password" /tmp/s1.html && ok "temporary password forces a change" || bad "no forced change"
curl -s -c $C2 -b $C2 $U/update/stats.php | grep -q "Totals" && bad "stats open before changing password" || ok "nothing opens until the password is changed"
curl -s -c $C2 -b $C2 -L --data-urlencode "csrf=$(csrf /tmp/s1.html)" --data-urlencode "current=$T" -d "new1=ReindeerRun2026" -d "new2=ReindeerRun2026" $U/admin/ > /tmp/s2.html
grep -q "Password changed" /tmp/s2.html && grep -q "Signed in as Sarah" /tmp/s2.html && ok "password changed, dashboard shown" || bad "password change failed"
grep -q "Manage admin users" /tmp/s2.html && bad "admin sees user management" || ok "admins don't see user management"
curl -s -c $C2 -b $C2 $U/update/stats.php | grep -q "Totals" && ok "admin can open visitor counts" || bad "admin can't open stats"
curl -s -o /dev/null -w "%{redirect_url}" -c $C2 -b $C2 $U/admin/users.php | grep -q "/admin/" && ok "admins can't open user management" || bad "admin opened users page"
for i in 1 2 3 4 5; do curl -s -c /tmp/c4 -b /tmp/c4 --data-urlencode "email=sarah@example.com" -d "password=wrong$i" $U/admin/ >/dev/null; done
curl -s -c /tmp/c4 -b /tmp/c4 --data-urlencode "email=sarah@example.com" -d "password=ReindeerRun2026" $U/admin/ | grep -q "Too many wrong passwords" && ok "5 wrong passwords lock the account" || bad "no lockout"
curl -s -c $C1 -b $C1 $U/admin/users.php > /tmp/u3.html
curl -s -c $C1 -b $C1 --data-urlencode "csrf=$(csrf /tmp/u3.html)" -d action=reset -d "email=sarah@example.com" $U/admin/users.php > /tmp/u4.html
T2=$(temp /tmp/u4.html); [ -n "$T2" ] && [ "$T2" != "$T" ] && ok "owner reset gives a new temporary password (and unlocks)" || bad "reset failed"
curl -s -c /tmp/c5 -b /tmp/c5 -L --data-urlencode "email=sarah@example.com" --data-urlencode "password=$T2" $U/admin/ | grep -q "choose your own password" && ok "reset password works" || bad "reset password doesn't work"
curl -s -c $C1 -b $C1 --data-urlencode "csrf=$(csrf /tmp/u4.html)" -d action=remove -d "email=sarah@example.com" $U/admin/users.php | grep -q "sarah@example.com" && bad "remove failed" || ok "owner can remove an admin"
curl -s -c /tmp/c6 -b /tmp/c6 --data-urlencode "email=sarah@example.com" -d "password=ReindeerRun2026" $U/admin/ | grep -q "Wrong email or password" && ok "removed admin can't sign in" || bad "removed admin still signs in"
grep -q '"hash": "\$2y\$' update/data/admins.json && ! grep -q "SantaSleigh2026" update/data/admins.json && ok "passwords stored scrambled only" || bad "password storage"
curl -s -c $C1 -b $C1 $U/admin/routes.php > /tmp/r1.html; grep -q "Route planner" /tmp/r1.html && grep -q "Hartford" /tmp/r1.html && ok "route planner lists the rounds" || bad "route planner page"
curl -s -c $C1 -b $C1 --data-urlencode "csrf=$(csrf /tmp/r1.html)" -d "round=Hartford" --data-urlencode $'roads=1. Barn Close\n- Main Street\n\n• Sapley Road\nBarn Close' -d "note=Starts at the church" $U/admin/routes.php | grep -q "Saved 3 roads for Hartford" && ok "roads saved (bullets/numbers removed, duplicates dropped)" || bad "roads not saved"
# "Still to do" only lists rounds still to come, so test with the last round of the season (Sawtry was used until it had been)
LAST=$(php -r 'require "update/lib.php"; $r = array_filter(santa_routes_rounds(), fn($d) => $d >= date("Y-m-d")); echo $r ? array_key_last($r) : "";')
curl -s -c $C1 -b $C1 $U/admin/ > /tmp/todo.html
if [ -z "$LAST" ] || [ "$LAST" = "Hartford" ]; then ok "Still to do: no later round to test with (season over)"
else
  grep -q "Still to do" /tmp/todo.html && grep -q "Roads for <b>$LAST</b>" /tmp/todo.html && ! grep -q "Roads for <b>Hartford</b>" /tmp/todo.html && ok "Still to do lists unsaved rounds ($LAST, not saved Hartford)" || bad "Still to do list wrong"
  ANCHOR=$(php -r 'require "update/lib.php"; echo santa_round_anchor($argv[1]);' "$LAST")
  grep -q "routes.php?round=$(php -r 'echo rawurlencode($argv[1]);' "$LAST")#$ANCHOR" /tmp/todo.html && ok "Still to do links to the round" || bad "Still to do link wrong"
fi
php -r '$r=json_decode(file_get_contents("update/data/routes.json"),true)["rounds"]["Hartford"]; exit($r["roads"]===["Barn Close","Main Street","Sapley Road"] && $r["note"]==="Starts at the church" ? 0 : 1);' && ok "routes.json has the plan in order" || bad "routes.json wrong"
grep -q "Require all denied" update/data/.htaccess && [ ! -e routes.json ] && ok "saved plans kept in the private folder" || bad "saved plans not private"
curl -s $U/api/routes.php | grep -q '"rounds"' && ok "website plans API works" || bad "plans API broken"
curl -s $U/api/routes.php | grep -q "Barn Close" && ! curl -s $U/api/routes.php | grep -q '"by"' && ok "saved plan on the website straight away (without who saved it)" || bad "saved plan not on the website"
echo "Leaders' page test:"
L=/tmp/cl; rm -f $L
curl -s -c $L -b $L $U/update/ > /tmp/l0.html; grep -q "Open the leaders" /tmp/l0.html && ! grep -q "Post to the website" /tmp/l0.html && ok "PIN asked before the page opens" || bad "leaders' page open without PIN"
curl -s -c $L -b $L -d action=unlock -d name=Bob -d pin=111 $U/update/ | grep -q "Wrong PIN" && ok "wrong PIN refused" || bad "wrong PIN not refused"
curl -s -c $L -b $L -d action=unlock -d name=Bob -d pin=999 $U/update/ > /dev/null
curl -s -c $L -b $L $U/update/ > /tmp/l1.html; grep -q "Post to the website" /tmp/l1.html && grep -q "Planned roads" /tmp/l1.html && grep -q "Hi Bob" /tmp/l1.html && ok "right PIN opens the page" || bad "right PIN didn't open the page"
if [ -z "$LAST" ]; then ok "Edit planned roads button: no later round (season over)"   # 22 Dec 2026: the button rightly goes when no rounds are left
else grep -q 'class="jump" href="?round=' /tmp/l1.html && ok "Edit planned roads button at the top" || bad "no Edit planned roads button"; fi
curl -s -c $L -b $L -d action=status -d level=green -d name=Bob $U/update/ | grep -q "out of date" && ok "status needs the page's token" || bad "status posted without token"
curl -s -c $L -b $L -d action=status -d level=amber -d name=Bob --data-urlencode "message=Running late" -d "csrf=$(csrf /tmp/l1.html)" $U/update/ | grep -q "Posted at" && grep -q "Running late" sleigh-status.json && ok "leader posts a status without the PIN again" || bad "status not posted"
curl -s -c $L -b $L -d action=status -d reset=1 -d name= -d level=amber --data-urlencode "message=ignored" -d "csrf=$(csrf /tmp/l1.html)" $U/update/ | grep -q "Reset to" && grep -q '"level": "green"' sleigh-status.json && grep -q "No reported issues" sleigh-status.json && ok "Reset button puts it back to green" || bad "Reset button"
R=$(grep -o 'name="round" value="[^"]*"' /tmp/l1.html | head -1 | sed 's/.*value="//; s/"$//')
if [ -n "$R" ]; then
  curl -s -c $L -b $L -d action=roads --data-urlencode "round=$R" --data-urlencode $'roads=Fen Lane\nNewton Road' -d note= -d "csrf=$(csrf /tmp/l1.html)" $U/update/ | grep -q "Saved 2 roads for" && ok "leader changes the roads ($R)" || bad "leader couldn't save roads"
  php -r '$r=json_decode(file_get_contents("update/data/routes.json"),true)["rounds"][$argv[1]]; exit($r["roads"]===["Fen Lane","Newton Road"] && $r["by"]==="Bob (leader)" ? 0 : 1);' "$R" && ok "leader's roads saved with their name" || bad "leader's roads wrong"
  curl -s $U/api/routes.php | grep -q "Newton Road" && ok "saved roads on the website" || bad "saved roads not on the website"
  curl -s -c $L -b $L -d action=roads -d publish=0 --data-urlencode "round=$R" --data-urlencode $'roads=Fen Lane\nNewton Road' -d note= -d "csrf=$(csrf /tmp/l1.html)" $U/update/ | grep -q "hidden from the website" && ok "Save as draft says it's hidden" || bad "draft save message"
  curl -s $U/api/routes.php | grep -q "Newton Road" && bad "draft still on the website" || ok "draft hidden from the website"
  curl -s -c $L -b $L $U/update/ | grep -q "Hidden from the website" && ok "leaders' page shows it's hidden" || bad "hidden state not shown"
  curl -s -c $L -b $L -d action=roads -d publish=1 --data-urlencode "round=$R" --data-urlencode $'roads=Fen Lane\nNewton Road' -d note= -d "csrf=$(csrf /tmp/l1.html)" $U/update/ > /dev/null
  curl -s $U/api/routes.php | grep -q "Newton Road" && ok "Save puts it back on the website" || bad "Save didn't put it back"
fi
curl -s -c $L -b $L -d action=lock $U/update/ > /dev/null; curl -s -c $L -b $L $U/update/ | grep -q "Open the leaders" && ok "Lock closes the page" || bad "Lock didn't close the page"
rm -f $L; curl -s -c $L -b $L -d level=green -d name=Old -d pin=999 $U/update/ | grep -q "Posted at" && ok "old one-step form (PIN with the post) still works" || bad "old form broken"
curl -s -c /tmp/cl2 -b /tmp/cl2 -d action=roads -d round=Hartford -d roads=Hacked $U/update/ > /dev/null; ! grep -q Hacked update/data/routes.json && ok "roads can't be changed without the PIN" || bad "roads changed without PIN"
curl -s -o /dev/null -w "%{redirect_url}" $U/admin/routes.php | grep -q "/admin/" && ok "route planner needs a sign-in" || bad "route planner open without sign-in"
echo "Sleigh tracker test:"
curl -s -c $C1 -b $C1 $U/admin/sleigh.php > /tmp/s1.html; grep -q "Sleigh tracker" /tmp/s1.html && ok "sleigh tracker page opens for the owner" || bad "sleigh tracker page"
curl -s -c $C1 -b $C1 -d action=newkey -d "csrf=$(csrf /tmp/s1.html)" $U/admin/sleigh.php > /tmp/s2.html; K=$(grep -o 'device identifier <code>[0-9a-f]*' /tmp/s2.html | grep -o '[0-9a-f]\{24\}$')
[ -n "$K" ] && ok "key made" || bad "no key"
curl -s -o /dev/null -w "%{http_code}" "$U/api/sleigh.php?key=wrong&lat=52.34&lon=-0.16" | grep -q 403 && ok "wrong key refused" || bad "wrong key accepted"
curl -s "$U/api/sleigh.php?id=$K&lat=52.3401&lon=-0.1601&timestamp=$(date +%s)&speed=3&bearing=10" | grep -q '"ok":true' && ok "Traccar-style position accepted" || bad "Traccar position"
curl -s "$U/api/sleigh.php?key=$K&lat=52.3402&lon=-0.1602&time=$(( $(date +%s) + 1 ))&spd=1.5&dir=20" | grep -q '"ok":true' && ok "GPSLogger-style position accepted" || bad "GPSLogger position"
curl -s -H 'Content-Type: application/json' -d "{\"_type\":\"location\",\"lat\":52.3403,\"lon\":-0.1603,\"tst\":$(( $(date +%s) + 2 )),\"vel\":5}" "$U/api/sleigh.php?key=$K" | grep -q '^\[\]$' && ok "OwnTracks-style position accepted" || bad "OwnTracks position"
curl -s -H "X-Santa-Token: testtoken" -d lat=52.3404 -d lon=-0.1604 -d time=$(( $(date +%s) + 3 )) "$U/api/sleigh.php" | grep -q '"ok":true' && ok "NAS can relay a position (from Home Assistant)" || bad "NAS relay refused"
curl -s -H "X-Santa-Token: testtoken" "$U/api/sleigh.php?action=read" | grep -q '"lat":52.3404' && ok "NAS can read the trail (4 positions)" || bad "NAS read"
curl -s -o /dev/null -w "%{http_code}" "$U/api/sleigh.php?action=read" | grep -q 403 && ok "trail private without the NAS token" || bad "trail readable"
curl -s -c $C1 -b $C1 $U/admin/sleigh.php | grep -q "4 positions tonight" && ok "admin page shows tonight's positions" || bad "admin positions"
SUB='{"endpoint":"https://fcm.googleapis.com/fcm/send/test123","keys":{"p256dh":"abc","auth":"def"}}'
curl -s --data-urlencode "subscription=$SUB" -d action=subscribe -d area=Hartford -d lat=52.340123 -d lon=-0.160987 -d street="Sapley Road" $U/api/push.php | grep -q '"ok":true' && ok "reminder sign-up with a street location" || bad "sign-up failed"
curl -s -H "X-Santa-Token: testtoken" "$U/api/push.php?action=list" | grep -q '"pt":\[52.3401,-0.161\]' && ok "location stored rounded to ~10 m" || bad "location not rounded/stored"
curl -s -H "X-Santa-Token: testtoken" "$U/api/push.php?action=list" | grep -q '"street":"Sapley Road"' && ok "street name stored" || bad "street name not stored"
php -r '$f="api/data/push-subscriptions.json"; $d=json_decode(file_get_contents($f),true); foreach($d as &$s) $s["pt_since"]="2026-01-01"; file_put_contents($f,json_encode($d));'
curl -s -H "X-Santa-Token: testtoken" "$U/api/push.php?action=list" | grep -q '"pt"\|"street"' && bad "month-old location not deleted" || ok "locations and street names older than a month are deleted"
[ $fail = 0 ] && echo "Admin test: all passed" || { echo "Admin test FAILED"; tail -20 /tmp/php-admin.log; exit 1; }
