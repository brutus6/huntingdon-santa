#!/bin/bash
# Test of the "Ask Santa's helpers" chat API (api/chat.php), run by the GitHub deploy (never uploaded).
set -eu
SITE=$(mktemp -d); cp -r . "$SITE/"; cd "$SITE"; rm -f update/data/chat*.json update/data/chat-ping
mkdir -p update/data
php -r 'file_put_contents("update/config.php", "<?php return " . var_export(["pin_hash" => password_hash("999", PASSWORD_DEFAULT), "ha_webhook" => "", "push_token" => "testtoken"], true) . ";");'
php -S 127.0.0.1:8097 -t "$SITE" >/tmp/php-chat.log 2>&1 & PHPPID=$!; trap 'kill $PHPPID' EXIT; sleep 1
U=http://127.0.0.1:8097/api/chat.php; fail=0
ok() { echo "  ok: $1"; }; bad() { echo "  FAIL: $1"; echo "::error title=Chat test::$1"; fail=1; }
C=0123456789abcdef01234567
echo "Chat test:"
curl -s "$U?action=status" | grep -q '"open":false' && ok "off by default" || bad "open while off"
curl -s -d action=send -d conv=$C -d "text=hello" $U | grep -q '"ok":false' && ok "can't send while off" || bad "sent while off"
echo '{"mode":"live"}' > update/data/chat-settings.json
H=$(TZ=Europe/London date +%-H)
if [ "$H" -ge 8 ] && [ "$H" -lt 22 ]; then
  curl -s "$U?action=status" | grep -q '"open":true' && ok "live in the day" || bad "not open when live"
  curl -s -d action=send -d conv=bad -d "text=hello" $U | grep -q 'reload' && ok "bad conversation id refused" || bad "bad id accepted"
  curl -s -d action=send -d conv=$C -d "text=<b>Is Santa</b> coming to Hartford?" $U > /tmp/s.json
  grep -q '"ok":true' /tmp/s.json && grep -q '"text":"Is Santa coming to Hartford?"' /tmp/s.json && ok "question saved, HTML removed" || { cat /tmp/s.json; bad "question not saved"; }
  curl -s -d action=send -d conv=$C -d "text=you are shit" $U | grep -q 'friendly' && ok "swearing refused" || bad "swearing allowed"
  curl -s "$U?action=queue" | grep -q '"ok":false' && ok "queue needs the NAS token" || bad "queue open to anyone"
  curl -s -H "X-Santa-Token: testtoken" "$U?action=queue" > /tmp/q.json
  grep -q "\"id\":\"$C\"" /tmp/q.json && ok "NAS sees the question" || { cat /tmp/q.json; bad "NAS doesn't see it"; }
  P=$(php -r 'echo json_decode(file_get_contents("/tmp/q.json"), true)["ping"];')
  T0=$(date +%s); curl -s -H "X-Santa-Token: testtoken" "$U?action=queue&wait=2&since=$P" > /dev/null; T1=$(date +%s)
  [ $((T1 - T0)) -ge 2 ] && ok "NAS request waits when nothing's new" || bad "didn't wait"
  curl -s -d action=send -d conv=$C -d "text=and Brampton?" $U > /dev/null
  T0=$(date +%s); curl -s -H "X-Santa-Token: testtoken" "$U?action=queue&wait=10&since=$P" | grep -q "Brampton" && ok "a new question wakes it" || bad "new question missing"; T1=$(date +%s)
  [ $((T1 - T0)) -lt 5 ] && ok "woke straight away" || bad "didn't wake straight away"
  curl -s -H "X-Santa-Token: wrong" -H "Content-Type: application/json" --data-binary '{"conv":"'$C'","text":"Hi"}' "$U?action=answer" | grep -q '"ok":false' && ok "answers need the token" || bad "answer without token"
  curl -s -H "X-Santa-Token: testtoken" -H "Content-Type: application/json" --data-binary '{"conv":"'$C'","text":"Yes! Thursday 17 December 🎅","flag":"human"}' "$U?action=answer" | grep -q '"ok":true' && ok "NAS answer saved" || bad "answer not saved"
  curl -s -d action=send -d conv=$C -d "text=what about buttons" $U > /dev/null
  curl -s -H "X-Santa-Token: testtoken" -H "Content-Type: application/json" --data-binary '{"conv":"'$C'","text":"Tap below","buttons":["track","roads:Brampton","<script>","alerts","donate"]}' "$U?action=answer" > /dev/null
  curl -s "$U?action=poll&conv=$C&after=4" > /tmp/b.json
  grep -q '"buttons":\["track","roads:Brampton","alerts"\]' /tmp/b.json && ok "buttons checked and limited to 3" || { cat /tmp/b.json; bad "buttons wrong"; }
  curl -s "$U?action=poll&conv=$C&after=2" > /tmp/p.json
  grep -q '"who":"helper"' /tmp/p.json && grep -q '"waiting":false' /tmp/p.json && ! grep -q 'Hartford' /tmp/p.json && ok "visitor gets only the new answer" || { cat /tmp/p.json; bad "poll wrong"; }
  curl -s -H "X-Santa-Token: testtoken" "$U?action=queue" | grep -q "\"id\":\"$C\"" && bad "answered question still queued" || ok "answered question leaves the queue"
  grep -q '"human": true' update/data/chat.json && ok "flagged for a volunteer" || bad "not flagged"
  # A volunteer takes over (Admin → Chat): SantAI must leave the conversation alone
  php -r '$f="update/data/chat.json"; $d=json_decode(file_get_contents($f),true); $d["convs"]["'$C'"]["takeover"]=["by"=>"Tom","t"=>time()]; file_put_contents($f,json_encode($d));'
  curl -s -d action=send -d conv=$C -d "text=are you a real person" $U > /dev/null
  curl -s -H "X-Santa-Token: testtoken" "$U?action=queue" > /tmp/h.json
  grep -q '"held":\[{"id":"'$C'"' /tmp/h.json && ! grep -q '"convs":\[{"id":"'$C'"' /tmp/h.json && ok "taken-over chat is held, not given to SantAI" || { cat /tmp/h.json; bad "takeover ignored"; }
  curl -s -H "X-Santa-Token: testtoken" -H "Content-Type: application/json" --data-binary '{"conv":"'$C'","text":"SantAI here"}' "$U?action=answer" | grep -q '"ok":false' && ok "SantAI can't answer a taken-over chat" || bad "SantAI answered over a volunteer"
  curl -s "$U?action=poll&conv=$C&after=0" | grep -q '"taken":true' && ok "visitor's page knows a volunteer is there" || bad "taken not shown"
  for i in 1 2 3 4 5 6; do curl -s -d action=send -d conv=$C -d "text=question $i" $U > /tmp/r.json; done
  grep -q 'a lot of questions' /tmp/r.json && ok "rate limit (8 in 10 minutes)" || { cat /tmp/r.json; bad "no rate limit"; }
  grep -q '"ip"\|127.0.0.1' update/data/chat.json && bad "IP address stored" || ok "no IP address in the chat file"
else
  curl -s -d action=send -d conv=$C -d "text=hello" $U | grep -q '8am to 10pm' && ok "closed at night ($H:00)" || bad "open at night"
fi
[ $fail -eq 0 ] && echo "Chat test passed" || exit 1
