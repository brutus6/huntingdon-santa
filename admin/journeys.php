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
  .bar button.on { background: #e3f6e9; border-color: #2bb35a; color: #145a2d; }
  .bar button.warn { color: #a3172b; }
  .hint { font-size: .9rem; color: #6b5d56; margin: 6px 0; }
  .msg { font-weight: 700; margin: 6px 0; min-height: 1.3em; }
  .msg.ok { color: #1d6b3a; } .msg.bad { color: #a3172b; }
  .wpn { pointer-events: none; font: 700 11px/1 system-ui, sans-serif; color: #fff; background: #7d0b15; border-radius: 99px; padding: 2px 5px;
         box-shadow: 0 1px 3px rgba(0,0,0,.35); white-space: nowrap; }
  .wpn.s { background: #f2c14e; color: #3a2500; }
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
    <button type="button" id="snap" class="on" aria-pressed="true">🧲 Snap to roads: On</button>
    <button type="button" id="b-tidy">🧹 Tidy waypoints</button>
  </div>
  <div class="bar">
    <button type="button" id="b-del" disabled>🗑️ Delete dot</button>
    <button type="button" id="b-start" disabled class="warn">✂️ Delete before</button>
    <button type="button" id="b-end" disabled class="warn">✂️ Delete after</button>
    <button type="button" id="b-between" disabled class="warn">✂️ Delete between</button>
    <button type="button" id="b-roads" disabled>🛣️ Re-route between 2 dots</button>
    <button type="button" id="b-fixall">🛣️ Fix straight bits</button>
  </div>
  <div class="bar">
    <button type="button" id="b-undo" disabled>↩️ Undo</button>
    <button type="button" id="b-save" class="go" disabled>💾 Save</button>
    <button type="button" id="b-reset" class="warn">Reset to original</button>
  </div>
  <p class="hint"><b>How:</b> the dots are waypoints. <b>Drag a dot</b> and, with <b>Snap to roads</b> on, the route on both sides of it follows the
    streets. <b>Tap the red line</b> to add a dot. <b>Tap a dot</b> to select it (yellow): <b>Delete dot</b> joins its neighbours along the roads;
    <b>Delete before / after</b> trims the start or end. Select <b>two</b> dots: <b>Delete between</b> removes everything between them and joins
    them along the roads; <b>Re-route between 2 dots</b> redraws a wrong stretch along the most direct streets. <b>Fix straight bits</b> makes
    every long straight jump follow the roads. Bits you don't touch stay exactly as they were. Turn <b>Snap to roads</b> off for an off-road bit
    (a car park, a green). <b>Tidy waypoints</b> removes dots that aren't needed (on straight bits or bunched up) without changing the route. Tap the map to clear the selection. Zoom in to see the dots numbered.<br>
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
  const len = (l) => l.reduce((s, p, i) => (i ? s + M(l[i - 1], p) : 0), 0);
  const nice = (d) => new Date(d + "T12:00:00").toLocaleDateString("en-GB", { weekday: "short", day: "numeric", month: "short" });
  const same = (a, b) => a && b && a[0] === b[0] && a[1] === b[1];
  // which points to keep as waypoints: Douglas-Peucker indices (a waypoint where the route turns by more than tol metres)
  function keepIdx(pts, tol) {
    if (pts.length < 3) return pts.map((_, i) => i);
    const keep = new Uint8Array(pts.length); keep[0] = keep[pts.length - 1] = 1;
    const st = [[0, pts.length - 1]];
    const off = (p, a, b) => { const kx = Math.cos(a[1] * Math.PI / 180) * 111320, ky = 110540;
      const bx = (b[0] - a[0]) * kx, by = (b[1] - a[1]) * ky, px = (p[0] - a[0]) * kx, py = (p[1] - a[1]) * ky;
      const L = bx * bx + by * by, t = L ? Math.max(0, Math.min(1, (px * bx + py * by) / L)) : 0; return Math.hypot(px - t * bx, py - t * by); };
    while (st.length) { const [i, j] = st.pop(); let m = -1, md = 0;
      for (let k = i + 1; k < j; k++) { const d = off(pts[k], pts[i], pts[j]); if (d > md) { md = d; m = k; } }
      if (md > tol) { keep[m] = 1; st.push([i, m], [m, j]); } }
    return pts.map((_, i) => i).filter((i) => keep[i]);
  }
  // the route: waypoints (dots) and, between each pair, the exact path (segs[i] runs from wps[i] to wps[i+1])
  let R = [], cur = null, wps = [], segs = [], undo = [], sel = [], map, dirty = false, drag = -1, pending = 0;
  const flat = () => { const out = wps.length ? [wps[0]] : []; segs.forEach((s) => out.push(...s.slice(1))); return out; };
  function setRoute(line) { // waypoints every turn of ~20 m; the path between them stays exactly as it was
    const idx = keepIdx(line, 20);
    wps = idx.map((i) => line[i]); segs = idx.slice(1).map((j, k) => line.slice(idx[k], j + 1));
  }
  const msg = (t, ok = true) => { $("msg").textContent = t; $("msg").className = "msg " + (ok ? "ok" : "bad"); };
  function buttons() {
    const one = sel.length === 1, two = sel.length === 2, [a, b] = [...sel].sort((x, y) => x - y);
    $("b-del").disabled = !one || wps.length <= 2; $("b-start").disabled = !one || sel[0] === 0; $("b-end").disabled = !one || sel[0] === wps.length - 1;
    $("b-between").disabled = !two || b - a < 2; $("b-roads").disabled = !two;
    $("b-undo").disabled = !undo.length; $("b-save").disabled = !dirty || pending > 0;
    $("state").innerHTML = cur ? `${(len(flat()) / 1609.34).toFixed(1)} miles · ${wps.length} dots` + (sel.length ? ` · <b>${sel.length} selected</b>` : "")
      + (EDITS[cur.date] && !EDITS[cur.date].reset ? ' <span class="tag">edited</span>' : "") + (dirty ? ' <span class="tag">not saved</span>' : "")
      + (pending ? ' <span class="tag">following the roads…</span>' : "") : "";
  }
  // waypoint numbers, only when zoomed in to street level (zoom 16+) and only for dots on screen
  let labels = [];
  function drawLabels() {
    labels.forEach((m) => m.remove()); labels = [];
    if (!map || map.getZoom() < 16 || drag >= 0) return;
    const b = map.getBounds();
    wps.forEach((p, i) => {
      if (!b.contains(p) || labels.length > 250) return;
      const el = document.createElement("div"); el.className = "wpn" + (sel.includes(i) ? " s" : ""); el.textContent = i + 1;
      labels.push(new maplibregl.Marker({ element: el, anchor: "bottom-left", offset: [6, -6] }).setLngLat(p).addTo(map));
    });
  }
  function draw() {
    if (!map || !map.getSource("line")) return;
    map.getSource("line").setData({ type: "Feature", geometry: { type: "LineString", coordinates: flat() } });
    map.getSource("verts").setData({ type: "FeatureCollection", features: wps.map((p, i) => ({ type: "Feature", properties: { i, s: sel.includes(i) ? 1 : 0, end: i === 0 ? 1 : i === wps.length - 1 ? 2 : 0 }, geometry: { type: "Point", coordinates: p } })) });
    drawLabels();
    buttons();
  }
  const change = () => { undo.push(JSON.stringify([wps, segs])); if (undo.length > 60) undo.shift(); dirty = true; };
  // follow the roads between waypoint i and i+1 (FOSSGIS OSRM, walking routes; only the two points are sent)
  async function roads(A, B) {
    const r = await fetch(`https://routing.openstreetmap.de/routed-foot/route/v1/foot/${A[0]},${A[1]};${B[0]},${B[1]}?overview=full&geometries=geojson`);
    const j = await r.json(); const path = j.routes && j.routes[0] && j.routes[0].geometry.coordinates;
    if (!path || path.length < 2) throw new Error("no route");
    return path.map((p) => [Math.round(p[0] * 1e6) / 1e6, Math.round(p[1] * 1e6) / 1e6]);
  }
  async function reroute(i, force) {
    if (i < 0 || i >= segs.length || (!force && !snapOn())) return;
    const A = wps[i], B = wps[i + 1];
    pending++; buttons();
    try {
      const p = await roads(A, B);
      const k = wps.findIndex((w, n) => same(w, A) && same(wps[n + 1], B)); // still the same pair? (it may have moved meanwhile)
      if (k >= 0) { segs[k] = [A, ...p.slice(1, -1), B]; }
    } catch (_) { msg("Couldn't follow the roads for one bit (it stays straight). Try again, or move the dots by hand.", false); }
    pending--; draw();
  }
  function choose(i) {
    if (dirty && !confirm("You have changes that aren't saved. Switch round anyway?")) { $("pick").value = R.indexOf(cur); return; }
    cur = R[i]; const e = EDITS[cur.date];
    setRoute(e && !e.reset && e.line ? e.line : cur.line); undo = []; sel = []; dirty = false; msg("");
    const b = new maplibregl.LngLatBounds(); flat().forEach((p) => b.extend(p)); map.fitBounds(b, { padding: 40, duration: 0 });
    draw();
  }
  async function post(data) {
    const r = await fetch(location.pathname, { method: "POST", body: new URLSearchParams({ csrf: CSRF, date: cur.date, ...data }) });
    const j = await r.json().catch(() => ({})); if (!r.ok || !j.ok) throw new Error(j.message || "Saving failed. Please try again.");
    return j;
  }
  const pair = () => [...sel].sort((x, y) => x - y);
  const snapOn = () => $("snap").getAttribute("aria-pressed") === "true";
  $("snap").onclick = () => { const on = !snapOn(); $("snap").setAttribute("aria-pressed", String(on)); $("snap").classList.toggle("on", on);
    $("snap").textContent = `🧲 Snap to roads: ${on ? "On" : "Off"}`;
    msg(on ? "Snap to roads is on: edits follow the streets." : "Snap to roads is off: edits join with straight lines (for an off-road bit)."); };
  // fewer, better-spaced dots; the route itself stays exactly the same (the path between dots is kept)
  $("b-tidy").onclick = () => {
    const line = flat(), before = wps.length;
    let idx = keepIdx(line, 35);                                   // a dot only where the route really turns
    idx = idx.filter((k, n) => n === 0 || n === idx.length - 1 || M(line[idx[n - 1]], line[k]) > 25); // and not bunched up
    if (idx.length >= before) { msg("Already tidy: no dots to remove."); return; }
    change(); wps = idx.map((k) => line[k]); segs = idx.slice(1).map((j, k) => line.slice(idx[k], j + 1)); sel = [];
    msg(`Tidied: ${before} → ${wps.length} dots. The route is exactly the same.`); draw();
  };
  $("b-del").onclick = () => { const k = sel[0]; change();
    if (k === 0) { wps.shift(); segs.shift(); } else if (k === wps.length - 1) { wps.pop(); segs.pop(); }
    else { wps.splice(k, 1); segs.splice(k - 1, 2, [wps[k - 1], wps[k]]); reroute(k - 1); }
    sel = []; draw(); };
  $("b-start").onclick = () => { if (!confirm("Delete everything before this dot?")) return; change(); const k = sel[0]; wps = wps.slice(k); segs = segs.slice(k); sel = []; draw(); };
  $("b-end").onclick = () => { if (!confirm("Delete everything after this dot?")) return; change(); const k = sel[0]; wps = wps.slice(0, k + 1); segs = segs.slice(0, k); sel = []; draw(); };
  $("b-between").onclick = () => { const [a, b] = pair(); change(); wps.splice(a + 1, b - a - 1); segs.splice(a, b - a, [wps[a], wps[a + 1]]); sel = [a, a + 1]; draw(); reroute(a); };
  $("b-roads").onclick = () => { const [a, b] = pair(); change(); wps.splice(a + 1, b - a - 1); segs.splice(a, b - a, [wps[a], wps[a + 1]]); sel = []; draw(); reroute(a, true); };
  $("b-fixall").onclick = async () => {
    const todo = segs.map((s, i) => (s.length === 2 && M(s[0], s[1]) > 80 ? i : -1)).filter((i) => i >= 0);
    if (!todo.length) { msg("No long straight bits to fix."); return; }
    change(); msg(`Following the roads for ${todo.length} straight bit${todo.length === 1 ? "" : "s"}…`);
    for (const i of todo) { await reroute(i, true); await new Promise((r) => setTimeout(r, 200)); }
    msg("Done. Check it, then Save.");
  };
  $("b-undo").onclick = () => { if (!undo.length) return; [wps, segs] = JSON.parse(undo.pop()); sel = []; dirty = true; draw(); };
  $("b-save").onclick = async () => {
    try { $("b-save").disabled = true; const line = flat(); const j = await post({ action: "save", line: JSON.stringify(line) });
      EDITS[cur.date] = { date: cur.date, line, saved_at: j.saved_at }; dirty = false; undo = [];
      msg(cur.done ? "Saved. The journey picture, round page and maps update within about 10 minutes." : "Saved. The drivers' sat nav and the dashed line on the all-rounds map update within about 10 minutes."); draw();
    } catch (e) { msg(e.message, false); buttons(); }
  };
  $("b-reset").onclick = async () => {
    if (!confirm("Put this round back to its original route? Your edits to it will be removed.")) return;
    try { await post({ action: "reset" }); EDITS[cur.date] = { date: cur.date, reset: true };
      setRoute(cur.line); undo = []; sel = []; dirty = false; msg("Back to the original. The website updates within about 10 minutes."); draw();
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
        "circle-radius": ["case", ["==", ["get", "s"], 1], 10, ["!=", ["get", "end"], 0], 8, 6],
        "circle-color": ["case", ["==", ["get", "s"], 1], "#f2c14e", ["==", ["get", "end"], 1], "#1fa34f", ["==", ["get", "end"], 2], "#111", "#ffffff"],
        "circle-stroke-color": "#b3121f", "circle-stroke-width": 2 } });
      map.on("moveend", drawLabels);
      map.addLayer({ id: "verts-hit", type: "circle", source: "verts", paint: { "circle-radius": 18, "circle-opacity": 0 } });
      // drag a dot (mouse or finger); a tap (moved under 8 px) selects it, once (phones also send copied mouse events)
      let lastTap = { i: -1, t: 0 }, from = null, moved = false;
      const startDrag = (e) => { if (e.points && e.points.length > 1) return; e.preventDefault();
        if (e.type === "touchstart" && e.originalEvent.cancelable) e.originalEvent.preventDefault();
        drag = e.features[0].properties.i; from = e.point; moved = false; map.getCanvas().style.cursor = "grabbing"; };
      const move = (e) => { if (drag < 0) return;
        if (!moved) { if (Math.hypot(e.point.x - from.x, e.point.y - from.y) < 8) return; change(); moved = true; }
        const p = [e.lngLat.lng, e.lngLat.lat]; wps[drag] = p;
        if (drag > 0) segs[drag - 1] = [wps[drag - 1], p];               // straight while dragging, roads when let go
        if (drag < segs.length) segs[drag] = [p, wps[drag + 1]];
        draw(); };
      const end = () => { if (drag < 0) return; const i = drag; drag = -1; map.getCanvas().style.cursor = "";
        if (moved) { moved = false; reroute(i - 1); reroute(i); return; }
        if (lastTap.i === i && Date.now() - lastTap.t < 700) return;
        lastTap = { i, t: Date.now() };
        sel = sel.includes(i) ? sel.filter((k) => k !== i) : [...sel, i].slice(-2); draw(); };
      map.on("mousedown", "verts-hit", startDrag); map.on("touchstart", "verts-hit", startDrag);
      map.on("mousemove", move); map.on("touchmove", move); map.on("mouseup", end); map.on("touchend", end);
      map.on("mouseenter", "verts-hit", () => (map.getCanvas().style.cursor = "grab")); map.on("mouseleave", "verts-hit", () => (map.getCanvas().style.cursor = ""));
      // tap the line (not a dot): add a dot there, keeping the path either side; tap the empty map: clear the selection
      map.on("click", (e) => {
        if (map.queryRenderedFeatures(e.point, { layers: ["verts-hit"] }).length) return;
        if (!map.queryRenderedFeatures(e.point, { layers: ["line-hit"] }).length) { if (sel.length) { sel = []; draw(); } return; }
        const p = [e.lngLat.lng, e.lngLat.lat]; let bi = 0, bj = 1, bd = Infinity;
        segs.forEach((s, i) => { for (let j = 1; j < s.length; j++) { const d = M(s[j - 1], p) + M(p, s[j]) - M(s[j - 1], s[j]); if (d < bd) { bd = d; bi = i; bj = j; } } });
        change(); const s = segs[bi];
        segs.splice(bi, 1, [...s.slice(0, bj), p], [p, ...s.slice(bj)]); wps.splice(bi + 1, 0, p); sel = [bi + 1]; draw();
      });
      choose(0);
    });
    $("pick").onchange = (e) => choose(Number(e.target.value));
  }).catch(() => msg("The editor couldn't load. Check the connection and reload.", false));
})();
</script>
</body></html>
