#!/bin/bash
# End-to-end test of the admin accounts, run by the GitHub deploy (never uploaded). Throwaway PIN 999.
set -eu   # (no pipefail: "curl | grep -q" stops reading early and would look like a failure)
SITE=$(mktemp -d); cp -r . "$SITE/"; cd "$SITE"; rm -f update/data/admins.json
php -r 'file_put_contents("update/config.php", "<?php return " . var_export(["pin_hash" => password_hash("999", PASSWORD_DEFAULT), "ha_webhook" => ""], true) . ";");'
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
php -r '$r=json_decode(file_get_contents("routes.json"),true)["rounds"]["Hartford"]; exit($r["roads"]===["Barn Close","Main Street","Sapley Road"] && $r["note"]==="Starts at the church" ? 0 : 1);' && ok "routes.json has the plan in order" || bad "routes.json wrong"
curl -s $U/routes.json | grep -q "Barn Close" && ok "plan readable by the website" || bad "plan not readable"
curl -s -o /dev/null -w "%{redirect_url}" $U/admin/routes.php | grep -q "/admin/" && ok "route planner needs a sign-in" || bad "route planner open without sign-in"
[ $fail = 0 ] && echo "Admin test: all passed" || { echo "Admin test FAILED"; tail -20 /tmp/php-admin.log; exit 1; }
