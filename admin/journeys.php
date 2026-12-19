<?php
// Edit routes (admins, Tom 19 Dec 2026): fix a round's journey on the all-rounds map, its round page picture and its miles.
// Drag waypoints, click the line to add one, delete a point or a section, "Follow the roads" between two points (FOSSGIS
// OSRM walking routes; only the two points are sent), undo, save, reset. Saves go to update/data/route-edits/DATE.json;
// the NAS (route_edits.py, every 10 minutes) rebuilds the journey picture, round page, all-rounds map and season report miles,
// and publishes outside round hours. The original trail is never changed: "Reset to original" just removes the edit.
declare(strict_types=1);
require __DIR__ . '/../update/lib.php';
date_default_timezone_set('Europe/London');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
$cfg = is_file(__DIR__ . '/../update/config.php') ? require __DIR__ . '/../update/config.php' : null;
santa_session();
if (!santa_is_admin($cfg)) { header('Location: ./'); exit; }
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$dir = __DIR__ . '/../update/data/route-edits';
santa_private_dir($dir);
$who = (string) (santa_current_admin()['email'] ?? 'leader');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    if (!santa_csrf_ok()) { http_response_code(403); echo json_encode(['ok' => false, 'message' => 'Please reload the page and try again.']); exit; }
    $date = (string) ($_POST['date'] ?? '');
    if (!preg_match('~^\d{4}-\d{2}-\d{2}$~', $date)) { http_response_code(400); echo json_encode(['ok' => false]); exit; }
    $rec = ['date' => $date, 'saved_at' => date('c'), 'by' => $who];
    if (($_POST['action'] ?? '') === 'reset') {
        $rec['reset'] = true;
    } else {
        $line = json_decode((string) ($_POST['line'] ?? ''), true);
        $ok = is_array($line) && count($line) >= 2 && count($line) <= 5000;
        $clean = [];
        foreach ($ok ? $line : [] as $p) {
            if (!is_array($p) || count($p) < 2 || !is_numeric($p[0]) || !is_numeric($p[1]) || abs((float) $p[0]) > 180 || abs((float) $p[1]) > 90) { $ok = false; break; }
            $clean[] = [round((float) $p[0], 6), round((float) $p[1], 6)];
        }
        if (!$ok) { http_response_code(400); echo json_encode(['ok' => false, 'message' => 'That route could not be saved.']); exit; }
        $rec['line'] = $clean;
    }
    santa_write_atomic("$dir/$date.json", json_encode($rec));
    echo json_encode(['ok' => true, 'saved_at' => $rec['saved_at']]);
    exit;
}
$edits = [];
foreach (glob("$dir/*.json") ?: [] as $f) { $e = json_decode((string) file_get_contents($f), true); if (is_array($e) && isset($e['date'])) $edits[$e['date']] = $e; }
?><!doctype html>
<html lang="en-GB"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow"><title>Edit routes | Huntingdon Santa</title>
<link rel="icon" href="/icons/favicon-32.png" type="image/png"><link rel="stylesheet" href="admin.css">
<style>
  #emap { width: 100%; height: min(62vh, 560px); border-radius: 12px; border: 1px solid #e3d6cc; background: #e9eef2; }
  .bar { display: flex; flex-wrap: wrap; gap: 6px; margin: 10px 0; align-items: center; }
  .bar button, .bar select { font: inherit; border-radius: 10px; border: 1px solid #d8c9bd; background: #fff; padding: 9px 12px; font-weight: 600; cursor: pointer; }
  .bar button:disabled { opacity: .4; cursor: default; }
  .bar button.go { background: #1d6b3a; color: #fff; border-color: #1d6b3a; }
  .bar button.warn { color: #a3172b; }
  .hint { font-size: .9rem; color: #6b5d56; margin: 6px 0; }
  .msg { font-weight: 700; margin: 6px 0; min-height: 1.3em; }
  .msg.ok { color: #1d6b3a; } .msg.bad { color: #a3172b; }
  .tag { display: inline-block; font-size: .78rem; padding: 2px 8px; border-radius: 99px; background: #fff4d6; color: #7a5300; margin-left: 6px; }
</style></head><body><main>
<nav class="who"><a href="./">← Admin home</a><a href="/rounds/map/">All-rounds map</a></nav>
<h1>🗺️ Edit routes</h1>
<div class="card">
  <div class="bar">
    <select id="pick" aria-label="Round"></select>
    <span id="state"></span>
  </div>
  <div id="emap" role="region" aria-label="Route editor map"></div>
  <p class="msg" id="msg" aria-live="polite"></p>
  <div class="bar">
    <button type="button" id="b-del" disabled>🗑️ Delete point</button>
    <button type="button" id="b-start" disabled class="warn">✂️ Delete before</button>
    <button type="button" id="b-end" disabled class="warn">✂️ Delete after</button>
    <button type="button" id="b-between" disabled class="warn">✂️ Delete section</button>
    <button type="button" id="b-roads" disabled>🛣️ Follow the roads</button>
    <button type="button" id="b-fixall">🛣️ Fix straight bits</button>
  </div>
  <div class="bar">
    <button type="button" id="b-undo" disabled>↩️ Undo</button>
    <button type="button" id="b-save" class="go" disabled>💾 Save</button>
    <button type="button" id="b-reset" class="warn">Reset to original</button>
  </div>
  <p class="hint"><b>How:</b> drag a dot to move it · tap the red line to add a dot · tap a dot to select it (it turns yellow), then
    <b>Delete point</b>, or <b>Delete before / after</b> to trim the start or end. Select <b>two</b> dots for <b>Delete section</b> (removes
    everything between them) or <b>Follow the roads</b> (redraws that bit along the streets). <b>Fix straight bits</b> does that for every long straight jump at once. Tap the map to clear the selection.
    After saving, a past round's journey picture, page, the all-rounds map and the season report update within about 10 minutes;
    for a round still to come <b>(planned route)</b>, the drivers' sat nav and the dashed line on the all-rounds map update
    (not during a round: then just after 8:45pm). The original is always kept.</p>
</div>
<nav class="who" style="margin-top:16px"><a href="./">← Admin home</a></nav>
</main>
<script>
(() => {
  const CSRF = <?= json_encode($_SESSION['csrf']) ?>, EDITS = <?= json_encode($edits, JSON_UNESCAPED_SLASHES) ?>;
  const $ = (id) => document.getElementById(id);
  const base = "https://cdnjs.cloudflare.com/ajax/libs/maplibre-gl/5.24.2/";
  const load = (tag, attrs) => new Promise((ok, bad) => { const e = Object.assign(document.createElement(tag), attrs, { crossOrigin: "anonymous", onload: ok, onerror: bad }); document.head.append(e); });
  const M = (a, b) => { const x = (b[0] - a[0]) * Math.PI / 180 * Math.cos((a[1] + b[1]) * Math.PI / 360), y = (b[1] - a[1]) * Math.PI / 180; return 6371000 * Math.hypot(x, y); };
  const miles = (l) => l.reduce((s, p, i) => (i ? s + M(l[i - 1], p) : 0), 0) / 1609.34;
  const nice = (d) => new Date(d + "T12:00:00").toLocaleDateString("en-GB", { weekday: "short", day: "numeric", month: "short" });
  // fewer dots to drag: drop points that sit within 8 m of a straight line (Douglas-Peucker)
  function simplify(pts, tol = 8) {
    if (pts.length < 3) return pts.slice();
    const keep = new Uint8Array(pts.length); keep[0] = keep[pts.length - 1] = 1;
    const st = [[0, pts.length - 1]];
    const off = (p, a, b) => { const kx = Math.cos(a[1] * Math.PI / 180) * 111320, ky = 110540;
      const ax = 0, ay = 0, bx = (b[0] - a[0]) * kx, by = (b[1] - a[1]) * ky, px = (p[0] - a[0]) * kx, py = (p[1] - a[1]) * ky;
      const L = bx * bx + by * by, t = L ? Math.max(0, Math.min(1, (px * bx + py * by) / L)) : 0; return Math.hypot(px - t * bx, py - t * by); };
    while (st.length) { const [i, j] = st.pop(); let m = -1, md = 0;
      for (let k = i + 1; k < j; k++) { const d = off(pts[k], pts[i], pts[j]); if (d > md) { md = d; m = k; } }
      if (md > tol) { keep[m] = 1; st.push([i, m], [m, j]); } }
    return pts.filter((_, i) => keep[i]);
  }
  let R = [], cur = null, line = [], orig = [], undo = [], sel = [], map, dirty = false, drag = -1;
  const msg = (t, ok = true) => { $("msg").textContent = t; $("msg").className = "msg " + (ok ? "ok" : "bad"); };
  function buttons() {
    const one = sel.length === 1, two = sel.length === 2;
    $("b-del").disabled = !one || line.length <= 2; $("b-start").disabled = !one || sel[0] === 0; $("b-end").disabled = !one || sel[0] === line.length - 1;
    $("b-between").disabled = !two || Math.abs(sel[0] - sel[1]) < 2; $("b-roads").disabled = !two;
    $("b-undo").disabled = !undo.length; $("b-save").disabled = !dirty;
    $("state").innerHTML = cur ? `${miles(line).toFixed(1)} miles · ${line.length} dots` + (sel.length ? ` · <b>${sel.length} selected</b>` : "") + (EDITS[cur.date] && !EDITS[cur.date].reset ? ' <span class="tag">edited</span>' : "") + (dirty ? ' <span class="tag">not saved</span>' : "") : "";
  }
  function draw() {
    if (!map || !map.getSource("line")) return;
    map.getSource("line").setData({ type: "Feature", geometry: { type: "LineString", coordinates: line } });
    map.getSource("verts").setData({ type: "FeatureCollection", features: line.map((p, i) => ({ type: "Feature", properties: { i, s: sel.includes(i) ? 1 : 0, end: i === 0 ? 1 : i === line.length - 1 ? 2 : 0 }, geometry: { type: "Point", coordinates: p } })) });
    buttons();
  }
  const change = () => { undo.push(JSON.stringify(line)); if (undo.length > 50) undo.shift(); dirty = true; };
  function choose(i) {
    if (dirty && !confirm("You have changes that aren't saved. Switch round anyway?")) { $("pick").value = R.indexOf(cur); return; }
    cur = R[i]; const e = EDITS[cur.date];
    orig = cur.line; line = simplify(e && !e.reset && e.line ? e.line : cur.line); undo = []; sel = []; dirty = false; msg("");
    const b = new maplibregl.LngLatBounds(); line.forEach((p) => b.extend(p)); map.fitBounds(b, { padding: 40, duration: 0 });
    draw();
  }
  async function post(data) {
    const r = await fetch(location.pathname, { method: "POST", body: new URLSearchParams({ csrf: CSRF, date: cur.date, ...data }) });
    const j = await r.json().catch(() => ({})); if (!r.ok || !j.ok) throw new Error(j.message || "Saving failed. Please try again.");
    return j;
  }
  $("b-del").onclick = () => { change(); line.splice(sel[0], 1); sel = []; draw(); };
  $("b-start").onclick = () => { if (!confirm("Delete everything before this dot?")) return; change(); line = line.slice(sel[0]); sel = []; draw(); };
  $("b-end").onclick = () => { if (!confirm("Delete everything after this dot?")) return; change(); line = line.slice(0, sel[0] + 1); sel = []; draw(); };
  $("b-between").onclick = () => { const [a, b] = [...sel].sort((x, y) => x - y); change(); line.splice(a + 1, b - a - 1); sel = [a, a + 1]; draw(); };
  $("b-roads").onclick = async () => {
    const [a, b] = [...sel].sort((x, y) => x - y), A = line[a], B = line[b];
    msg("Finding the roads…");
    try {
      const mid = await roadsBetween(A, B); change();
      line.splice(a + 1, b - a - 1, ...mid); sel = []; msg(`Followed the roads (${mid.length + 2} dots). Check it, then Save.`); draw();
    } catch (_) { msg("Couldn't get the roads just now. Try again, or move the dots by hand.", false); }
  };
  // follow the roads for every straight jump longer than 80 m, one at a time (gentle on the free routing service)
  async function roadsBetween(A, B) {
    const r = await fetch(`https://routing.openstreetmap.de/routed-foot/route/v1/foot/${A[0]},${A[1]};${B[0]},${B[1]}?overview=full&geometries=geojson`);
    const j = await r.json(); const path = j.routes && j.routes[0] && j.routes[0].geometry.coordinates;
    if (!path || path.length < 2) throw new Error("no route");
    return simplify(path.map((p) => [Math.round(p[0] * 1e6) / 1e6, Math.round(p[1] * 1e6) / 1e6]), 2).slice(1, -1);
  }
  $("b-fixall").onclick = async () => {
    const gaps = []; for (let k = 1; k < line.length; k++) if (M(line[k - 1], line[k]) > 80) gaps.push(k);
    if (!gaps.length) { msg("No long straight bits to fix."); return; }
    $("b-fixall").disabled = true; change(); let done = 0, failed = 0;
    for (const k of gaps.reverse()) { // from the end, so earlier positions don't move
      msg(`Following the roads… ${done + failed + 1} of ${gaps.length}`);
      try { line.splice(k, 0, ...(await roadsBetween(line[k - 1], line[k]))); done++; } catch (_) { failed++; }
      draw(); await new Promise((r) => setTimeout(r, 250));
    }
    sel = []; draw(); $("b-fixall").disabled = false;
    msg(`Fixed ${done} straight bit${done === 1 ? "" : "s"}${failed ? `, ${failed} couldn't be fixed (move those dots by hand)` : ""}. Check it, then Save.`, !failed);
  };
  $("b-undo").onclick = () => { if (!undo.length) return; line = JSON.parse(undo.pop()); sel = []; dirty = true; draw(); };
  $("b-save").onclick = async () => {
    try { $("b-save").disabled = true; const j = await post({ action: "save", line: JSON.stringify(line) });
      EDITS[cur.date] = { date: cur.date, line: line.slice(), saved_at: j.saved_at }; dirty = false; undo = [];
      msg(cur.done ? "Saved. The journey picture, round page and maps update within about 10 minutes." : "Saved. The drivers' sat nav and the dashed line on the all-rounds map update within about 10 minutes."); draw();
    } catch (e) { msg(e.message, false); buttons(); }
  };
  $("b-reset").onclick = async () => {
    if (!confirm("Put this round back to its original route? Your edits to it will be removed.")) return;
    try { await post({ action: "reset" }); EDITS[cur.date] = { date: cur.date, reset: true }; // planned: back to the Google map route
      line = simplify(orig); undo = []; sel = []; dirty = false; msg("Back to the original. The website updates within about 10 minutes."); draw();
    } catch (e) { msg(e.message, false); }
  };
  window.addEventListener("beforeunload", (e) => { if (dirty) { e.preventDefault(); e.returnValue = ""; } });
  Promise.all([
    load("link", { rel: "stylesheet", href: base + "maplibre-gl.min.css", integrity: "sha384-uTttxo/aOKbdE5RlD/SPzSDoDmNvGlUYPjONi2MN/b7c9HPSvW07OIuyP7uL6jxK" }),
    load("script", { src: base + "maplibre-gl.min.js", integrity: "sha384-wKwaXzAgxjs73Rmz8mQmiFKDr6rj3hwvB/ipG9tAVnjJy1Z5F2iNiH1J1czmn0qr" }),
    fetch("/rounds/all-routes.json?_=" + Date.now(), { cache: "no-store" }).then((r) => r.json()),
  ]).then(([, , all]) => {
    R = all; // past rounds (their journey) and rounds still to come (their planned route: sat nav + dashed line)
    R.forEach((r, i) => $("pick").append(new Option(`${nice(r.date)} · ${r.area}${r.done ? "" : " (planned route)"}`, i)));
    map = new maplibregl.Map({ container: "emap", center: R[0].line[0], zoom: 15, attributionControl: { compact: true }, dragRotate: false, pitchWithRotate: false, touchPitch: false,
      style: { version: 8, sources: { osm: { type: "raster", tiles: ["https://tile.openstreetmap.org/{z}/{x}/{y}.png"], tileSize: 256, maxzoom: 19, attribution: "© OpenStreetMap contributors" } },
               layers: [{ id: "osm", type: "raster", source: "osm" }] } });
    map.touchZoomRotate.disableRotation();
    map.addControl(new maplibregl.NavigationControl({ showCompass: false }));
    map.on("load", () => {
      const empty = { type: "FeatureCollection", features: [] };
      map.addSource("line", { type: "geojson", data: { type: "Feature", geometry: { type: "LineString", coordinates: [] } } });
      map.addSource("verts", { type: "geojson", data: empty });
      map.addLayer({ id: "line-hit", type: "line", source: "line", paint: { "line-color": "#000", "line-width": 18, "line-opacity": 0 } });
      map.addLayer({ id: "line", type: "line", source: "line", layout: { "line-join": "round", "line-cap": "round" }, paint: { "line-color": "#b3121f", "line-width": 4 } });
      map.addLayer({ id: "verts", type: "circle", source: "verts", paint: {
        "circle-radius": ["case", ["==", ["get", "s"], 1], 9, ["!=", ["get", "end"], 0], 8, 5],
        "circle-color": ["case", ["==", ["get", "s"], 1], "#f2c14e", ["==", ["get", "end"], 1], "#1fa34f", ["==", ["get", "end"], 2], "#111", "#ffffff"],
        "circle-stroke-color": "#b3121f", "circle-stroke-width": 2 } });
      map.addLayer({ id: "verts-hit", type: "circle", source: "verts", paint: { "circle-radius": 16, "circle-opacity": 0 } });
      // drag a dot (mouse or finger)
      let lastTap = { i: -1, t: 0 }, dragFrom = null;
      const startDrag = (e) => { if (e.points && e.points.length > 1) return; e.preventDefault();
        if (e.type === "touchstart" && e.originalEvent.cancelable) e.originalEvent.preventDefault(); // no copied mouse events after a tap
        drag = e.features[0].properties.i; dragFrom = e.point; map.getCanvas().style.cursor = "grabbing"; };
      const move = (e) => { if (drag < 0) return;
        if (!map._moved) { // a finger wobbles a little during a tap: only a move of 8+ pixels is a drag
          if (dragFrom && Math.hypot(e.point.x - dragFrom.x, e.point.y - dragFrom.y) < 8) return;
          change(); map._moved = true; }
        line[drag] = [e.lngLat.lng, e.lngLat.lat]; draw(); };
      const end = () => { if (drag < 0) return; const i = drag, moved = map._moved; drag = -1; map._moved = false; map.getCanvas().style.cursor = "";
        if (!moved) {
          if (lastTap.i === i && Date.now() - lastTap.t < 700) return; // the same tap again (phones send touch + mouse): count it once
          lastTap = { i, t: Date.now() };
          sel = sel.includes(i) ? sel.filter((k) => k !== i) : [...sel, i].slice(-2); draw();
        } };
      map.on("mousedown", "verts-hit", startDrag); map.on("touchstart", "verts-hit", startDrag);
      map.on("mousemove", move); map.on("touchmove", move); map.on("mouseup", end); map.on("touchend", end);
      map.on("mouseenter", "verts-hit", () => (map.getCanvas().style.cursor = "grab")); map.on("mouseleave", "verts-hit", () => (map.getCanvas().style.cursor = ""));
      // tap the line (not a dot): add a dot there; tap the empty map: clear the selection
      map.on("click", (e) => {
        if (map.queryRenderedFeatures(e.point, { layers: ["verts-hit"] }).length) return;
        if (!map.queryRenderedFeatures(e.point, { layers: ["line-hit"] }).length) { if (sel.length) { sel = []; draw(); } return; }
        const p = [e.lngLat.lng, e.lngLat.lat]; let best = 1, bd = Infinity;
        for (let k = 1; k < line.length; k++) { const a = line[k - 1], b = line[k]; const d = M(a, p) + M(p, b) - M(a, b); if (d < bd) { bd = d; best = k; } }
        change(); line.splice(best, 0, p); sel = [best]; draw();
      });
      choose(0);
    });
    $("pick").onchange = (e) => choose(Number(e.target.value));
  }).catch(() => msg("The editor couldn't load. Check the connection and reload.", false));
})();
</script>
</body></html>
