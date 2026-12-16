<?php
// Sleigh tracker (admins): our own position feed from the sleigh phone (live map, "Santa's nearby" alerts, Facebook updates),
// the switch between our map and GreenAlp, and both maps side by side (ours can show any earlier round's trail).
// Also the switch for the public live map: our own (from these positions) or GreenAlp as a back-up. Shows when the last position arrived, the address for the tracking app
// (owners), and the Practice / Live switch for the nearby alerts (Practice = the NAS only logs what it would send).
declare(strict_types=1);
require __DIR__ . '/../update/lib.php';
date_default_timezone_set('Europe/London');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');

$cfg = is_file(__DIR__ . '/../update/config.php') ? require __DIR__ . '/../update/config.php' : null;
santa_session();
if (!santa_is_admin($cfg)) { header('Location: ./'); exit; }
$me = santa_current_admin();
$owner = ($me['role'] ?? '') === 'owner' || !santa_accounts_exist();
$who = $me['name'] ?? 'PIN';
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$notice = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && santa_csrf_ok()) {
    $act = (string) ($_POST['action'] ?? '');
    if ($act === 'live' || $act === 'practice') {
        santa_sleigh_settings_update(function (array &$s) use ($act) { $s['live'] = $act === 'live'; });
        $notice = $act === 'live' ? '🔔 Nearby alerts are LIVE: people will get them.' : '📝 Practice mode: the NAS only logs what it would send.';
        @file_put_contents(__DIR__ . '/../update/data/admin-signins.log', date('c') . " $who set nearby alerts to $act\n", FILE_APPEND | LOCK_EX);
    } elseif ($act === 'map_own' || $act === 'map_greenalp') {
        santa_sleigh_settings_update(function (array &$s) use ($act) { $s['map'] = $act === 'map_own' ? 'own' : 'greenalp'; });
        $notice = $act === 'map_own' ? '🗺️ The website now shows our own live map (from the sleigh phone).' : '🗺️ The website now shows the GreenAlp map (back-up).';
        @file_put_contents(__DIR__ . '/../update/data/admin-signins.log', date('c') . " $who set the public map to " . substr($act, 4) . "\n", FILE_APPEND | LOCK_EX);
    } elseif ($act === 'newkey' && $owner) {
        santa_sleigh_settings_update(function (array &$s) { $s['key'] = bin2hex(random_bytes(12)); $s['key_made'] = date('c'); });
        $notice = '🔑 New key made. Put the new address in the tracking app (the old one no longer works).';
    }
}
$s = santa_sleigh_settings();
$d = json_decode((string) @file_get_contents(__DIR__ . '/../update/data/sleigh-live.json'), true) ?: [];
$pts = ($d['date'] ?? '') === date('Y-m-d') ? ($d['points'] ?? []) : [];
$last = $pts ? end($pts) : null;
$age = $last ? time() - (int) $last['t'] : null;
$subs = json_decode((string) @file_get_contents(__DIR__ . '/../api/data/push-subscriptions.json'), true) ?: [];
$withPt = count(array_filter($subs, fn($x) => isset($x['pt'])));
$base = 'https://huntingdonsanta.co.uk/api/sleigh.php';
$ago = fn(int $sec) => $sec < 90 ? "$sec seconds ago" : ($sec < 5400 ? round($sec / 60) . ' minutes ago' : round($sec / 3600, 1) . ' hours ago');
?><!doctype html>
<html lang="en-GB"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow"><title>Sleigh tracker | Huntingdon Santa</title>
<link rel="icon" href="/icons/favicon-32.png" type="image/png">
<link rel="stylesheet" href="admin.css">
</head><body><main>
<nav class="who"><a href="./">← Admin home</a><a href="/">Website</a></nav>
<h1>📡 Sleigh tracker</h1>
<?php if ($notice): ?><p class="card notice"><?= $h($notice) ?></p><?php endif; ?>

<?php $ownMap = ($s['map'] ?? 'own') !== 'greenalp'; ?>
<div class="card">
  <h2>Live map on the website</h2>
  <form method="post" id="mapform"><input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf'] ?? '') ?>">
    <input type="hidden" name="action" id="mapaction" value="">
    <label class="switch-row">
      <span class="<?= $ownMap ? 'on' : '' ?>">Our map</span>
      <input type="checkbox" class="switch" id="mapswitch" <?= $ownMap ? '' : 'checked' ?> aria-label="Use the GreenAlp map instead of ours">
      <span class="<?= $ownMap ? '' : 'on' ?>">GreenAlp</span>
    </label>
  </form>
  <?php $vw = json_decode((string) @file_get_contents(__DIR__ . '/../update/data/viewers.json'), true) ?: [];
        $watching = count(array_filter($vw['now'] ?? [], fn($x) => $x > time() - 75)); $pk = $vw['peaks'][date('Y-m-d')] ?? null; ?>
  <p><b>👀 Watching the map now: <span id="watching"><?= $watching ?></span></b><?= $pk ? ' <span class="small">· tonight\'s peak ' . (int) $pk['peak'] . ' at ' . $h($pk['at']) . '</span>' : '' ?></p>
  <p class="small"><?= $ownMap ? 'The website shows <b>our own map</b> (Santa\'s head and a red trail from the sleigh phone). Switch to GreenAlp only if our position feed stops working.'
                               : 'The website shows the <b>GreenAlp</b> map (back-up). Switch back to ours once the position feed is working again.' ?>
     People get the change when they next open the map (within a minute if it's open).</p>
</div>
<script>
setInterval(() => fetch("/api/sleigh.php?action=watching", { cache: "no-store" }).then((r) => r.json()).then((j) => { if (j.ok) document.getElementById("watching").textContent = j.now; }).catch(() => {}), 30000);
document.getElementById("mapswitch").addEventListener("change", function () {
  const toGreenAlp = this.checked;
  if (!confirm(toGreenAlp ? "Switch the website to the GreenAlp map?" : "Switch the website to our own map?")) { this.checked = !toGreenAlp; return; }
  document.getElementById("mapaction").value = toGreenAlp ? "map_greenalp" : "map_own";
  document.getElementById("mapform").submit();
});
</script>

<div class="card">
  <h2>Maps</h2>
  <div class="row" style="align-items:center;gap:8px;flex-wrap:wrap">
    <label class="small" for="night">Round:</label>
    <select id="night" style="font:inherit;padding:6px 8px;border-radius:8px"></select>
    <span class="small" id="trailinfo"></span>
  </div>
  <div class="maps">
    <figure><figcaption>Our map</figcaption><div class="mapbox" id="adminbox"><div id="adminmap" style="position:absolute;inset:0"></div><div class="lt-controls">
      <div class="lt-btn" role="button" tabindex="0" aria-label="Zoom in" title="Zoom in" data-do="in"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#007bff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg></div>
      <div class="lt-btn" role="button" tabindex="0" aria-label="Zoom out" title="Zoom out" data-do="out"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#007bff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"/></svg></div>
      <div class="lt-btn lt-north" role="button" tabindex="0" aria-label="North up" title="North up" data-do="north"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#007bff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polygon points="12,5 15,12 9,12" fill="#007bff"/><polygon points="12,19 15,12 9,12"/></svg></div>
      <div class="lt-btn" role="button" tabindex="0" aria-label="Centre on Santa" title="Centre on Santa" data-do="fit"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#007bff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><line x1="12" y1="2" x2="12" y2="5"/><line x1="12" y1="19" x2="12" y2="22"/><line x1="2" y1="12" x2="5" y2="12"/><line x1="19" y1="12" x2="22" y2="12"/></svg></div>
    </div><div class="lt-credit" id="acredit"><span class="lt-credit-text">© <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a></span><button type="button" class="lt-credit-btn" aria-label="Map credits">i</button></div></div></figure>
    <div class="replay" style="grid-column:1/-1">
      <button type="button" class="mini" id="rplay">▶ Replay</button>
      <input type="range" id="rslider" min="0" max="0" value="0" aria-label="Replay the round: drag to any moment">
      <span class="small" id="rtime"></span>
      <label class="small" style="white-space:nowrap"><input type="checkbox" id="showplan" checked> Planned roads (blue)</label>
      <div class="small" id="planinfo" style="flex-basis:100%"></div>
    </div>
    <figure><figcaption>GreenAlp (live only)</figcaption>
      <div class="mapbox"><iframe id="gamap" title="GreenAlp map" loading="lazy" data-src="https://live.greenalp.com/HuntingdonSanta?frame=1&amp;zoom=15"></iframe></div></figure>
  </div>
  <p class="small">Pick any round to see its planned roads (blue) and, once it's happened, the sleigh's whole trail on top (trails kept from 14 Dec 2026). Tonight's updates itself every few seconds. GreenAlp only shows where the sleigh is now.</p>
</div>

<div class="card">
  <h2>Tonight's position feed</h2>
  <?php if ($last): ?>
    <div class="now <?= $age < 120 ? 'green' : ($age < 600 ? 'amber' : 'red') ?>"><span class="dot"></span>
      <div><b>Last position <?= $h($ago($age)) ?></b> (<?= $h(date('H:i:s', (int) $last['t'])) ?>)<br>
      <span class="small"><?= count($pts) ?> positions tonight<?= $last['spd'] !== null ? ' · ' . $h(round($last['spd'] * 2.237, 1)) . ' mph' : '' ?><?= $last['acc'] !== null ? ' · accurate to ' . $h($last['acc']) . ' m' : '' ?><?php
        // sleigh phone battery: the newest position that has it
        $bat = null; foreach (array_reverse($pts) as $q) if (isset($q['bat'])) { $bat = $q; break; }
        if ($bat): ?> · <b style="color:<?= !empty($bat['chg']) ? '#1d6b3a' : ($bat['bat'] < 20 ? '#d7263d' : ($bat['bat'] < 40 ? '#b36b00' : 'inherit')) ?>">🔋 <?= $h($bat['bat']) ?>%<?= !empty($bat['chg']) ? ' charging' : '' ?></b><?php endif; ?> ·
      <a href="https://www.openstreetmap.org/?mlat=<?= $h($last['lat']) ?>&amp;mlon=<?= $h($last['lon']) ?>#map=17/<?= $h($last['lat']) ?>/<?= $h($last['lon']) ?>" target="_blank" rel="noopener">see it on a map</a></span></div></div>
  <?php else: ?>
    <p class="small">No positions from the sleigh phone today. Start the tracking app (see below) and this page will show them.</p>
  <?php endif; ?>
  <p class="small">This feed drives our live map, the "Santa's nearby" alerts and the Facebook updates. The NAS copies each position from Home Assistant within about 2 seconds. Each night's trail is kept for the Maps above.</p>
</div>

<div class="card">
  <h2>"Santa's nearby" alerts</h2>
  <p><?= !empty($s['live']) ? '<span class="badge ok">LIVE</span> People who turned on reminders get an alert when the sleigh is close and heading their way.'
                             : '<span class="badge grey">PRACTICE</span> The NAS works out who it <i>would</i> alert and only logs it. Nobody gets anything.' ?></p>
  <p class="small"><?= $withPt ?> of <?= count($subs) ?> reminder sign-ups have a street location (kept for a month).</p>
  <form method="post" class="row"><input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf'] ?? '') ?>">
    <?php if (!empty($s['live'])): ?><button class="go" name="action" value="practice">Switch to practice</button>
    <?php else: ?><button class="go green" name="action" value="live" onclick="return confirm('Send real nearby alerts to people from now on?')">Switch alerts on (live)</button><?php endif; ?>
  </form>
</div>

<?php if ($owner): ?>
<div class="card">
  <h2>Set up the tracking app (sleigh phone)</h2>
  <?php if (!empty($s['app_url'])): ?>
    <p><b>Traccar Client</b> (Android or iPhone). The website's security check blocks tracking apps, so the app sends to your
       Home Assistant, and the NAS copies each position here.</p>
    <p><span class="small">Server URL</span> <button class="mini" type="button" onclick="navigator.clipboard.writeText(document.getElementById('appurl').textContent).then(()=>this.textContent='Copied ✓')">Copy</button><br>
       <code id="appurl" style="word-break:break-all"><?= $h($s['app_url']) ?></code></p>
    <p><span class="small">Device identifier:</span> <code>sleigh</code> · <span class="small">Location accuracy: Highest · Distance: 0 · Interval (frequency): 5 seconds.
       Allow location "all the time" and turn battery saving off for the app.</span></p>
  <?php else: ?>
    <p class="small">The Home Assistant address for the tracking app isn't set yet (the NAS puts it here).</p>
  <?php endif; ?>
  <details><summary class="small">Sending straight to the website (blocked by the security check at the moment)</summary>
  <?php if (empty($s['key'])): ?>
    <p class="small">Make a key first.</p>
  <?php else: ?>
    <p class="small">Traccar Client: server URL <code><?= $h($base) ?></code>, device identifier <code><?= $h($s['key']) ?></code>.
       GPSLogger: <code style="word-break:break-all"><?= $h($base) ?>?key=<?= $h($s['key']) ?>&amp;lat=%LAT&amp;lon=%LON&amp;time=%TIMESTAMP&amp;spd=%SPD&amp;dir=%DIR&amp;acc=%ACC</code></p>
  <?php endif; ?>
  <form method="post"><input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf'] ?? '') ?>">
    <button class="mini" name="action" value="newkey"><?= empty($s['key']) ? 'Make a key' : 'Make a new key' ?></button></form>
  </details>
</div>
<?php endif; ?>
<nav class="who" style="margin-top:16px"><a href="./">← Admin home</a><a href="/">Website</a></nav>
</main>
<style>
.switch-row { display: flex; align-items: center; gap: 12px; font-weight: 700; margin: 6px 0 4px; cursor: pointer; }
.switch-row span { color: #9a8a82; } .switch-row span.on { color: inherit; }
.switch { appearance: none; -webkit-appearance: none; width: 56px; height: 30px; border-radius: 999px; background: #2bb35a; position: relative; cursor: pointer; margin: 0; flex: none; transition: background .2s; }
.switch::after { content: ""; position: absolute; top: 3px; left: 3px; width: 24px; height: 24px; border-radius: 50%; background: #fff; box-shadow: 0 1px 3px rgba(0,0,0,.3); transition: transform .2s; }
.switch:checked { background: #d7263d; } .switch:checked::after { transform: translateX(26px); }
.maps { display: grid; grid-template-columns: 1fr; gap: 12px; margin-top: 10px; }
@media (min-width: 800px) { .maps { grid-template-columns: 1fr 1fr; } }
.maps figure { margin: 0; }
.replay { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
.replay input[type=range] { flex: 1; min-width: 160px; accent-color: #e0242f; } .maps figcaption { font-weight: 700; margin-bottom: 4px; }
.mapbox { position: relative; height: 380px; border-radius: 12px; overflow: hidden; border: 2px solid #f2c14e; background: #e9eef2; }
.mapbox iframe { position: absolute; inset: 0; width: 100%; height: 100%; border: 0; }
.mapbox .lt-controls { position: absolute; bottom: 15px; right: 15px; z-index: 5; display: flex; flex-direction: column; gap: 8px; }
.mapbox .lt-btn { width: 42px; height: 42px; background: rgba(255,255,255,.75); border-radius: 6px; display: flex; align-items: center; justify-content: center; cursor: pointer; user-select: none; box-shadow: 0 1px 4px rgba(0,0,0,.15); }
.mapbox .lt-btn:hover { background: rgba(255,255,255,.95); }
.mapbox .lt-north svg { transition: transform .2s ease; }
.mapbox .lt-credit { position: absolute; bottom: 15px; right: 64px; z-index: 5; display: flex; align-items: center; gap: 4px; font-size: 10px; color: #444; }
.mapbox .lt-credit-text { display: none; background: rgba(255,255,255,.85); padding: 2px 6px; border-radius: 10px; white-space: nowrap; }
.mapbox .lt-credit.open .lt-credit-text { display: block; } .mapbox .lt-credit a { color: inherit; }
.mapbox .lt-credit-btn { width: 20px; height: 20px; padding: 0; border: 0; border-radius: 50%; background: rgba(255,255,255,.75); color: #555; font: italic 700 12px/20px Georgia, serif; cursor: pointer; }
.maplibregl-marker.aflag { z-index: 1; } .maplibregl-marker.amk { z-index: 3; } .mapbox .maplibregl-popup { z-index: 10; }
.aflag { line-height: 0; filter: drop-shadow(0 1px 2px rgba(0,0,0,.35)); }
.amk { width: 62px; height: 73px; cursor: pointer; }
.amk span { position: relative; display: block; width: 60px; height: 60px; margin: 0 auto; border-radius: 50%; background: #fff; border: 4px solid #e0242f; box-shadow: 0 2px 8px rgba(0,0,0,.4); box-sizing: border-box; }
.amk span::after { content: ""; position: absolute; left: 50%; bottom: -12px; transform: translateX(-50%); border: 7px solid transparent; border-top: 9px solid #e0242f; border-bottom: 0; }
.amk img { width: 100%; height: 100%; padding: 3px; box-sizing: border-box; display: block; border-radius: 50%; }
</style>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/maplibre-gl/5.24.2/maplibre-gl.min.css" integrity="sha384-uTttxo/aOKbdE5RlD/SPzSDoDmNvGlUYPjONi2MN/b7c9HPSvW07OIuyP7uL6jxK" crossorigin="anonymous">
<script src="https://cdnjs.cloudflare.com/ajax/libs/maplibre-gl/5.24.2/maplibre-gl.min.js" integrity="sha384-wKwaXzAgxjs73Rmz8mQmiFKDr6rj3hwvB/ipG9tAVnjJy1Z5F2iNiH1J1czmn0qr" crossorigin="anonymous"></script>
<script>
(function () {
  const ga = document.getElementById("gamap"); ga.src = ga.dataset.src;
  const sel = document.getElementById("night"), info = document.getElementById("trailinfo");
  const map = new maplibregl.Map({ container: "adminmap", center: [-0.1826, 52.3306], zoom: 12, maxZoom: 19, attributionControl: false, pitchWithRotate: false, touchPitch: false,
    style: { version: 8, sources: { osm: { type: "raster", tiles: ["https://tile.openstreetmap.org/{z}/{x}/{y}.png"], tileSize: 256, maxzoom: 19 } }, layers: [{ id: "osm", type: "raster", source: "osm" }] } });
  // Same buttons as the public map: zoom, compass (north up; the needle turns with the map), show the whole trail
  let fitAll = () => {};
  document.querySelectorAll("#adminbox .lt-btn").forEach((b) => {
    const go = () => ({ in: () => map.zoomIn(), out: () => map.zoomOut(), north: () => map.easeTo({ bearing: 0, pitch: 0, duration: 500 }), fit: () => fitAll() })[b.dataset.do]();
    b.addEventListener("click", go);
    b.addEventListener("keydown", (e) => { if (e.key === "Enter" || e.key === " ") { e.preventDefault(); go(); } });
  });
  map.on("rotate", () => { document.querySelector("#adminbox .lt-north svg").style.transform = `rotate(${-map.getBearing()}deg)`; });
  const credit = document.getElementById("acredit");
  credit.querySelector("button").onclick = () => credit.classList.toggle("open");
  credit.classList.add("open"); setTimeout(() => credit.classList.remove("open"), 6000);
  const santaEl = document.createElement("div"); santaEl.className = "amk"; santaEl.innerHTML = '<span><img src="/icons/santa-192.png" alt=""></span>';
  const flagEl = document.createElement("div"); flagEl.className = "aflag"; flagEl.title = "Start"; flagEl.innerHTML = '<svg width="30" height="38" viewBox="0 0 30 38" aria-hidden="true"><line x1="5" y1="3" x2="5" y2="36" stroke="#333" stroke-width="3" stroke-linecap="round"/><path d="M6.5 4 H27 L21.5 11 L27 18 H6.5 Z" fill="#1fa34f" stroke="#0f5e2b" stroke-width="1.5" stroke-linejoin="round"/></svg>';
  const santa = new maplibregl.Marker({ element: santaEl, anchor: "bottom" }), flag = new maplibregl.Marker({ element: flagEl, anchor: "bottom-left", offset: [-5, 0] });
  // Tap Santa: the street, when that position was and his speed (same as the public map)
  const pop = new maplibregl.Popup({ offset: { bottom: [0, -70], "bottom-left": [0, -70], "bottom-right": [0, -70], top: [0, 4], "top-left": [0, 4], "top-right": [0, 4], left: [30, -36], right: [-30, -36] }, maxWidth: "250px", focusAfterOpen: false }).setHTML("<b>🎅 Santa's location</b>");
  santa.setPopup(pop);
  let popPt = null, popStreet = "", popAt = "", popTrail = [];
  // When he stopped: the first position after he was last moving (speed under ~0.7 mph counts as stopped)
  const stoppedAt = (pts) => { let i = pts.length - 1; while (i >= 0 && pts[i][3] != null && pts[i][3] < 0.31) i--; return pts[Math.min(i + 1, pts.length - 1)][2]; };
  const escH = (t) => String(t).replace(/[&<>"]/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" })[c]);
  function fillPop() {
    if (!popPt || !pop.isOpen()) return;
    const p = popPt, mph = p[3] == null ? null : p[3] * 2.23694;
    const speed = mph == null ? "not known" : mph < 0.7 ? `stopped (${agoText(Date.now() / 1000 + skew - stoppedAt(popTrail))})` : `${Math.round(mph)} mph`;
    const when = new Date(p[2] * 1000).toLocaleTimeString("en-GB", { hour: "2-digit", minute: "2-digit", second: "2-digit", timeZone: "Europe/London" });
    const ago = agoText(Date.now() / 1000 + skew - p[2]);
    pop.setHTML(`<b>🎅 Santa's location</b><div>📍 ${escH(popStreet || "Finding the street…")}</div><div>🕒 ${when} (${ago})</div><div>🛷 Speed: ${speed}</div>`
      + (p[4] != null || p[5] != null ? `<div style="color:#777;font-size:12px">${p[4] != null ? `GPS accurate to ${p[4]} m` : ""}${p[4] != null && p[5] != null ? " · " : ""}${p[5] != null ? `🔋 ${p[5]}%` : ""}</div>` : ""));
    const key = p[0] + "," + p[1];
    if (popAt !== key) {
      popAt = key;
      fetch(`https://photon.komoot.io/reverse?lat=${p[0]}&lon=${p[1]}&limit=1&lang=en&layer=street`).then((r) => r.json()).then((j) => {
        const pr = (j.features && j.features[0] && j.features[0].properties) || {};
        popStreet = [pr.street || pr.name, pr.city || pr.district || pr.locality].filter(Boolean).join(", ") || "Somewhere near here";
        fillPop();
      }).catch(() => { popStreet = "Street not found"; fillPop(); });
    }
  }
  pop.on("open", fillPop);
  const agoText = (s) => { s = Math.max(0, Math.round(s)); const n = (v, u) => `${v} ${u}${v === 1 ? "" : "s"} ago`;
    return s < 5 ? "just now" : s < 60 ? n(s, "sec") : s < 3600 ? n(Math.floor(s / 60), "min") : s < 86400 ? n(Math.floor(s / 3600), "hr") : n(Math.floor(s / 86400), "day"); };
  let skew = 0; // server clock minus this device's
  setInterval(() => { if (pop.isOpen()) fillPop(); }, 1000); // keeps "x secs ago" ticking
  let today = "", timer = 0, lastCount = -1, onMap = false;
  // Replay: null = the whole night (and live for tonight); a number = show the round up to that position
  let allPts = [], replay = null, playTimer = 0, curDate = "", planRoads = {};
  const slider = document.getElementById("rslider"), rtime = document.getElementById("rtime"), playBtn = document.getElementById("rplay");
  const hms = (t) => new Date(t * 1000).toLocaleTimeString("en-GB", { hour: "2-digit", minute: "2-digit", second: "2-digit", timeZone: "Europe/London" });
  function stopPlay() { clearInterval(playTimer); playTimer = 0; playBtn.textContent = "▶ Replay"; }
  slider.oninput = () => { stopPlay(); replay = +slider.value >= allPts.length - 1 ? null : +slider.value; render(); };
  playBtn.onclick = () => {
    if (playTimer) { stopPlay(); return; }
    if (!allPts.length) return;
    if (replay === null) replay = 0;
    playBtn.textContent = "⏸ Pause";
    const step = Math.max(1, Math.round(allPts.length / 600)); // a whole round in about 30 seconds
    playTimer = setInterval(() => {
      replay += step;
      if (replay >= allPts.length - 1) { replay = null; stopPlay(); }
      render(true);
    }, 50);
  };
  // ---- planned roads (from the NAS: OpenStreetMap shapes of the leaders' rough plan) ----
  const flatM = (a, b) => { const r = Math.PI / 180, x = (b[1] - a[1]) * r * Math.cos(a[0] * r), y = (b[0] - a[0]) * r; return 6371000 * Math.hypot(x, y); };
  function segDist(p, a, b) { // metres from p to segment a-b (flat maths, fine for a few km)
    const r = Math.PI / 180, k = Math.cos(p[0] * r), ax = (a[1] - p[1]) * k, ay = a[0] - p[0], bx = (b[1] - p[1]) * k, by = b[0] - p[0];
    const dx = bx - ax, dy = by - ay, L = dx * dx + dy * dy, t = L ? Math.max(0, Math.min(1, -(ax * dx + ay * dy) / L)) : 0;
    return Math.hypot(ax + t * dx, ay + t * dy) * r * 6371000;
  }
  function visited(lines, trail) { // any trail point within 40 m of the road
    for (const ln of lines) for (let i = 1; i < ln.length; i++) {
      const a = ln[i - 1], b = ln[i];
      for (const p of trail) if (Math.abs(p[0] - a[0]) < 0.003 && segDist(p, a, b) < 40) return true;
    }
    return false;
  }
  async function loadPlan(date) {
    planRoads = {};
    try { planRoads = (await (await fetch("/api/sleigh.php?action=trail&plan=1&date=" + date, { cache: "no-store" })).json()).roads || {}; } catch (_) { /* none */ }
    await ready;
    const fc = { type: "FeatureCollection", features: Object.entries(planRoads).map(([name, lines]) => ({ type: "Feature", properties: { name },
      geometry: { type: "MultiLineString", coordinates: lines.map((l) => l.map((p) => [p[1], p[0]])) } })) };
    if (!map.getSource("plan")) {
      map.addSource("plan", { type: "geojson", data: fc });
      map.addLayer({ id: "plan", type: "line", source: "plan", layout: { "line-cap": "round", "line-join": "round" },
        paint: { "line-color": "#1a73e8", "line-width": 6, "line-opacity": 0.45 } }, map.getLayer("edge") ? "edge" : undefined);
      map.on("click", "plan", (e) => new maplibregl.Popup({ closeButton: false }).setLngLat(e.lngLat).setHTML(`<b>${escH(e.features[0].properties.name)}</b><br><span class="small">planned road</span>`).addTo(map));
      map.on("mouseenter", "plan", () => (map.getCanvas().style.cursor = "pointer"));
      map.on("mouseleave", "plan", () => (map.getCanvas().style.cursor = ""));
    } else map.getSource("plan").setData(fc);
    map.setLayoutProperty("plan", "visibility", document.getElementById("showplan").checked ? "visible" : "none");
  }
  document.getElementById("showplan").onchange = (e) => { if (map.getLayer("plan")) map.setLayoutProperty("plan", "visibility", e.target.checked ? "visible" : "none"); };
  function planSummary() {
    const names = Object.keys(planRoads), el = document.getElementById("planinfo");
    if (!names.length) { el.textContent = "No planned roads saved for this night."; return; }
    if (!allPts.length) { el.textContent = `${names.length} planned roads.`; return; }
    const missed = names.filter((n) => !visited(planRoads[n], allPts)).sort();
    el.textContent = `${names.length} planned roads · visited ${names.length - missed.length}` + (missed.length ? ` · not visited: ${missed.join(", ")}` : " · all visited ✓");
  }
  // draw the trail up to the replay point (or all of it)
  function render(follow) {
    const pts = replay === null ? allPts : allPts.slice(0, replay + 1);
    if (!map.getSource("trail")) {
      map.addSource("trail", { type: "geojson", data: line([]) });
      map.addLayer({ id: "edge", type: "line", source: "trail", layout: { "line-cap": "round", "line-join": "round" }, paint: { "line-color": "#5c0a12", "line-width": 7 } });
      map.addLayer({ id: "trail", type: "line", source: "trail", layout: { "line-cap": "round", "line-join": "round" }, paint: { "line-color": "#e0242f", "line-width": 4 } });
    }
    map.getSource("trail").setData(line(pts));
    slider.max = Math.max(0, allPts.length - 1); slider.value = replay === null ? slider.max : replay;
    if (pts.length) {
      const last = pts[pts.length - 1];
      rtime.textContent = replay === null ? (curDate === today ? "Live" : "End of the round") + " · " + hms(last[2]) : hms(last[2]);
      popTrail = pts;
      if (!popPt || popPt[2] !== last[2]) { popPt = last; fillPop(); } // keeps the old street showing until the new one is found
      santa.setLngLat([last[1], last[0]]); flag.setLngLat([pts[0][1], pts[0][0]]);
      if (!onMap) { santa.addTo(map); flag.addTo(map); onMap = true; } // adding again would close Santa's pop-up
      if (follow && !map.getBounds().contains([last[1], last[0]])) map.panTo([last[1], last[0]], { duration: 300 });
    } else { santa.remove(); flag.remove(); onMap = false; rtime.textContent = ""; }
  }
  const ready = new Promise((r) => map.on("load", r));
  const line = (pts) => ({ type: "Feature", properties: {}, geometry: { type: "LineString", coordinates: pts.map((p) => [p[1], p[0]]) } });
  const hm = (t) => new Date(t * 1000).toLocaleTimeString("en-GB", { hour: "2-digit", minute: "2-digit", timeZone: "Europe/London" });
  function metres(a, b) { const R = 6371000, r = Math.PI / 180, dLat = (b[0] - a[0]) * r, dLon = (b[1] - a[1]) * r;
    const x = Math.sin(dLat / 2) ** 2 + Math.cos(a[0] * r) * Math.cos(b[0] * r) * Math.sin(dLon / 2) ** 2; return 2 * R * Math.asin(Math.sqrt(x)); }
  function summary(pts) {
    if (!pts.length) return "No positions for this night.";
    let dist = 0, moving = 0;
    for (let i = 1; i < pts.length; i++) { const d = metres(pts[i - 1], pts[i]), dt = pts[i][2] - pts[i - 1][2];
      if (dt > 0 && dt < 300 && d / dt < 8) { dist += d; if (d / dt > 0.3) moving += dt; } } // ignore jumps and the van (>18 mph)
    const mph = moving ? (dist / moving) * 2.237 : 0;
    return `${hm(pts[0][2])}–${hm(pts[pts.length - 1][2])} · ${pts.length} positions · ${(dist / 1609).toFixed(1)} miles · moving ${Math.round(moving / 60)} min · average ${mph.toFixed(1)} mph while moving`;
  }
  async function show(date, fit) {
    clearTimeout(timer);
    if (fit) { curDate = date; await loadPlan(date); }
    try {
      const j = await (await fetch("/api/sleigh.php?action=trail&date=" + date, { cache: "no-store" })).json();
      const pts = j.points || [];
      if (j.now) skew = j.now - Date.now() / 1000;
      const draw = () => {
        if (fit) { replay = null; stopPlay(); }
        allPts = pts;
        render(false);
        if (pts.length) {
          // Like the public map: Santa (his last position that night, or the replay point) at zoom 14 (Tom's choice)
          fitAll = (instant) => { const q = replay === null ? pts[pts.length - 1] : pts[replay]; map.easeTo({ center: [q[1], q[0]], zoom: 14, duration: instant ? 0 : 600 }); };
        } else {
          // No trail yet (e.g. tonight before the round): show the whole planned area instead
          fitAll = (instant) => {
            const b = new maplibregl.LngLatBounds(); let any = false;
            for (const lines of Object.values(planRoads)) for (const l of lines) for (const p of l) { b.extend([p[1], p[0]]); any = true; }
            if (any) map.fitBounds(b, { padding: 40, maxZoom: 16, duration: instant ? 0 : 600 });
          };
        }
        if (fit) fitAll(true);
        planSummary();
        lastCount = pts.length;
        info.textContent = summary(pts) + (date === today && pts.length ? ` · last ${Math.round((j.now - pts[pts.length - 1][2]) / 60)} min ago` : "");
      };
      await ready; draw();
    } catch (_) { info.textContent = "Couldn't load that night's trail."; }
    if (date === today) timer = setTimeout(() => show(date, false), 5000);
  }
  fetch("/api/sleigh.php?action=trails", { cache: "no-store" }).then((r) => r.json()).then((j) => {
    today = j.today;
    // Every round this season (planned roads in blue), plus any other night with a recorded trail; red trail on top when recorded
    const recorded = new Set(j.dates);
    const dates = [...new Set([...Object.keys(j.rounds), ...j.dates])].sort();
    sel.innerHTML = dates.map((d) => {
      const nice = new Date(d + "T12:00:00").toLocaleDateString("en-GB", { weekday: "short", day: "numeric", month: "short" });
      const tag = d === today ? " · tonight" : recorded.has(d) ? " · trail recorded" : d > today ? " · planned" : " · no trail";
      return `<option value="${d}">${nice} · ${(j.rounds[d] || "no round").replace(/\s+\d+$/, "")}${tag}</option>`;
    }).join("");
    // start on tonight's round, else the latest recorded night, else the next round
    sel.value = dates.includes(today) ? today : [...recorded].sort().pop() || dates.find((d) => d > today) || dates[0];
    show(sel.value, true);
  });
  sel.onchange = () => show(sel.value, true);
})();
</script>
</body></html>
