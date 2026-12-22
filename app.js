(function () {
  "use strict";
  const S = window.SANTA;
  const $ = (id) => document.getElementById(id);
  // Cookie-free visitor counter: adds one to today's tally for an event (see /api/count.php)
  const track = (e) => { try { const b = new URLSearchParams({ e }); if (navigator.sendBeacon) navigator.sendBeacon("/api/count.php", b); else fetch("/api/count.php", { method: "POST", body: b, keepalive: true }).catch(() => {}); } catch (_) {} };

  // ---- dates (all local time). ?date=2026-12-06 previews any day. ----
  const params = new URLSearchParams(location.search);
  const toDate = (iso) => { const [y, m, d] = iso.split("-").map(Number); return new Date(y, m - 1, d); };
  const isoOf = (dt) => `${dt.getFullYear()}-${String(dt.getMonth() + 1).padStart(2, "0")}-${String(dt.getDate()).padStart(2, "0")}`;
  const override = params.get("date");
  // ?date=2026-12-01 (and optionally &time=18:25) previews any moment; the preview clock stands still
  const overrideTime = /^\d{1,2}:\d{2}$/.test(params.get("time") || "") ? params.get("time").split(":").map(Number) : [12, 0];
  const now = () => (override ? new Date(toDate(override).getTime() + (overrideTime[0] * 60 + overrideTime[1]) * 60e3) : new Date());
  const todayIso = () => isoOf(now());
  const sleepsUntil = (iso) => Math.round((toDate(iso) - toDate(todayIso())) / 864e5);
  const longDate = (iso) => toDate(iso).toLocaleDateString("en-GB", { weekday: "long", day: "numeric", month: "long" });
  const plural = (n, w) => `${n} ${w}${n === 1 ? "" : "s"}`;
  // Setting-off time for a round: its own start, or the usual weekday / weekend time
  const timesOf = (r) => { const day = toDate(r.date).getDay(); return (day === 0 || day === 6) ? S.startTimes.weekend : S.startTimes.weekday; };
  const startOf = (r) => (r.special ? null : r.start || timesOf(r).time);
  const atMs = (r, hhmm) => { const [h, m] = hhmm.split(":").map(Number); const d = toDate(r.date); d.setHours(h, m, 0, 0); return d.getTime(); };
  // Live map window: 10 minutes before the start until 8:35pm (trackerClosesAt), round nights only
  const mapOpensMs = (r) => atMs(r, startOf(r)) - (S.trackerOpensMinutesBefore || 0) * 60e3;
  // finishedOn: the round was closed early tonight (Tom, 20 Dec): the map counts as closed from then on, for everyone
  let finishedOn = "";
  const mapClosesMs = (r) => (r && finishedOn && finishedOn === r.date ? 0 : atMs(r, S.trackerClosesAt || "20:35"));
  const mapOpenNow = (r) => !!r && !r.special && now().getTime() >= mapOpensMs(r) && now().getTime() < mapClosesMs(r);
  const clockAt = (ms) => { const d = new Date(ms); return clock(`${d.getHours()}:${d.getMinutes()}`); };
  const countdownMs = (r) => atMs(r, r.start || timesOf(r).countdown || timesOf(r).time); // when the countdown hits zero
  const fromText = (r) => clock(startOf(r)); // "6:30pm"
  const shortDate = (iso) => toDate(iso).toLocaleDateString("en-GB", { weekday: "short", day: "numeric", month: "short" }).replace(",", "");
  const clock = (hhmm) => { const [h, m] = hhmm.split(":").map(Number); return `${h % 12 || 12}${m ? ":" + String(m).padStart(2, "0") : ""}${h < 12 ? "am" : "pm"}`; };

  const rounds = S.rounds.slice().sort((a, b) => a.date.localeCompare(b.date));
  // Planned roads per round (rough plan, saved in Admin → Route planner). Loaded below; empty until then.
  let ROUTES = {}, DONE = {}; // DONE: tonight's roads already done {area: {roads: {road: "HH:MM"}, now}}
  const roadsFor = (area) => (ROUTES[area] && ROUTES[area].roads) || [];
  // "Barn Cl" / "barn close" / "Barn Close," all match
  const ROAD_WORDS = { rd: "road", st: "street", cl: "close", ave: "avenue", av: "avenue", dr: "drive", ln: "lane", cres: "crescent", cr: "crescent",
    gdns: "gardens", gds: "gardens", ct: "court", pl: "place", sq: "square", grn: "green", gr: "grove", pk: "park", tce: "terrace", wy: "way" };
  // "St Margaret's Road" = "Saint Margarets Road"; "De-La-Haye" = "De La Haye"
  const normRoad = (n) => String(n || "").toLowerCase().replace(/['’]/g, "").replace(/[^a-z0-9 ]+/g, " ").trim().split(/\s+/)
    .map((w, i) => (i === 0 && w === "st" ? "saint" : ROAD_WORDS[w] || w)).join(" ");
  const baseArea = (a) => a.replace(/\s+\d+$/, "");
  // A road as written in a plan, ready to compare with a street name: "Kimbolton High Street", "Station Road, Tilbrook"
  // and "Church Lane (to the end)" become "high street", "station road", "church lane". A village name at the start
  // only goes if 2+ words are left, so "Huntingdon Road" stays as it is.
  const PLACE_WORDS = new Set(S.rounds.flatMap((r) => r.area.toLowerCase().split(/[^a-z]+/)).concat(["hemingford", "huntingdon"])
    .filter((w) => w.length >= 5 && !["meadows", "weald", "world", "around"].includes(w)));
  const planRoad = (x) => {
    const words = normRoad(String(x).replace(/\(.*?\)/g, " ").split(",")[0]).split(" ");
    while (words.length > 2 && PLACE_WORDS.has(words[0])) words.shift();
    return words.join(" ");
  };

  // ---- static bits ----
  document.querySelectorAll(".yr").forEach((e) => (e.textContent = S.year));
  $("wa-btn").href = S.whatsapp;
  $("fb-btn").href = S.facebook;
  $("site-link").href = S.website;
  $("cic").innerHTML = [].concat(S.cic).map((l) => l.replace(/[&<>]/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;" })[c])).join("<br>");
  const logo = $("logo");
  logo.onerror = () => { logo.hidden = true; $("logo-text").hidden = false; };

  $("donate-list").innerHTML = S.donate.map((d) =>
    `<a href="${d.url}" target="_blank" rel="noopener" data-ev="donate_${/paypal/i.test(d.url) ? "paypal" : /gofundme/i.test(d.url) ? "gofundme" : "bank"}"><span class="i">${d.icon}</span>
     <span><b>${d.label}</b><small>${d.note}</small></span></a>`).join("");

  // ---- hero: tonight / next / countdown ----
  // A round is "done" once its night has passed 8:35pm (when the live map closes); Christmas Eve lasts all day.
  const isDone = (r) => r.date < todayIso() || (r.date === todayIso() && !r.special && now().getTime() >= mapClosesMs(r));
  const lastRound = () => rounds.filter((r) => !r.special).slice(-1)[0];
  // The after-the-season home page: from S.seasonOverAt (7:30am the morning after the last round, with the Wrapped post), else once the last round is done
  const seasonOver = () => (S.seasonOverAt ? now().getTime() >= new Date(S.seasonOverAt).getTime() : isDone(lastRound()));

  function renderHero() {
    const t = todayIso(), first = rounds[0];
    const left = rounds.filter((r) => !isDone(r));      // rounds still to come (including tonight until 8:35pm)
    const eb = $("hero-eyebrow"), h = $("hero-title"), sub = $("hero-sub");
    const sleepsLine = (r) => { const n = sleepsUntil(r.date); return n === 1 ? "1 sleep to go!" : `${plural(n, "sleep")} to go!`; };
    $("countdown").hidden = true;
    const tonight = left[0] && left[0].date === t && !left[0].special ? left[0] : null;
    // Roads button for the round in this box: "Tonight's" only on the night itself
    const roadsFor1 = left[0] && !left[0].special ? left[0] : null;
    $("roads-btn").hidden = !roadsFor1;
    if (roadsFor1) {
      $("roads-btn").dataset.roads = roadsFor1.area;
      $("roads-btn").textContent = tonight ? "🗺️ Tonight's planned roads" : `🗺️ Planned roads: ${baseArea(roadsFor1.area)}`;
    }
    $("track-btn").classList.toggle("live", mapOpenNow(tonight)); // gentle pulse while the live map is open

    // After the last round (Tom, 21 Dec 2026): thank you, countdown to 1 December next year, Wrapped, then donate,
    // volunteer and photos. Everything else (tracker, street search, rounds list…) is hidden by html.season-over.
    if (seasonOver()) {
      if (!document.documentElement.classList.contains("season-over")) {
        document.documentElement.classList.add("season-over");
        const mem = $("memories"), foot = document.querySelector(".foot");
        if (mem && foot) foot.parentNode.insertBefore(mem, foot); // photos last, after donate and volunteer
      }
      const next = new Date(S.year + 1, 11, 1);
      eb.textContent = `Huntingdon Santa ${S.year}`;
      h.textContent = "Thank you, Huntingdon! 🎄";
      sub.textContent = `Santa has finished his rounds for ${S.year}.\nSee you next year!`;
      $("cd-label").textContent = `Countdown to 1 December ${next.getFullYear()}`;
      $("wr-year").textContent = S.year;
      $("countdown").hidden = false;
      tick(next.getTime());
      return;
    }
    document.documentElement.classList.remove("season-over");

    if (left[0] && left[0].special && left[0].date === t) {
      eb.textContent = "Christmas Eve";
      h.textContent = "Santa is flying all around the world tonight! 🌍";
      sub.textContent = "Off to bed early so he can visit.\nThank you for supporting Huntingdon Santa!";
    } else if (tonight) {
      const long = tonight.long ? " It's a long round tonight." : "";
      const counting = now().getTime() < countdownMs(tonight);
      // "Countdown to…" until Santa sets off on the first night, then just "Huntingdon Santa 2026" all season
      eb.textContent = tonight === first && counting ? `Countdown to Huntingdon Santa ${S.year}` : `Huntingdon Santa ${S.year}`;
      h.textContent = `Tonight's round: ${baseArea(tonight.area)}`;
      if (counting) { // not set off yet: count down to it
        sub.textContent = `Setting off at ${fromText(tonight)}.${long}\nTrack the sleigh live below.`;
        $("countdown").hidden = false;
        tick(countdownMs(tonight));
      } else {
        sub.textContent = `Santa's on his way!${long}\nListen out for the sleigh, and track it live below.`;
      }
    } else if (left.length) {
      const next = left[0];
      eb.textContent = t < first.date ? `Countdown to Huntingdon Santa ${S.year}` : `Huntingdon Santa ${S.year}`;
      if (next.special) {
        h.textContent = "Next: Christmas Eve, all around the world! 🌍";
        // countdown to midnight, the start of Christmas Day (Tom, 21 Dec 2026)
        sub.textContent = `${longDate(next.date)}. ${sleepsLine(next)}\nCountdown to Christmas Day:`;
        $("countdown").hidden = false;
        const xmas = toDate(next.date); xmas.setDate(xmas.getDate() + 1);
        tick(xmas.getTime());
      } else {
        h.textContent = `${next === first ? "First round" : next === lastRound() ? "Last round" : "Next round"}: ${baseArea(next.area)}`;
        sub.textContent = `${longDate(next.date)}, setting off at ${fromText(next)}.\n${sleepsLine(next)}`;
        $("countdown").hidden = false;
        tick(countdownMs(next));
      }
    } else {
      showOffSeason();
      eb.textContent = "Back at the North Pole";
      h.textContent = "Thank you, Huntingdon! 🎄";
      sub.textContent = `Santa has finished his rounds for ${S.year}.\nSee you next December!`;
    }
  }

  // Counts down to a round's setting-off time.
  let timer;
  function tick(target) {
    clearInterval(timer);
    const draw = () => {
      let s = Math.max(0, Math.floor((target - now().getTime()) / 1000));
      $("cd-sleeps").textContent = Math.floor(s / 86400);
      $("cd-hours").textContent = Math.floor((s % 86400) / 3600);
      $("cd-mins").textContent = Math.floor((s % 3600) / 60);
      $("cd-secs").textContent = s % 60;
      if (s === 0) { clearInterval(timer); renderAll(); }
    };
    draw();
    if (!override) timer = setInterval(draw, 1000);
  }

  // ---- schedule list ----
  // Pages for rounds that have happened (/rounds/…/, made by the NAS after each thank-you post)
  let ROUND_PAGES = [];
  const roundPage = (r) => (ROUND_PAGES.find((p) => p.date === r.date) || {}).url || "";
  fetch("/rounds/rounds.json", { cache: "no-store" }).then((x) => (x.ok ? x.json() : [])).then((j) => { ROUND_PAGES = Array.isArray(j) ? j : []; renderRounds(); }).catch(() => {});
  function renderRounds() {
    const t = todayIso(), mine = localStorage.getItem("santa-area"), alerted = alertArea(); // alerted = the round they get reminders for
    document.querySelectorAll(".yr").forEach((e) => (e.textContent = t > rounds[rounds.length - 1].date ? `${S.year} (all done, thank you!)` : S.year));
    $("round-list").innerHTML = rounds.map((r) => {
      const d = toDate(r.date);
      const cls = [isDone(r) ? "past" : "", r.date === t && !isDone(r) ? "today" : "", mine && baseArea(r.area) === mine ? "mine" : "", alerted && baseArea(r.area) === alerted ? "reminded" : ""].join(" ");
      return `<li class="${cls}">
        <span class="d"><span>${d.toLocaleDateString("en-GB", { weekday: "short" })}</span><b>${d.getDate()}</b><span>${d.toLocaleDateString("en-GB", { month: "short" })}</span></span>
        <span class="a">${baseArea(r.area)} ${r.long ? '<span class="badge">Long round</span>' : ""}${r.special ? "" : `<small class="when">from ${clock(startOf(r))}</small>`}${!r.special && !isDone(r) ? `<button type="button" class="roads-link" data-roads="${r.area}">🗺️ Roads (rough plan)</button>` : ""}${roundPage(r) ? `<a class="roads-link" href="${roundPage(r)}">📸 Santa's journey &amp; photos</a>` : ""}</span>
        ${r.special ? "" : `<button class="cal" data-date="${r.date}" title="Add to calendar" aria-label="Add ${baseArea(r.area)} to calendar">📅</button>`}
      </li>`;
    }).join("");
  }

  // ---- my area ----
  const areas = [...new Set(rounds.filter((r) => !r.special).map((r) => baseArea(r.area)))].sort();
  const pick = $("area-pick");
  areas.forEach((a) => pick.add(new Option(a, a)));
  pick.value = localStorage.getItem("santa-area") || "";
  pick.onchange = () => { track("area_pick"); localStorage.setItem("santa-area", pick.value); $("find-result").hidden = true; renderAll(); };

  // ---- "When is Santa near my street?": postcode, street or GPS -> closest round area ----
  const toRad = (x) => (x * Math.PI) / 180;
  const kmBetween = ([la1, lo1], [la2, lo2]) => {
    const a = Math.sin(toRad(la2 - la1) / 2) ** 2 + Math.cos(toRad(la1)) * Math.cos(toRad(la2)) * Math.sin(toRad(lo2 - lo1) / 2) ** 2;
    return 12742 * Math.asin(Math.sqrt(a));
  };
  const nearestAreas = (pt) => Object.entries(S.areaPoints)
    .map(([name, pts]) => ({ name, d: Math.min(...pts.map((p) => kmBetween(pt, p))) }))
    .sort((a, b) => a.d - b.d);
  const datesFor = (area) => rounds.filter((r) => baseArea(r.area) === area).map((r) => longDate(r.date)).join(" and ");
  const esc = (t) => String(t).replace(/[&<>"]/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" })[c]);

  // Round outlines and routes from the Google map (areas.js, made by update-areas.py)
  const M = window.SANTA_MAP || { outlines: {}, routes: {} };
  const roundsFor = (name) => rounds.filter((r) => !r.special && (r.area === name || baseArea(r.area) === name));
  const routeRound = (n) => (S.routeToRound || {})[n] || n; // map route name -> round name
  const outlineAreas = (n) => { const v = S.outlineToArea[n]; return Array.isArray(v) ? v : [v || n]; };
  // areas with a drawn outline or route don't use the rough area points
  const hasOutline = new Set([...Object.keys(M.outlines).flatMap(outlineAreas), ...Object.keys(M.routes).map((n) => baseArea(routeRound(n)))]);
  const routeDist = (pt, name) => Math.min(...M.routes[name].map((l) => metresToLine(pt, l)));
  // every drawn route that belongs to a round this year, nearest first
  const routesNear = (pt) => Object.keys(M.routes).map((n) => ({ name: routeRound(n), d: routeDist(pt, n) }))
    .filter((r) => roundsFor(r.name).length).sort((a, b) => a.d - b.d);
  function metresToLine(pt, line) { // flat-earth maths: plenty accurate over a few km
    const k = Math.cos(toRad(pt[0])), X = (p) => [toRad(p[1]) * k * 6371000, toRad(p[0]) * 6371000];
    const [px, py] = X(pt);
    let best = Infinity;
    for (let i = 1; i < line.length; i++) {
      const [ax, ay] = X(line[i - 1]), [bx, by] = X(line[i]);
      const dx = bx - ax, dy = by - ay, len = dx * dx + dy * dy;
      const t = len ? Math.max(0, Math.min(1, ((px - ax) * dx + (py - ay) * dy) / len)) : 0;
      best = Math.min(best, Math.hypot(px - (ax + t * dx), py - (ay + t * dy)));
    }
    return best;
  }
  const metresToOutline = (pt, poly) => (inside(pt, poly) ? 0 : metresToLine(pt, [...poly, poly[0]]));
  function inside([y, x], poly) {
    let c = false;
    for (let i = 0, j = poly.length - 1; i < poly.length; j = i++) {
      const [yi, xi] = poly[i], [yj, xj] = poly[j];
      if ((yi > y) !== (yj > y) && x < ((xj - xi) * (y - yi)) / (yj - yi) + xi) c = !c;
    }
    return c;
  }
  // Which round is nearest this point?
  //  1) a drawn route within routeMetres
  //  2) inside (or just outside) an outline: the drawn route of that area's round (for an outline shared by
  //     several rounds, the closest of their routes within sharedRouteMetres), else the area itself
  //  3) no outline: a drawn route within fallbackKm, else the rough area points
  function matchPoint(pt) {
    const routes = routesNear(pt);
    const asRoute = (r) => ({ how: "route", name: r.name, m: r.d, rounds: roundsFor(r.name) });
    if (routes[0] && routes[0].d <= S.routeMetres) return asRoute(routes[0]);
    let best = null;
    for (const [name, polys] of Object.entries(M.outlines)) {
      const d = Math.min(...polys.map((poly) => metresToOutline(pt, poly)));
      if (d <= S.outlineMetres && (!best || d < best.d)) best = { name, d };
    }
    if (best) {
      const areas = outlineAreas(best.name);
      const own = routes.filter((r) => areas.includes(baseArea(r.name)));
      if (own[0] && (areas.length === 1 || own[0].d <= S.sharedRouteMetres)) return asRoute(own[0]);
      return { how: best.d ? "edge" : "outline", outline: best.name, name: areas[0], m: best.d, rounds: roundsFor(areas[0]) }; // no rounds = not visited this year
    }
    const near = roundsByDistance(pt)[0]; // outside every outline: whichever round is nearest
    if (near && near.d <= S.fallbackKm * 1000) return { how: near.how, name: near.name, m: near.d, rounds: roundsFor(near.name) };
    return null;
  }

  // Every round area with its distance from pt, nearest first, one entry per area (Oxmoor 1/2 share "Oxmoor").
  // Drawn route -> distance to the route; outline -> distance to it (0 inside); otherwise the rough area points.
  // An area whose rounds all have drawn routes (e.g. Hartford) is only measured by its route.
  function roundsByDistance(pt) {
    const best = new Map();
    const add = (name, d, how) => {
      const base = baseArea(name), cur = best.get(base);
      if (roundsFor(name).length && (!cur || d < cur.d)) best.set(base, { name, d, how });
    };
    const routes = routesNear(pt);
    for (const r of routes) add(r.name, r.d, "route");
    const unrouted = (area) => roundsFor(area).some((r) => !routes.some((x) => x.name === r.area));
    for (const [name, polys] of Object.entries(M.outlines)) {
      const d = Math.min(...polys.map((poly) => metresToOutline(pt, poly)));
      for (const area of outlineAreas(name)) if (unrouted(area)) add(area, d, d ? "edge" : "outline");
    }
    for (const a of nearestAreas(pt)) if (!hasOutline.has(a.name)) add(a.name, a.d * 1000, "near");
    return [...best.values()].sort((a, b) => a.d - b.d);
  }

  function closestRound(pt) {
    const c = nearestAreas(pt).filter((a) => !hasOutline.has(a.name));
    for (const r of routesNear(pt)) c.push({ name: r.name, d: r.d / 1000 });
    for (const [name, polys] of Object.entries(M.outlines)) {
      const area = outlineAreas(name)[0];
      if (roundsFor(area).length) c.push({ name: area, d: Math.min(...polys.map((poly) => metresToOutline(pt, poly))) / 1000 });
    }
    return c.sort((a, b) => a.d - b.d)[0];
  }

  // "📅 Add to calendar" and "🗺️ Planned roads" for rounds still to come (named when there's more than one, e.g. Oxmoor 1 and 2)
  function roundButtons(rs) {
    rs = rs.filter((r) => !r.special && !isDone(r));
    const named = rs.length > 1;
    return rs.map((r) => `<div class="round-btns">
      <button type="button" class="btn ghost cal-btn" data-date="${r.date}">📅 ${named ? `Add ${esc(baseArea(r.area))} to calendar` : "Add to my calendar"}</button>
      <button type="button" class="btn ghost" data-roads="${esc(r.area)}">🗺️ ${named ? `${esc(baseArea(r.area))} roads` : "Planned roads"}</button></div>`).join("");
  }
  function showFind(html, isErr) {
    const r = $("find-result");
    r.className = "find-result" + (isErr ? " err" : "");
    r.innerHTML = html; r.hidden = false;
    renderMine(); // its calendar/roads buttons move up into this result
  }
  // Wording is about proximity only ("the nearest round is…"), never "your street is on…", as routes can change.
  const away = (m) => (m <= 50 ? "within 50 m" : m < 950 ? `about ${Math.round(m / 10) * 10} m away` : `about ${(m / 1000).toFixed(1)} km away`);
  const datesHtml = (rs) => rs.map((r) => `<b>${shortDate(r.date)}, ${clock(startOf(r))}</b>`).join(" and ");
  // "Second nearest" line when another round is close too (within S.secondNearestMetres)
  function secondNearest(pt, firstArea, firstMetres) {
    const r = roundsByDistance(pt).find((x) => baseArea(x.name) !== firstArea);
    if (!r || r.d > S.secondNearestMetres) return "";
    return `<p class="also">Also close: <b>${esc(r.name)}</b>: ${datesHtml(roundsFor(r.name))}.</p>`;
  }

  function showMatch(pt, label, street) {
    // Remembered on the phone; only sent to us if they turn on reminders (for the "Santa's nearby" alerts). A street or postcode
    // they typed is a public place, so it's kept to ~10 m (4 decimals); their own GPS position is rounded to ~100 m (3 decimals).
    // The street name is kept too (for "he's on your road"), except for GPS, which deliberately has no street lookup.
    const dp = label === "your location" ? 3 : 4;
    try { localStorage.setItem("santa-last-label", String(label)); } catch (_) { /* ignore */ }
    try {
      localStorage.setItem("santa-point", JSON.stringify([+pt[0].toFixed(dp), +pt[1].toFixed(dp)]));
      if (street && label !== "your location") localStorage.setItem("santa-street", street); else localStorage.removeItem("santa-street");
    } catch (_) { /* ignore */ }
    track(label === "your location" ? "finder_location" : "finder_search");
    const fixed = (S.placeOverrides || {})[String(label).trim().toLowerCase()];
    const m = fixed && roundsFor(fixed).length ? { how: "fixed", name: fixed, m: 0, rounds: roundsFor(fixed) } : matchPoint(pt);
    const who = `<strong>${esc(label)}</strong>`;
    let html;
    const planned = planFor(street || "", pt).filter((r) => !isDone(r));
    if (planned.length) { // on a round's rough plan: say so (gently), instead of the distance
      pick.value = baseArea(planned[0].area);
      html = `🗺️ <strong>${esc(street)}</strong> is on our rough plan for <strong>${esc([...new Set(planned.map((r) => baseArea(r.area)))].join(" and "))}</strong>: ${datesHtml(planned)}.`
        + `<p class="also">Plans can change on the night, so please follow the live tracker.</p>` + roundButtons(planned);
      localStorage.setItem("santa-area", pick.value); localStorage.setItem("santa-point-area", pick.value);
      renderAll();
      showFind(html);
      return;
    }
    if (m && m.rounds.length) {
      pick.value = baseArea(m.rounds[0].area);
      const how = m.how === "fixed" ? "" // a street we've told it the round for (placeOverrides)
        : m.how === "route" ? `, passing ${away(m.m)}`
        : m.how === "outline" ? ", and you're inside the area it covers"
        : m.how === "edge" ? `, ${away(m.m)}`
        : m.m <= 300 ? ", close to the middle of that area" // no outline drawn yet: distance is to a rough centre point
        : `, ${away(m.m).replace(" away", "")} from the middle of that area`;
      html = `🎅 The nearest round to ${who} is <strong>${esc(m.name)}</strong>${how}: ${datesHtml(m.rounds)}.`;
      if (m.rounds.length > 1) html += `<p class="also">There are ${m.rounds.length} ${esc(m.name)} rounds, so listen out on both nights.</p>`;
      if (m.how === "route") { // same area, other rounds whose routes aren't drawn yet (e.g. Oxmoor 1)
        const others = roundsFor(baseArea(m.name)).filter((r) => !m.rounds.includes(r) && !routesNear(pt).some((x) => x.name === r.area));
        if (others.length) html += `<p class="also">Santa's other ${esc(baseArea(m.name))} round, on ${others.map((r) => longDate(r.date)).join(" and ")}, isn't on our map yet, so listen out then too.</p>`;
      }
      if (m.how !== "fixed") html += secondNearest(pt, baseArea(m.name), m.m || 0);
      html += roundButtons(m.rounds);
    } else {
      const best = closestRound(pt);
      pick.value = baseArea(best.name);
      html = (m ? `Santa isn't visiting ${esc(m.outline)} this year. ` : "")
        + `🎅 The nearest round to ${who} is <strong>${esc(best.name)}</strong>, ${away(best.d * 1000)}: ${datesHtml(roundsFor(best.name))}.`
        + secondNearest(pt, baseArea(best.name), best.d * 1000) + roundButtons(roundsFor(best.name));
    }
    html += `<p class="also">Routes can change on the night, so follow Santa on the live tracker.<br>Not right? Pick your area below.</p>`;
    localStorage.setItem("santa-area", pick.value); localStorage.setItem("santa-point-area", pick.value);
    renderAll();
    showFind(html);
    refreshPoint();
  }

  // ---- type-ahead: postcodes from postcodes.io, streets and places from Photon (OpenStreetMap) ----
  const input = $("find-input"), list = $("find-list");
  const POSTCODE = /^[A-Z]{1,2}\d[A-Z\d]?\s*\d[A-Z]{2}$/i, PC_START = /^[A-Z]{1,2}\d/i;
  const stripNumber = (q) => q.replace(/^\s*(flat|apartment|unit)?\s*\d+[a-z]?\s*,?\s+(?=\D)/i, ""); // "12 Barn Close" -> "Barn Close"
  async function geocodePostcode(pc) {
    const res = await fetch("https://api.postcodes.io/postcodes/" + encodeURIComponent(pc));
    const j = await res.json();
    if (!res.ok || !j.result || j.result.latitude == null) throw new Error("We couldn't find that postcode. Check it and try again.");
    const pt = [j.result.latitude, j.result.longitude];
    return { pt, label: j.result.postcode, street: await streetAt(pt) };
  }
  // Photon is a free service and sometimes goes down (8 Dec 2026: every search hung). So it gets a few seconds,
  // then we use our own street list (streets.json, built from the OpenStreetMap road tiles on the NAS) for 5 minutes.
  let photonDownUntil = 0, streetsP = null;
  async function photon(url, ms) {
    if (Date.now() < photonDownUntil) throw new Error("photon down");
    const ac = new AbortController(), t = setTimeout(() => ac.abort(), ms);
    try { const res = await fetch(url, { signal: ac.signal }); if (!res.ok) throw new Error("photon " + res.status); return await res.json(); }
    catch (e) { photonDownUntil = Date.now() + 5 * 60e3; throw e; }
    finally { clearTimeout(t); }
  }
  const loadStreets = () => (streetsP ||= fetch("/streets.json").then((r) => r.json()).catch((e) => { streetsP = null; throw e; }));
  const words = (s) => s.toLowerCase().replace(/['’.]/g, "").split(/[^a-z0-9]+/).filter(Boolean);
  async function localSuggest(q) {
    const qw = words(stripNumber(q));
    if (!qw.length) return [];
    const all = await loadStreets(), hits = [];
    for (const [name, town, pc, pts] of all) {
      const nw = words(name), tw = words(town);
      // every typed word must start a word of the street name (or the town, for "Owl Way Huntingdon")
      if (!qw.every((w) => nw.some((x) => x.startsWith(w)) || tw.some((x) => x.startsWith(w)))) continue;
      const mid = pts[pts.length >> 1];
      const score = (name.toLowerCase().startsWith(qw[0]) ? 0 : 1) + kmBetween([52.33, -0.18], mid) / 100;
      hits.push({ score, s: { label: name, sub: [town, pc.split(" ")[0]].filter(Boolean).join(" · "), pt: mid, street: name } });
    }
    return hits.sort((a, b) => a.score - b.score).slice(0, 6).map((h) => h.s);
  }
  async function suggest(q) {
    if (PC_START.test(q)) {
      const j = await (await fetch(`https://api.postcodes.io/postcodes/${encodeURIComponent(q)}/autocomplete?limit=6`)).json();
      if (j.result && j.result.length) return j.result.map((pc) => ({ label: pc, sub: "Postcode", postcode: pc }));
    }
    const u = new URL("https://photon.komoot.io/api/");
    u.search = new URLSearchParams({ q: stripNumber(q), limit: "10", lang: "en", bbox: "-0.50,52.20,0.02,52.48", lat: "52.33", lon: "-0.18" });
    let j;
    try { j = await photon(u, 3500); } catch (_) { return localSuggest(q); }
    const seen = new Set(), out = [];
    const rank = (f) => ({ highway: 0, place: 1 })[f.properties.osm_key] ?? 2;
    for (const f of (j.features || []).sort((a, b) => rank(a) - rank(b))) {
      const p = f.properties, label = p.name || p.street;
      if (!label) continue;
      const town = [p.district, p.city || p.locality].filter((t) => t && t !== label)[0] || p.county || "";
      const key = (label + "|" + town).toLowerCase();
      if (seen.has(key)) continue;
      seen.add(key);
      out.push({ label, sub: [town, p.postcode].filter(Boolean).join(" · "), pt: [f.geometry.coordinates[1], f.geometry.coordinates[0]],
                 street: p.osm_key === "highway" ? label : p.street || "" });
    }
    return out.slice(0, 6);
  }
  let sugg = [], active = -1, typeTimer, reqId = 0;
  function renderList() {
    list.innerHTML = sugg.map((s, i) => `<li role="option" id="sg-${i}" data-i="${i}" aria-selected="${i === active}"><b>${esc(s.label)}</b><small>${esc(s.sub)}</small></li>`).join("");
    list.hidden = !sugg.length;
    input.setAttribute("aria-expanded", String(!!sugg.length));
    if (active >= 0) input.setAttribute("aria-activedescendant", "sg-" + active); else input.removeAttribute("aria-activedescendant");
  }
  const closeList = () => { sugg = []; active = -1; renderList(); };
  input.addEventListener("input", () => {
    const q = input.value.trim();
    clearTimeout(typeTimer);
    if (q.length < 3) { reqId++; closeList(); return; }
    typeTimer = setTimeout(async () => {
      const id = ++reqId;
      try { const s = await suggest(q); if (id === reqId && document.activeElement === input) { sugg = s; active = -1; renderList(); } } catch (_) { /* offline: Find still works */ }
    }, 250);
  });
  input.addEventListener("keydown", (e) => {
    if (list.hidden) return;
    if (e.key === "ArrowDown" || e.key === "ArrowUp") {
      e.preventDefault();
      active = (active + (e.key === "ArrowDown" ? 1 : -1) + sugg.length + (active < 0 && e.key === "ArrowUp" ? 1 : 0)) % sugg.length;
      renderList();
    } else if (e.key === "Escape") closeList();
    else if (e.key === "Enter" && active >= 0) { e.preventDefault(); choose(sugg[active]); }
  });
  list.addEventListener("pointerdown", (e) => e.preventDefault()); // keep the keyboard open while tapping
  list.addEventListener("click", (e) => { const li = e.target.closest("li"); if (li) choose(sugg[+li.dataset.i]); });
  input.addEventListener("blur", () => setTimeout(closeList, 150));

  function busy(btn, on, text) {
    if (on) { btn.dataset.text = btn.innerHTML; btn.innerHTML = `<span class="spin">❄️</span> ${text}`; btn.disabled = true; }
    else { btn.innerHTML = btn.dataset.text; btn.disabled = false; }
  }
  async function runLookup(getPlace) {
    const btn = $("find-form").querySelector(".find-go");
    reqId++; clearTimeout(typeTimer); closeList(); input.blur();
    busy(btn, true, "");
    try { const g = await getPlace(); showMatch(g.pt, g.label, g.street); }
    catch (err) {
      showFind(esc(err instanceof TypeError ? "Couldn't look that up right now. Check your connection, or pick your area below." : err.message), true);
    } finally { busy(btn, false); }
  }
  function choose(s) {
    input.value = s.postcode ? s.label : [s.label, s.sub.split(" · ")[0]].filter(Boolean).join(", ");
    runLookup(async () => (s.postcode ? geocodePostcode(s.postcode) : { pt: s.pt, label: s.label, street: s.street }));
  }
  $("find-form").addEventListener("submit", (e) => {
    e.preventDefault();
    const q = input.value.trim();
    if (!q) { input.focus(); return; }
    if (active >= 0 && sugg[active]) { choose(sugg[active]); return; }
    runLookup(() => lookupText(q));
  });
  // Typed postcode or street -> place (the finder and the alerts pop-up)
  async function lookupText(q) {
    if (POSTCODE.test(q)) return geocodePostcode(q);
    const s = (await suggest(q)).find((x) => x.pt);
    if (!s) throw new Error(PC_START.test(q) ? "Enter your full postcode, or pick one from the list." : "We couldn't find that street. Try your postcode, or start typing and pick from the list.");
    return { pt: s.pt, label: s.label, street: s.street };
  }
  $("locate-btn").onclick = () => {
    const btn = $("locate-btn");
    if (!navigator.geolocation) { showFind("Your browser can't share its location. Enter your postcode instead.", true); return; }
    busy(btn, true, "Finding you…");
    navigator.geolocation.getCurrentPosition(
      (pos) => { busy(btn, false); showMatch([pos.coords.latitude, pos.coords.longitude], "your location"); }, // stays on the phone: no street lookup
      (err) => { busy(btn, false); showFind(err.code === 1 ? "Location access is turned off for this site. Enter your postcode instead." : "Couldn't get your location. Enter your postcode instead.", true); },
      { enableHighAccuracy: false, timeout: 15000, maximumAge: 300000 });
  };

  function renderMine() {
    const box = $("mine-result"), a = pick.value;
    renderAlerts();
    if (!a) { box.hidden = true; return; }
    const t = todayIso();
    const visits = rounds.filter((r) => baseArea(r.area) === a);
    const btns = $("find-result").hidden; // a finder result above already has the buttons
    box.hidden = false;
    box.innerHTML = visits.map((r) => {
      const n = sleepsUntil(r.date);
      const when = isDone(r) ? "already been, thank you!" : r.date === t ? "<strong>Tonight!</strong>" : `in ${plural(n, "sleep")}`;
      return `<p style="margin:0 0 8px"><strong>${longDate(r.date)}</strong>, from ${clock(startOf(r))}<br>${baseArea(r.area)}: ${when}${r.long ? ' <span class="badge">Long round</span>' : ""}</p>
        ${btns ? roundButtons([r]) : ""}`;
    }).join('<hr style="border:0;border-top:1px solid #eadfd4;margin:12px 0">');
  }

  // ---- planned roads pop-up ----
  const roadsSheet = $("roads-sheet");
  function showRoads(area) {
    const r = rounds.find((x) => x.area === area), plan = ROUTES[area], has = !!(plan && plan.roads && plan.roads.length);
    if (!r) return;
    track("roads_view");
    $("roads-title").textContent = `🗺️ Rough plan: ${baseArea(area)}`;
    $("roads-when").textContent = `${longDate(r.date)}, setting off at ${clock(startOf(r))}`;
    const wait = "🕗 The roads for this round haven't been posted yet. Please check back nearer the time, and follow Santa on the live tracker on the night.";
    const note = has ? plan.note || "" : wait;
    $("roads-note").hidden = !note; $("roads-note").textContent = note;
    $("roads-list").hidden = !has;
    const dn = r.date === todayIso() && DONE[area] ? DONE[area] : null, dr = (dn && dn.roads) || {};
    $("roads-list").innerHTML = has ? plan.roads.map((x) =>
      dn && dn.now === x ? `<li class="road-now">${esc(x)} <span class="road-tag">🎅 Santa's here now</span></li>`
      : dr[x] ? `<li class="road-done">${esc(x)} <span class="road-tag">✓ done ${clock(dr[x])}</span></li>`
      : `<li>${esc(x)}</li>`).join("") : "";
    const nDone = Object.keys(dr).length;
    $("roads-done").hidden = !dn || !has;
    $("roads-done").textContent = nDone ? `✓ Roads Santa has already been along tonight are ticked (updated every few minutes). He won't be coming back to those, so follow the live tracker to find him.` : "Roads are ticked off here as Santa goes along them tonight.";
    roadsSheet.dataset.area = area;
    roadsSheet.hidden = false;
    roadsSheet.querySelector(".sheet-card").scrollTop = 0;
  }
  document.addEventListener("click", (e) => { const b = e.target.closest("[data-roads]"); if (b) showRoads(b.dataset.roads); });
  roadsSheet.addEventListener("click", (e) => { if (e.target === roadsSheet || e.target.closest(".sheet-close")) roadsSheet.hidden = true; });
  document.addEventListener("keydown", (e) => { if (e.key === "Escape") roadsSheet.hidden = true; });
  const loadRoutes = (u) => { try { return fetch(`${u}?_=${Date.now()}`, { cache: "no-store" }).then((r) => (r.ok ? r.json() : null)).catch(() => null); } catch (_) { return Promise.resolve(null); } };
  // Saved plans only (routes-seed.json drafts are for the planners)
  const getRoutes = () => loadRoutes("/api/routes.php").then((j) => {
    if (!j || !j.rounds) return;
    ROUTES = j.rounds; DONE = j.done || {}; renderAll();
    const open = roadsSheet.dataset.area;  // tick roads off while the pop-up is open
    if (!roadsSheet.hidden && open) { const st = roadsSheet.querySelector(".sheet-card").scrollTop; showRoads(open); roadsSheet.querySelector(".sheet-card").scrollTop = st; }
  });
  getRoutes();
  // picks up changes without a reload; every minute on a round night so the ticks keep up
  setInterval(() => { if (!document.hidden) getRoutes(); }, 5 * 60e3);
  setInterval(() => { if (!document.hidden && rounds.some((r) => r.date === todayIso() && !r.special)) getRoutes(); }, 60e3);

  // Is this street on a round's rough plan? Only rounds near the spot count (several towns have a High Street).
  function planFor(street, pt) {
    const key = normRoad(street);
    if (!key) return [];
    const near = new Map(roundsByDistance(pt).map((x) => [baseArea(x.name), x.d]));
    // Only rounds about as close as the nearest one count (within 500 m of it, and 2.5 km at most), so
    // Huntingdon's High Street doesn't match Brampton's High Street
    const nearest = Math.min(...near.values());
    const hits = rounds.filter((r) => !r.special && roadsFor(r.area).some((x) => planRoad(x) === key)
      && (near.get(baseArea(r.area)) ?? Infinity) <= Math.min(2500, nearest + 500));
    return hits; // e.g. Sapley Road is on both the Hartford and Oxmoor 1 plans
  }
  // Street name for a postcode or "Use my location" (Photon reverse lookup); "" if unknown
  async function streetAt(pt) {
    try {
      const j = await photon(`https://photon.komoot.io/reverse?lat=${pt[0]}&lon=${pt[1]}&limit=1&lang=en&layer=street`, 3500);
      const p = (j.features && j.features[0] && j.features[0].properties) || {};
      return p.street || (p.osm_key === "highway" ? p.name : "") || "";
    } catch (_) {
      // Photon down: nearest road in our own street list (within 200 m of the postcode's centre)
      try {
        let best = "", bd = 0.2;
        for (const [name, , , pts] of await loadStreets()) for (const p of pts) { const d = kmBetween(pt, p); if (d < bd) { bd = d; best = name; } }
        return best;
      } catch (_) { return ""; }
    }
  }

  // ---- "Remind me on the night" alerts (sent by the NAS; see /api/push.php) ----
  const canPush = "serviceWorker" in navigator && "PushManager" in window && "Notification" in window && !!S.vapidPublicKey;
  const isIOSDevice = /iphone|ipad|ipod/i.test(navigator.userAgent || "") || (navigator.platform === "MacIntel" && navigator.maxTouchPoints > 1);
  const isStandalone = () => matchMedia("(display-mode: standalone)").matches || navigator.standalone === true;
  const alertArea = () => { try { return localStorage.getItem("santa-alerts") || ""; } catch (_) { return ""; } };
  function renderAlerts() {
    const a = pick.value, wrap = $("alerts"), btn = $("alerts-btn");
    const iosNeedsInstall = isIOSDevice && !isStandalone();
    wrap.hidden = !a || (!canPush && !iosNeedsInstall);
    if (wrap.hidden) return;
    const on = alertArea();
    btn.textContent = on === a ? `🔕 Turn off reminders for ${a}` : on ? `🔔 Switch my reminders to ${a}` : "🔔 Notify me when Santa's nearby";
    btn.className = "btn " + (on === a ? "ghost" : "green");
  }
  // The service worker, waiting at most 8 s (a broken or missing one would otherwise leave the button doing nothing).
  async function swReady() {
    const wait = (ms) => new Promise((_, no) => setTimeout(() => no(new Error("timeout")), ms));
    if (!(await navigator.serviceWorker.getRegistration())) await navigator.serviceWorker.register("sw.js").catch(() => {});
    try { return await Promise.race([navigator.serviceWorker.ready, wait(8000)]); }
    catch (_) { throw new Error("this browser didn't finish setting up alerts: reload the page and try again"); }
  }
  const savedPoint = () => { try { return JSON.parse(localStorage.getItem("santa-point") || "null"); } catch (_) { return null; } };
  const savedStreet = () => { try { return localStorage.getItem("santa-street") || ""; } catch (_) { return ""; } };
  // Already getting reminders for this area and picked another street in it: send the new street point quietly.
  async function refreshPoint() {
    try {
      if (!canPush || Notification.permission !== "granted" || alertArea() !== pick.value) return;
      const reg = await swReady(), sub = await reg.pushManager.getSubscription(), point = savedPoint();
      if (!sub || !Array.isArray(point)) return;
      await fetch("/api/push.php", { method: "POST", body: new URLSearchParams({ action: "subscribe", subscription: JSON.stringify(sub), area: pick.value, lat: point[0], lon: point[1], street: savedStreet() }) });
    } catch (_) { /* not important */ }
  }
  const b64 = (s) => { const p = "=".repeat((4 - (s.length % 4)) % 4), raw = atob((s + p).replace(/-/g, "+").replace(/_/g, "/")); return Uint8Array.from(raw, (c) => c.charCodeAt(0)); };
  async function setAlerts(note = $("alerts-note"), btn = $("alerts-btn")) {
    const a = pick.value;
    if (isIOSDevice && !isStandalone()) { // iPhones only allow alerts from apps on the Home Screen
      note.innerHTML = "On iPhone, reminders work once Track Huntingdon Santa is on your Home Screen: tap <b>📲 Install Web App</b> at the bottom, open it from your Home Screen, then turn reminders on there.";
      return;
    }
    btn.disabled = true; note.textContent = alertArea() === a ? "Turning reminders off…" : "Turning reminders on…";
    try {
      const reg = await swReady();
      if (alertArea() === a && !(await reg.pushManager.getSubscription())) localStorage.removeItem("santa-alerts"); // the browser dropped it: treat as off
      if (alertArea() === a) { // turn off
        const sub = await reg.pushManager.getSubscription();
        if (sub) { await fetch("/api/push.php", { method: "POST", body: new URLSearchParams({ action: "unsubscribe", subscription: JSON.stringify(sub) }) }); await sub.unsubscribe(); }
        localStorage.removeItem("santa-alerts"); track("alerts_off");
        note.textContent = ""; pageToast("Reminders turned off"); renderAlerts(); renderRounds(); return;
      }
      if ((await Notification.requestPermission()) !== "granted") {
        note.textContent = "Notifications are switched off for this site. Turn them on in your browser or phone settings, then try again.";
        return;
      }
      const sub = (await reg.pushManager.getSubscription()) || (await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: b64(S.vapidPublicKey) }));
      const point = savedPoint();
      const form = { action: "subscribe", subscription: JSON.stringify(sub), area: a };
      if (Array.isArray(point) && point.length === 2) { form.lat = point[0]; form.lon = point[1]; form.street = savedStreet(); } // for "Santa's nearby" alerts
      const res = await fetch("/api/push.php", { method: "POST", body: new URLSearchParams(form) });
      const j = await res.json().catch(() => ({}));
      if (!j.ok) throw new Error(j.message || "failed");
      localStorage.setItem("santa-alerts", a); track("alerts_on");
      const nights = rounds.filter((r) => baseArea(r.area) === a).map((r) => longDate(r.date)).join(" and ");
      pageToast(`🔔 Done! We'll remind you on ${nights}.`);
      note.textContent = `Reminders on for ${a}. One on the day (about 3pm), plus any sleigh updates that night${point ? " and heads-ups as Santa gets near" : ""}.${point && !/^[A-Z]{1,2}\d/i.test(localStorage.getItem("santa-last-label") || "") ? " Tip: search your postcode for the most accurate heads-ups." : ""}`;
      renderAlerts(); renderRounds();
    } catch (err) {
      note.textContent = "Sorry, reminders couldn't be turned on" + (err && err.message && err.message !== "failed" ? ` (${err.message})` : "") + ". Please try again later.";
    } finally { btn.disabled = false; }
  }
  // ---- off-season: "tell me when next year's rounds are announced" (same alerts, area "Next year") ----
  function showOffSeason() {
    const card = $("offseason"); if (!card.hidden) return;
    card.hidden = false;
    $("volunteer-link").href = S.whatsapp || S.facebook;
    if (localStorage.getItem("santa-alerts") === "Next year") { $("nextyear-btn").textContent = "✅ We'll tell you when they're announced"; $("nextyear-btn").disabled = true; }
  }
  $("nextyear-btn").onclick = async () => {
    const note = $("nextyear-note"), btn = $("nextyear-btn");
    if (isIOSDevice && !isStandalone()) { note.innerHTML = "On iPhone, alerts work once Track Huntingdon Santa is on your Home Screen: tap <b>📲 Install Web App</b> at the bottom, open it from your Home Screen, then try again."; return; }
    if (!canPush) { note.textContent = "Sorry, this browser can't show notifications. Follow us on Facebook to hear first!"; return; }
    btn.disabled = true; note.textContent = "Turning it on…";
    try {
      const reg = await swReady();
      if ((await Notification.requestPermission()) !== "granted") { note.textContent = "Notifications are switched off for this site. Turn them on in your browser or phone settings, then try again."; btn.disabled = false; return; }
      const sub = (await reg.pushManager.getSubscription()) || (await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: b64(S.vapidPublicKey) }));
      const j = await (await fetch("/api/push.php", { method: "POST", body: new URLSearchParams({ action: "subscribe", subscription: JSON.stringify(sub), area: "Next year" }) })).json().catch(() => ({}));
      if (!j.ok) throw new Error(j.message || "failed");
      localStorage.setItem("santa-alerts", "Next year"); track("alerts_nextyear");
      btn.textContent = "✅ We'll tell you when they're announced"; note.textContent = "Done! We'll send one notification when next year's rounds are on the website.";
    } catch (_) { note.textContent = "Sorry, that didn't work. Please try again later."; btn.disabled = false; }
  };
  // Already searched their street or postcode for this area (or turning alerts off): straight on, as before.
  // Otherwise ask for their postcode in the alerts pop-up, so they get the "Santa's nearby" heads-ups too.
  const hasPointFor = (a) => { try { return Array.isArray(savedPoint()) && (localStorage.getItem("santa-point-area") || localStorage.getItem("santa-area")) === a; } catch (_) { return false; } };
  $("alerts-btn").onclick = () => (alertArea() === pick.value || hasPointFor(pick.value) ? setAlerts() : popShow(true));

  // ---- alerts pop-up (Tom, 2026-12-01): most people use the finder and never see the bell button ----
  // Shows once, about 6 s after the page opens, to anyone who could get alerts but hasn't turned them on (iPhones not on
  // the Home Screen too: the button then explains how). Not again for 7 days after closing it. Waits while the live map,
  // another pop-up or the keyboard is in use (gives up after 2 minutes). Never after the last round.
  // Preview it any time with ?alertpopup
  const pop = $("alertpop"), popNote = $("alertpop-note"), popGo = $("alertpop-go"), popResult = $("alertpop-result");
  const POP_KEY = "santa-alertpop", POP_REST = 7 * 864e5;
  let popPlace = null; // what the pop-up last looked up: { q, area }
  function popWanted() {
    if (params.has("alertpopup")) return true;
    if (alertArea() || !(canPush || (isIOSDevice && !isStandalone()))) return false;
    if (canPush && Notification.permission === "denied") return false;
    if (!rounds.some((r) => !r.special && !isDone(r))) return false;
    try { if (Date.now() - Number(localStorage.getItem(POP_KEY) || 0) < POP_REST) return false; } catch (_) { return false; }
    return true;
  }
  const popBusy = () => document.hidden || [...document.querySelectorAll(".sheet")].some((s) => !s.hidden)
    || $("tracker-panel").classList.contains("open") || ["INPUT", "TEXTAREA", "SELECT"].includes((document.activeElement || {}).tagName);
  function popShow(fromButton) {
    popNote.textContent = ""; popResult.hidden = true; popGo.hidden = false; popPlace = null;
    pop.hidden = false; if (!fromButton) track("alertpop_show"); // counts the automatic pop-ups only
  }
  function popClose(signedUp) {
    pop.hidden = true;
    try { localStorage.setItem(POP_KEY, String(Date.now())); } catch (_) { /* ignore */ }
    if (!signedUp) track("alertpop_close");
  }
  // The round for the place just found, in the pop-up (the page's finder shows the full answer too)
  function popShowRound() {
    const a = pick.value, rs = roundsFor(a).filter((r) => !isDone(r));
    popResult.className = "find-result"; popResult.hidden = false;
    popResult.innerHTML = rs.length ? `🎅 Your nearest round is <strong>${esc(a)}</strong>: ${datesHtml(rs)}.`
      : `🎅 Santa's already been to <strong>${esc(a)}</strong> this year. Thank you for coming out!`;
    popGo.hidden = !rs.length;
    return rs.length > 0;
  }
  function popError(msg) { popResult.className = "find-result err"; popResult.innerHTML = esc(msg); popResult.hidden = false; }
  async function popLookup(getPlace, btn, text) {
    busy(btn, true, text);
    try { const g = await getPlace(); showMatch(g.pt, g.label, g.street); return popShowRound(); }
    catch (err) { popError(err instanceof TypeError ? "Couldn't look that up right now. Check your connection and try again." : err.message); return false; }
    finally { busy(btn, false); }
  }
  const popInput = $("alertpop-input");
  async function popFind() {
    const q = popInput.value.trim();
    if (!q) { popError("Enter your postcode or street first, or use your location."); popInput.focus(); return false; }
    if (popPlace && popPlace.q === q && popPlace.area === pick.value) return true;
    popInput.blur(); popNote.textContent = "";
    const ok = await popLookup(() => lookupText(q), $("alertpop-form").querySelector(".find-go"), "");
    popPlace = ok ? { q, area: pick.value } : null;
    return ok;
  }
  $("alertpop-form").addEventListener("submit", (e) => { e.preventDefault(); popFind(); });
  $("alertpop-locate").onclick = () => {
    const btn = $("alertpop-locate");
    if (!navigator.geolocation) { popError("Your browser can't share its location. Enter your postcode instead."); return; }
    busy(btn, true, "Finding you…");
    navigator.geolocation.getCurrentPosition(
      (pos) => { busy(btn, false); popInput.value = ""; showMatch([pos.coords.latitude, pos.coords.longitude], "your location"); popPlace = { q: "", area: pick.value }; popShowRound(); },
      (err) => { busy(btn, false); popError(err.code === 1 ? "Location access is turned off for this site. Enter your postcode instead." : "Couldn't get your location. Enter your postcode instead."); },
      { enableHighAccuracy: false, timeout: 15000, maximumAge: 300000 });
  };
  popGo.onclick = async () => {
    const typed = popInput.value.trim();
    if (!popPlace || (typed && typed !== popPlace.q)) { // nothing found yet: look it up first
      if (!(await popFind())) return;
      // iPhones only ask about notifications straight after a tap, and the look-up took a moment: one more tap
      if (isIOSDevice && isStandalone()) { popNote.textContent = "Found you! Now tap 🔔 Set a notification."; return; }
    }
    if (alertArea() === pick.value) { pageToast(`🔔 You're already set for ${pick.value}`); popClose(true); return; }
    await setAlerts(popNote, popGo);
    if (alertArea() === pick.value) { track("alertpop_on"); popClose(true); }
  };
  pop.addEventListener("click", (e) => { if (e.target === pop || e.target.closest(".sheet-close")) popClose(false); });
  document.addEventListener("keydown", (e) => { if (e.key === "Escape" && !pop.hidden) popClose(false); });
  (function popWhenFree(tries) {
    if (!popWanted() || tries > 24) return;
    setTimeout(() => { if (!popWanted()) return; if (popBusy()) popWhenFree(tries + 1); else popShow(); }, tries ? 5000 : 6000);
  })(0);

  // ---- calendar (.ics, all-day event) ----
  function addToCalendar(iso) {
    track("calendar_add");
    const r = rounds.find((x) => x.date === iso);
    const d = iso.replace(/-/g, "");
    const esc = (t) => t.replace(/[,;\\]/g, "\\$&");
    // Timed event in UK time: from the setting-off time, about 2 hours (3 for a long round), reminder 30 min before
    const [h, m] = startOf(r).split(":").map(Number), endH = h + (r.long ? 3 : 2);
    const hm = (hh, mm) => `${String(hh).padStart(2, "0")}${String(mm).padStart(2, "0")}00`;
    const stamp = new Date().toISOString().replace(/[-:]/g, "").replace(/\.\d+/, "");
    const ics = ["BEGIN:VCALENDAR", "VERSION:2.0", "PRODID:-//Huntingdon Santa//App//EN",
      "BEGIN:VTIMEZONE", "TZID:Europe/London",
      "BEGIN:STANDARD", "DTSTART:19701025T020000", "TZOFFSETFROM:+0100", "TZOFFSETTO:+0000", "RRULE:FREQ=YEARLY;BYMONTH=10;BYDAY=-1SU", "TZNAME:GMT", "END:STANDARD",
      "BEGIN:DAYLIGHT", "DTSTART:19700329T010000", "TZOFFSETFROM:+0000", "TZOFFSETTO:+0100", "RRULE:FREQ=YEARLY;BYMONTH=3;BYDAY=-1SU", "TZNAME:BST", "END:DAYLIGHT",
      "END:VTIMEZONE",
      "BEGIN:VEVENT",
      `UID:${d}-${baseArea(r.area).replace(/\W/g, "")}@huntingdonsanta.co.uk`, `DTSTAMP:${stamp}`,
      `DTSTART;TZID=Europe/London:${d}T${hm(h, m)}`, `DTEND;TZID=Europe/London:${d}T${hm(endH, m)}`,
      `SUMMARY:🎅 Huntingdon Santa in ${esc(baseArea(r.area))}`,
      `DESCRIPTION:Santa's sleigh visits ${esc(baseArea(r.area))} tonight\\, setting off at ${clock(startOf(r))}. Track him live: ${S.trackerUrl}`,
      `URL:${S.trackerUrl}`,
      "BEGIN:VALARM", "ACTION:DISPLAY", "DESCRIPTION:Santa's sleigh sets off in 30 minutes 🎅", "TRIGGER:-PT30M", "END:VALARM",
      "END:VEVENT", "END:VCALENDAR"].join("\r\n");
    const a = document.createElement("a");
    a.href = URL.createObjectURL(new Blob([ics], { type: "text/calendar" }));
    a.download = `santa-${baseArea(r.area).toLowerCase().replace(/\W+/g, "-")}-${iso}.ics`;
    document.body.appendChild(a); a.click(); a.remove();
    setTimeout(() => URL.revokeObjectURL(a.href), 5000);
  }
  document.addEventListener("click", (e) => {
    const b = e.target.closest("[data-date]");
    if (b) addToCalendar(b.dataset.date);
  });

  // ---- live status from the website's "Service Status" page ----
  // Sleigh status from the leaders' form (/update/ writes /sleigh-status.json: green, amber or red + message).
  // Falls back to the WordPress "Service Status" page if the form has never been used.
  // The small line under the Track button always shows the level (green dot "No reported issues" or the green
  // message, amber dot "Minor issue reported", red dot "Major issue reported"). Any message (green, amber or red)
  // also shows as a banner at the top. Everything resets at midnight: a post from an earlier day counts as
  // "No reported issues".
  // Checked when the app opens, every minute while it's on screen, and when it comes back on screen.
  let statusLoaded = false;
  function updatedAt(iso) { // both sources give UK local time first: "2026-12-01T18:42:10(+00:00)"
    const m = /^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2})/.exec(String(iso || ""));
    if (!m) return "";
    return m[1] === todayIso() ? `at ${m[2]}` : `${toDate(m[1]).toLocaleDateString("en-GB", { day: "numeric", month: "short" })}, ${m[2]}`;
  }
  async function fetchStatus() {
    const fresh = (u) => `${u}${u.includes("?") ? "&" : "?"}_=${Date.now()}`; // always a fresh copy
    const res = await fetch(fresh(S.statusFile), { cache: "no-store" });
    if (res.ok) {
      const j = await res.json();
      if (["green", "amber", "red"].includes(j.level)) {
        // every message only lasts for the day it was posted (resets at midnight)
        if (String(j.updated || "").slice(0, 10) !== todayIso()) return { level: "green", message: "", updated: j.updated };
        return { level: j.level, message: String(j.message || ""), updated: j.updated };
      }
    } else if (res.status !== 404) throw new Error(res.status);
    const wp = await fetch(fresh(S.statusApi), { cache: "no-store" }); // form not used yet
    if (!wp.ok) throw new Error(wp.status);
    const page = (await wp.json())[0];
    const el = document.createElement("div");
    el.innerHTML = page ? page.content.rendered : "";
    const msg = String(page && page.modified).slice(0, 10) === todayIso() ? el.textContent.trim().replace(/\s+/g, " ") : "";
    return { level: !msg || /no reported issues|✅/i.test(msg) ? "green" : "amber", message: msg, updated: page && page.modified };
  }
  // The leaders' message may have a little HTML (line breaks, bold, links; cleaned by update/index.php). Shown safely:
  // only those tags are kept, links must be http(s), mailto, tel or /paths and open in a new tab (19 Dec 2026).
  function setRich(el, html) {
    const t = document.createElement("template"); t.innerHTML = String(html || ""); // a template is inert: nothing in it loads or runs
    const walk = (from, to) => { for (const n of [...from.childNodes]) {
      if (n.nodeType === 3) { to.append(n.textContent); continue; }
      if (n.nodeType !== 1) continue;
      const tag = n.tagName.toLowerCase();
      if (tag === "br") { to.append(document.createElement("br")); continue; }
      if (["b", "strong", "i", "em"].includes(tag)) { const e = document.createElement(tag); walk(n, e); to.append(e); continue; }
      const href = tag === "a" ? n.getAttribute("href") || "" : "";
      if (href && /^(https?:\/\/|mailto:|tel:|\/(?!\/))/i.test(href)) {
        const a = Object.assign(document.createElement("a"), { href, target: "_blank", rel: "noopener" });
        if (/\bbutton\b/i.test(n.getAttribute("class") || "")) a.className = "status-btn"; // <a ... class="button"> = a button
        walk(n, a); to.append(a); continue;
      }
      walk(n, to); // anything else: just its text
    } };
    el.textContent = ""; walk(t.content, el);
  }
  const plainOf = (html) => { const t = document.createElement("template"); t.innerHTML = String(html || "").replace(/<br\s*\/?>/gi, " "); return t.content.textContent.replace(/\s+/g, " ").trim(); };
  async function loadStatus() {
    const box = $("status"), txt = $("status-text"), alert = $("alert");
    try {
      const st = await fetchStatus();
      statusLoaded = true;
      const green = st.level === "green";
      const msg = st.message.replace(/^✅\s*/, "").trim();
      const quiet = green && (!plainOf(msg) || /^no reported issues$/i.test(plainOf(msg))); // nothing to say: no banner
      alert.hidden = quiet;
      box.hidden = false;
      box.className = "status " + (green ? "ok" : st.level === "red" ? "bad" : "warn");
      // the banner shows the whole message (with any links or buttons); this line just its first line, as plain text (19 Dec 2026)
      txt.textContent = quiet ? "Sleigh status: No reported issues"
        : green ? `Sleigh status: ${plainOf(msg.split(/<br\s*\/?>/i)[0].replace(/<a\b[^>]*>[\s\S]*?<\/a>/gi, "")) || "No reported issues"}`
        : st.level === "red" ? "Sleigh status: Major issue reported" : "Sleigh status: Minor issue reported";
      // On the map too, if it's an amber or red update from today
      const mapBanner = $("lt-status"), todays = !st.updated || isoOf(new Date(st.updated)) === todayIso();
      mapBanner.hidden = green || !todays;
      $("live-tracker-container").classList.toggle("has-status", !mapBanner.hidden); // (mapBox isn't set up yet on the first call)
      if (!mapBanner.hidden) {
        mapBanner.className = "lt-status " + (st.level === "red" ? "red" : "amber");
        $("lt-status-icon").textContent = st.level === "red" ? "⛔" : "⚠️";
        setRich($("lt-status-text"), st.message);
      }
      if (!quiet) {
        alert.className = "alert " + st.level;
        $("alert-icon").textContent = st.level === "red" ? "⛔" : green ? "✅" : "⚠️";
        setRich($("alert-text"), st.message);
        const at = updatedAt(st.updated);
        $("alert-time").textContent = at ? `· ${at}` : "";
      }
    } catch (_) {
      if (statusLoaded) return; // keep showing the last good status
      box.hidden = false; box.className = "status";
      txt.innerHTML = `Couldn't get the sleigh status. Check <a href="${S.facebook}" target="_blank" rel="noopener">Facebook</a> for updates.`;
    }
  }
  let statusTick = 0;
  setInterval(() => { // every minute, or every 30 s while the live map is open
    if (document.hidden) return;
    statusTick++;
    if (statusTick % 2 === 0 || $("tracker-panel").classList.contains("open")) loadStatus();
  }, 30e3);

  // ---- live tracker: expanding panel with the GreenAlp map ----
  const panel = $("tracker-panel"), trackBtn = $("track-btn"), iframe = $("live-tracker-iframe"), loading = $("lt-loading");
  const mapBox = $("live-tracker-container");
  let loadTimer, loadedOnce = false;
  function mapLoaded() {
    clearTimeout(loadTimer);
    loading.classList.add("done");
    mapBox.classList.remove("updating");
    if (!loadedOnce) { loadedOnce = true; setTimeout(() => mapBox.classList.add("ready"), 250); } // controls pop out
  }
  function setMapSrc(src) {
    if (loadedOnce) mapBox.classList.add("updating"); else loading.classList.remove("done");
    iframe.src = src;
    clearTimeout(loadTimer);
    loadTimer = setTimeout(mapLoaded, 8000); // never leave the cover up
  }
  iframe.addEventListener("load", () => { if (iframe.getAttribute("src")) mapLoaded(); });
  window.reloadIframe = () => setMapSrc(iframe.src);
  // The map is on another site, so zoom by changing "zoom" in its address and reloading it.
  window.zoomMap = (step) => {
    if (OWN) { if (lmap) step > 0 ? lmap.zoomIn() : lmap.zoomOut(); return; }
    if (!iframe.getAttribute("src")) return; // no map showing
    const url = new URL(iframe.src);
    const cur = parseInt(url.searchParams.get("zoom"), 10) || 15;
    const next = Math.min(19, Math.max(10, cur + step));
    if (next === cur) return;
    url.searchParams.set("zoom", next);
    setMapSrc(url.toString());
  };
  // ---- our own live map (data.js liveMap: "own"): OpenStreetMap + Santa's head + a red trail ----
  // Positions come from the sleigh phone (Traccar → HA → NAS → /api/sleigh.php). The server only hands them
  // out while the map is open, and only points from that window. MapLibre (not Leaflet) so it can be
  // twisted with two fingers; the compass button turns it back to north up.
  let OWN = (params.get("map") || S.liveMap) === "own"; // ?map=own / ?map=greenalp to try either
  mapBox.classList.toggle("own", OWN);
  // Which map: ?map=…, else the admin switch (Admin → Sleigh tracker), else data.js liveMap
  const FORCE_MAP = ""; // "greenalp" = emergency override for everyone (used 15 Dec 19:10-19:20); "" = the admin switch
  async function openLiveMap() {
    await Promise.resolve(); // let setTracker finish opening the panel first (the check below needs it)
    let mode = params.get("map") || FORCE_MAP; // FORCE_MAP: emergency override (15 Dec 19:10, host 429s)
    if (mode !== "own" && mode !== "greenalp") {
      try { mode = (await (await fetch("/api/sleigh.php?action=mode", { cache: "no-store" })).json()).map; } catch (_) { mode = null; }
      if (mode !== "own" && mode !== "greenalp") mode = S.liveMap === "greenalp" ? "greenalp" : "own";
    }
    if (!panel.classList.contains("open") || mapBox.hidden) return; // closed while we asked
    OWN = mode === "own";
    mapBox.classList.toggle("own", OWN);
    if (OWN) {
      if (iframe.getAttribute("src")) { iframe.removeAttribute("src"); loadedOnce = false; }
      if (!pollTimer) startOwnMap();
    } else {
      stopOwnMap();
      if (!iframe.getAttribute("src")) setMapSrc(S.trackerMap);
    }
    showCredit();
  }
  // Map credit: OpenStreetMap's licence needs it, so it shows for a few seconds, then folds into a small ⓘ
  let creditTimer = 0;
  function showCredit() {
    const c = $("lt-credit"); c.classList.add("open");
    clearTimeout(creditTimer); creditTimer = setTimeout(() => c.classList.remove("open"), 6000);
  }
  $("lt-credit-btn").onclick = (e) => { e.stopPropagation(); const c = $("lt-credit"); clearTimeout(creditTimer); c.classList.toggle("open"); };
  let libReady = null, lmap = null, mapReady = null, santaMarker = null;
  let follow = true, pollTimer = null, lastPos = null, anim = 0, firstFix = true, allPts = [], startFlag = null, flagShown = false;
  let santaPopup = null, placeName = "", placeAt = null, placeLookedUp = 0, clockSkew = 0, tonightArea = "", serverWhere = null;
  // The line under the map: where Santa is in words (from the NAS), or when he sets off
  function setWhere(text) { const w = $("lt-where"); if (w.textContent !== text) w.textContent = text; w.hidden = !text || !OWN; }
  function loadMapLib() {
    if (libReady) return libReady;
    const base = "https://cdnjs.cloudflare.com/ajax/libs/maplibre-gl/5.24.2/";
    const add = (tag, props) => new Promise((resolve, reject) => {
      const el = Object.assign(document.createElement(tag), props, { crossOrigin: "anonymous" });
      el.onload = resolve; el.onerror = () => { el.remove(); reject(); };
      document.head.append(el);
    });
    libReady = Promise.all([ // the stylesheet has to be in before the map is made
      add("link", { rel: "stylesheet", href: base + "maplibre-gl.min.css", integrity: "sha384-uTttxo/aOKbdE5RlD/SPzSDoDmNvGlUYPjONi2MN/b7c9HPSvW07OIuyP7uL6jxK" }),
      add("script", { src: base + "maplibre-gl.min.js", integrity: "sha384-wKwaXzAgxjs73Rmz8mQmiFKDr6rj3hwvB/ipG9tAVnjJy1Z5F2iNiH1J1czmn0qr" }),
    ]).catch((e) => { libReady = null; throw e; });
    return libReady;
  }
  const lineData = (ll) => ({ type: "Feature", properties: {}, geometry: { type: "LineString", coordinates: ll.map((p) => [p[1], p[0]]) } });
  function makeOwnMap() {
    lmap = new maplibregl.Map({
      container: "lt-map", center: [-0.1826, 52.3306], zoom: 13, maxZoom: 19,
      attributionControl: false, pitchWithRotate: false, touchPitch: false, dragRotate: true,
      style: { version: 8,
        sources: { osm: { type: "raster", tiles: ["https://tile.openstreetmap.org/{z}/{x}/{y}.png"], tileSize: 256, maxzoom: 19 } },
        layers: [{ id: "osm", type: "raster", source: "osm" }] },
    });
    mapReady = new Promise((resolve) => lmap.on("load", () => {
      // red trail with a darker edge, like the old map's trail
      lmap.addSource("trail", { type: "geojson", data: lineData([]) });
      lmap.addLayer({ id: "trail-edge", type: "line", source: "trail", layout: { "line-cap": "round", "line-join": "round" }, paint: { "line-color": "#5c0a12", "line-width": 8, "line-opacity": .9 } });
      lmap.addLayer({ id: "trail", type: "line", source: "trail", layout: { "line-cap": "round", "line-join": "round" }, paint: { "line-color": "#e0242f", "line-width": 5 } });
      resolve();
    }));
    const el = document.createElement("div");
    el.className = "lt-santa";
    el.innerHTML = '<span class="lt-santa-pin"><img src="/icons/santa-192.png" alt=""></span>';
    santaMarker = new maplibregl.Marker({ element: el, anchor: "bottom" });
    const flag = document.createElement("div");
    flag.className = "lt-start";
    flag.innerHTML = '<svg width="30" height="38" viewBox="0 0 30 38" aria-hidden="true"><line x1="5" y1="3" x2="5" y2="36" stroke="#333" stroke-width="3" stroke-linecap="round"/><path d="M6.5 4 H27 L21.5 11 L27 18 H6.5 Z" fill="#1fa34f" stroke="#0f5e2b" stroke-width="1.5" stroke-linejoin="round"/></svg>'; // green start flag; its pole stands on the start point
    flag.title = "Start";
    startFlag = new maplibregl.Marker({ element: flag, anchor: "bottom-left", offset: [-5, 0] });
    // Tap Santa: where he is, when that was and how fast he's going
    santaPopup = new maplibregl.Popup({ offset: { bottom: [0, -70], "bottom-left": [0, -70], "bottom-right": [0, -70], top: [0, 4], "top-left": [0, 4], "top-right": [0, 4], left: [30, -36], right: [-30, -36] }, /* clear of the pin whichever side it opens */ maxWidth: "250px", className: "lt-popup", focusAfterOpen: false });
    santaPopup.setHTML("<b>🎅 Santa's location</b><div>Finding the street…</div>");
    santaMarker.setPopup(santaPopup);
    santaPopup.on("open", () => fillSantaPopup(true));
    // Right-click (computer) or press and hold (phone): "tell me when Santa's near here"
    let holdTimer = 0, holdAt = null, lastHold = 0;
    lmap.on("contextmenu", (e) => { if (Date.now() - lastHold > 1500) alertMenu(e.lngLat); });
    lmap.on("touchstart", (e) => {
      clearTimeout(holdTimer);
      if (e.originalEvent.touches.length !== 1) return;
      holdAt = e.point; const ll = e.lngLat;
      holdTimer = setTimeout(() => { lastHold = Date.now(); alertMenu(ll); }, 650);
    });
    lmap.on("touchmove", (e) => { if (!holdAt || Math.hypot(e.point.x - holdAt.x, e.point.y - holdAt.y) > 10) clearTimeout(holdTimer); });
    ["touchend", "touchcancel", "dragstart", "zoomstart", "rotatestart"].forEach((ev) => lmap.on(ev, () => clearTimeout(holdTimer)));
    lmap.on("dragstart", () => { follow = false; }); // they're looking around: stop following until they press recentre
    // the compass needle shows which way is north
    lmap.on("rotate", () => { const n = document.querySelector("#live-tracker-container .lt-north svg"); if (n) n.style.transform = `rotate(${-lmap.getBearing()}deg)`; });
  }
  // "just now", "7 secs ago", "3 mins ago", "5 hrs ago"
  const agoText = (s) => { s = Math.max(0, Math.round(s)); const n = (v, u) => `${v} ${u}${v === 1 ? "" : "s"} ago`;
    return s < 5 ? "just now" : s < 60 ? n(s, "sec") : s < 3600 ? n(Math.floor(s / 60), "min") : s < 86400 ? n(Math.floor(s / 3600), "hr") : n(Math.floor(s / 86400), "day"); };
// When he stopped: the first position after he was last moving (speed under ~0.7 mph counts as stopped)
  const stoppedAt = (pts) => { let i = pts.length - 1; while (i >= 0 && pts[i][3] != null && pts[i][3] < 0.31) i--; return pts[Math.min(i + 1, pts.length - 1)][2]; };
  setInterval(() => { if (santaPopup && santaPopup.isOpen()) fillSantaPopup(false); }, 1000); // keeps "x secs ago" ticking
  function fillSantaPopup(lookup) {
    if (!santaPopup || !santaPopup.isOpen() || !allPts.length) return;
    const p = allPts[allPts.length - 1];
    const ago = agoText(Date.now() / 1000 + clockSkew - p[2]);
    const mph = p[3] == null ? null : p[3] * 2.23694;
    const speed = mph == null ? "not known" : mph < 0.7 ? `stopped (${agoText(Date.now() / 1000 + clockSkew - stoppedAt(allPts))})` : `${Math.round(mph)} mph`;
    const time = new Date(p[2] * 1000).toLocaleTimeString("en-GB", { hour: "2-digit", minute: "2-digit", timeZone: "Europe/London" });
    const said = serverWhere && serverWhere.text && Math.abs(p[2] - serverWhere.t) < 120 ? serverWhere.text.replace(/^on /, "") : "";
    if (said) lookup = false; // the NAS already said where he is
    const shown = said ? said.charAt(0).toUpperCase() + said.slice(1) : placeName;
    santaPopup.setHTML(`<b>🎅 Santa's location</b><div>📍 ${esc(shown || (placeAt ? "On the way…" : "Finding the street…"))}</div>`
      + `<div>🕒 ${time} (${ago})</div><div>🛷 Speed: ${speed}</div>`);
    // street name: look it up when he's moved, at most every 20 s
    if (lookup && (!placeAt || placeAt[0] !== p[0] || placeAt[1] !== p[1]) && Date.now() - placeLookedUp > 20e3) {
      placeAt = [p[0], p[1]]; placeLookedUp = Date.now();
      streetAt(placeAt).then((st) => { placeName = st || "Somewhere near here"; fillSantaPopup(false); });
    }
  }
  // Pop-up where they pressed: turn on "Santa's nearby" alerts for that spot (tonight's round area)
  function alertMenu(ll) {
    if (!tonightArea) return;
    const pt = [+ll.lat.toFixed(4), +ll.lng.toFixed(4)];
    const box = document.createElement("div");
    box.className = "lt-alert";
    box.innerHTML = `<b>🔔 Santa's nearby alerts</b><div class="lt-alert-msg">Get a notification as Santa gets close to this spot tonight.</div>`
      + `<button type="button" class="btn green">Notify me here</button>`;
    // closeOnClick off: lifting the finger after a long press can count as a tap, which would close it straight away
    const pop = new maplibregl.Popup({ maxWidth: "260px", className: "lt-popup", focusAfterOpen: false, closeOnClick: false }).setLngLat(ll).setDOMContent(box).addTo(lmap);
    const msg = box.querySelector(".lt-alert-msg"), go = box.querySelector("button");
    if (navigator.vibrate) navigator.vibrate(30);
    go.onclick = async () => {
      if (isIOSDevice && !isStandalone()) {
        msg.innerHTML = "On iPhone, alerts work once Track Huntingdon Santa is on your Home Screen: tap <b>📲 Install Web App</b> at the bottom, open it from your Home Screen, then try again.";
        go.remove(); return;
      }
      if (!canPush) { msg.textContent = "Sorry, this browser can't show notifications."; go.remove(); return; }
      go.disabled = true; msg.textContent = "Turning alerts on…";
      try {
        const reg = await swReady();
        if ((await Notification.requestPermission()) !== "granted") {
          msg.textContent = "Notifications are switched off for this site. Turn them on in your browser or phone settings, then try again.";
          go.disabled = false; return;
        }
        const sub = (await reg.pushManager.getSubscription()) || (await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: b64(S.vapidPublicKey) }));
        const street = await streetAt(pt);
        const res = await fetch("/api/push.php", { method: "POST", body: new URLSearchParams({ action: "subscribe", subscription: JSON.stringify(sub), area: tonightArea, lat: pt[0], lon: pt[1], street }) });
        const j = await res.json().catch(() => ({}));
        if (!j.ok) throw new Error(j.message || "failed");
        try {
          localStorage.setItem("santa-alerts", tonightArea); localStorage.setItem("santa-point", JSON.stringify(pt));
          localStorage.setItem("santa-point-area", tonightArea);
          if (street) localStorage.setItem("santa-street", street); else localStorage.removeItem("santa-street");
        } catch (_) { /* ignore */ }
        track("alerts_map");
        msg.textContent = `Done! We'll let you know as Santa gets near${street ? " " + street : " here"}.`;
        go.remove(); setTimeout(() => pop.remove(), 4000);
        renderAlerts(); renderRounds();
      } catch (err) {
        msg.textContent = "Sorry, alerts couldn't be turned on. Please try again later."; go.disabled = false;
      }
    };
  }
  function startOwnMap() {
    loading.classList.remove("done");
    loadMapLib().then(() => {
      if (!lmap) makeOwnMap();
      $("lt-me").hidden = false;
      setTimeout(() => lmap.resize(), 700); // after the panel's expand animation
      return mapReady;
    }).then(pollSleigh).catch(() => {
      loading.classList.add("done");
      showNote("Couldn't load the map. Check your connection and tap Track Santa again.");
    });
  }
  function stopOwnMap() { clearTimeout(pollTimer); pollTimer = null; setWhere(""); stopMe(); $("lt-me").hidden = true; if (typeof stopWorld === "function") stopWorld(); }
  // ---- "How far is Santa from me?" (location stays on this phone; nothing is sent to us) ----
  let meWatch = null, mePos = null, meMarker = null, meFitted = false;
  const crow = (a, b) => { const r = Math.PI / 180, x = (b[1] - a[1]) * r * Math.cos(((a[0] + b[0]) / 2) * r), y = (b[0] - a[0]) * r; return 6371000 * Math.hypot(x, y); };
  function meText() {
    const t = $("lt-me-text");
    if (!mePos) return;
    if (!lastPos) { t.textContent = "You're the blue dot. Santa will appear on the map when he sets off."; return; }
    const m = crow(mePos, lastPos);
    t.textContent = m < 1000 ? `🎅 Santa is about ${m < 100 ? "less than 100" : Math.round(m / 50) * 50} m from you (as Rudolph flies 🦌).`
      : `🎅 Santa is about ${(m / 1609).toFixed(1)} miles from you (as Rudolph flies 🦌).`;
  }
  function stopMe() {
    if (meWatch !== null) navigator.geolocation.clearWatch(meWatch);
    meWatch = null; mePos = null; meFitted = false;
    if (meMarker) meMarker.remove();
    $("lt-me-btn").textContent = "📍 How far is Santa from me?"; $("lt-me-text").textContent = "";
  }
  $("lt-me-btn").onclick = () => {
    if (meWatch !== null) { stopMe(); return; }
    if (!navigator.geolocation) { $("lt-me-text").textContent = "Sorry, this browser can't find your location."; return; }
    $("lt-me-btn").textContent = "Stop showing my location"; $("lt-me-text").textContent = "Finding you…";
    meWatch = navigator.geolocation.watchPosition((pos) => {
      mePos = [pos.coords.latitude, pos.coords.longitude];
      if (!meMarker) { const el = document.createElement("div"); el.className = "lt-me-dot"; el.title = "You"; meMarker = new maplibregl.Marker({ element: el }); }
      meMarker.setLngLat([mePos[1], mePos[0]]).addTo(lmap);
      if (!meFitted) { // first fix: show both of you
        meFitted = true; follow = false; track("map_me");
        const b = new maplibregl.LngLatBounds([mePos[1], mePos[0]], [mePos[1], mePos[0]]);
        if (lastPos) b.extend([lastPos[1], lastPos[0]]);
        lmap.fitBounds(b, { padding: 70, maxZoom: 16, duration: 800 });
      }
      meText();
    }, (err) => {
      const msg = err.code === 1 ? "Location is switched off for this site. Allow it in your browser or phone settings to see how far Santa is."
        : "Sorry, we couldn't find your location. Try again outside or with Wi-Fi on.";
      stopMe(); $("lt-me-text").textContent = msg;
    }, { enableHighAccuracy: true, maximumAge: 15000, timeout: 20000 });
  };
  function showNote(text) { const n = $("lt-note"); n.textContent = text; n.hidden = !text; }
  let lastMoveAt = 0, moveDur = 900;
  function moveSanta(to) {
    const from = santaMarker.getLngLat(), t0 = performance.now();
    // glide over about the time between positions (up to 8 s), so he moves smoothly instead of jumping
    const dur = Math.max(900, Math.min(8000, lastMoveAt ? t0 - lastMoveAt : 900)); lastMoveAt = t0; moveDur = dur;
    cancelAnimationFrame(anim);
    const step = (t) => {
      const k = Math.min(1, (t - t0) / dur), e = k;
      santaMarker.setLngLat([from.lng + (to[1] - from.lng) * e, from.lat + (to[0] - from.lat) * e]);
      if (k < 1) anim = requestAnimationFrame(step);
    };
    anim = requestAnimationFrame(step);
  }
  // Before the set-off time the map shows tonight's village or town, not the sleigh (it may still be on its way
  // there, and people would say Santa's in the wrong place). Bounds: the round's drawn route, else its outline,
  // else its areaPoints.
  let areaFitted = false, trailNight = 0, setOffT = 0; // trailNight: the set-off time of the round on the map
  // When the sleigh actually set off (same test as the NAS's "Santa's set off" post): the first ~90 s stretch with
  // 15 m+ moved at 0.5-10 mph and no van-fast point. 0 if not yet.
  function setOffAt(pts) {
    const m = (a, b) => { const r = Math.PI / 180, x = (b[1] - a[1]) * r * Math.cos(a[0] * r), y = (b[0] - a[0]) * r; return 6371000 * Math.hypot(x, y); };
    for (let i = 1; i < pts.length; i++) {
      let j = i; while (j > 0 && pts[i][2] - pts[j - 1][2] <= 90) j--;
      const a = pts[j], b = pts[i], dt = b[2] - a[2];
      if (dt < 20) continue;
      const moved = m(a, b), v = moved / dt, fast = pts.slice(j, i + 1).some((p) => p[3] != null && p[3] > 4.47);
      if (moved >= 15 && v >= 0.22 && v <= 4.47 && !fast) return a[2];
    }
    return 0;
  }
  function areaBounds(area) {
    const base = baseArea(area), pts = [];
    const grab = (x) => { if (Array.isArray(x) && x.length === 2 && typeof x[0] === "number") pts.push(x); else if (Array.isArray(x)) x.forEach(grab); };
    for (const [name, v] of Object.entries(M.routes || {})) if (baseArea((S.routeToRound || {})[name] || name) === base) grab(v);
    if (!pts.length) for (const [name, v] of Object.entries(M.outlines || {})) {
      const to = (S.outlineToArea || {})[name] || name;
      if (typeof to === "string" && baseArea(to) === base) grab(v);
    }
    if (!pts.length) grab((S.areaPoints || {})[base] || []);
    if (!pts.length) return null;
    const lats = pts.map((p) => p[0]), lons = pts.map((p) => p[1]), pad = pts.length < 3 ? 0.006 : 0.001;
    return [[Math.min(...lons) - pad, Math.min(...lats) - pad], [Math.max(...lons) + pad, Math.max(...lats) + pad]];
  }
  function fitArea(instant) {
    const b = tonightArea && areaBounds(tonightArea);
    if (b) lmap.fitBounds(b, { padding: 30, maxZoom: 16, duration: instant ? 0 : 800 });
    return !!b;
  }
  function showSleigh(d) {
    mapLoaded();
    if (d && d.finished) { roundFinished(); return; }
    if (!d || !d.open) { showNote("The live map isn't open right now."); return; }
    if (d.now) clockSkew = d.now - Date.now() / 1000;
    if (d.area) tonightArea = baseArea(d.area);
    serverWhere = d.where || serverWhere;
    // A new round night (e.g. the app was left open since yesterday): start with a clean map
    if (d.start && trailNight && d.start !== trailNight) {
      allPts = []; lastPos = null; firstFix = true; areaFitted = false; placeName = ""; placeAt = null; setOffT = 0;
      lmap.getSource("trail").setData(lineData([]));
      santaMarker.remove(); startFlag.remove(); flagShown = false; if (santaPopup) santaPopup.remove();
    }
    if (d.start) trailNight = d.start;
    const lastT = allPts.length ? allPts[allPts.length - 1][2] : 0;
    allPts.push(...(d.points || []).filter((p) => p[2] > lastT));
    const pts = allPts;
    // Set off early? Moving at sleigh pace (0.5-10 mph, 15 m+ over ~90 s, nothing van-fast) counts as started
    if (!setOffT) setOffT = setOffAt(pts);
    const preStart = d.start && d.now < d.start && !setOffT;
    if (preStart || !pts.length) {
      if (!areaFitted) areaFitted = fitArea(true);
      showNote(preStart ? `Santa's location will show here from ${clockAt(d.start * 1000)}` : "Santa's location will show here when he sets off");
      setWhere(preStart ? `🎅 Santa sets off at ${clockAt(d.start * 1000)}.` : "");
      return;
    }
    const last = [pts[pts.length - 1][0], pts[pts.length - 1][1]];
    // The trail and start flag begin at the set-off time (not the drive to the start point). The last point
    // before it counts as the start too, in case the sleigh was parked there and only moved later.
    const trailFrom = setOffT && (!d.start || setOffT < d.start) ? setOffT : d.start;
    let from = trailFrom ? pts.findIndex((p) => p[2] >= trailFrom) : 0;
    if (from > 0) from -= 1;
    if (from >= 0) {
      const ll = pts.slice(from).map((p) => [p[0], p[1]]);
      lmap.getSource("trail").setData(lineData(ll));
      startFlag.setLngLat([ll[0][1], ll[0][0]]);
      if (!flagShown) { startFlag.addTo(lmap); flagShown = true; }
    }
    if (firstFix) {
      firstFix = false;
      santaMarker.setLngLat([last[1], last[0]]).addTo(lmap);
      lmap.jumpTo({ center: [last[1], last[0]], zoom: 14 }); // Tom picked 14 on 14 Dec (15 looked one level too close)
    } else if (!lastPos || lastPos[0] !== last[0] || lastPos[1] !== last[1]) {
      moveSanta(last);
      if (follow) lmap.easeTo({ center: [last[1], last[0]], duration: moveDur, easing: (x) => x });
    }
    lastPos = last;
    meText();
    // in words, if the NAS's description is about this position (within 2 minutes)
    const lastPt = pts[pts.length - 1];
    setWhere(serverWhere && serverWhere.text && Math.abs(lastPt[2] - serverWhere.t) < 120 ? `🎅 Santa is ${serverWhere.text}.` : "");
    fillSantaPopup(true);
    const mins = Math.floor(((d.now || Date.now() / 1000) - pts[pts.length - 1][2]) / 60);
    showNote(mins >= 3 ? `Santa's position last updated ${mins} minutes ago` : "");
  }
  // a random code for this page load only (not stored anywhere on the phone), so the admin page can count viewers
  const viewerId = Math.random().toString(36).slice(2, 12).padEnd(10, "0"); let hbAt = 0;
  // Safety net (15 Dec): if our feed fails 3 times running (e.g. the host refusing with 429), this phone switches to GreenAlp
  let pollFails = 0;
  function fallBackToGreenAlp() {
    stopOwnMap(); OWN = false; mapBox.classList.remove("own"); pollFails = 0;
    if (!iframe.getAttribute("src")) setMapSrc(S.trackerMap);
    track("map_fallback");
  }
  async function pollSleigh() {
    clearTimeout(pollTimer);
    if (!panel.classList.contains("open") || mapBox.hidden) { pollTimer = null; return; }
    if (!document.hidden) {
      try {
        if (pollFails >= 3) { fallBackToGreenAlp(); return; }
        const since = allPts.length ? allPts[allPts.length - 1][2] : 0;
        const hb = Date.now() - hbAt > 60e3 ? ((hbAt = Date.now()), "&hb=" + viewerId) : ""; // "watching now" count, once a minute
        const r = await fetch("/api/sleigh.php?action=live" + (since ? "&since=" + since : "") + hb, { cache: "no-store" });
        if (!r.ok) throw new Error(r.status);
        showSleigh(await r.json()); pollFails = 0;
      } catch (_) { pollFails++; mapLoaded(); } // keep showing the last position; 3 in a row -> GreenAlp
    }
    pollTimer = setTimeout(pollSleigh, 4e3); // every 4 s (Tom, 15 Dec 19:20; 12 s if the host struggles again; the fallback covers failures)
  }
  document.addEventListener("visibilitychange", () => { if (OWN && !document.hidden && lmap && pollTimer) pollSleigh(); });
  // Compass button: turn the map back to north up
  window.northUp = () => {
    if (!OWN) { window.reloadIframe(); return; }
    if (lmap) lmap.easeTo({ bearing: 0, pitch: 0, duration: 500 });
  };
  // Title, recentre and north-up buttons: back to Santa, and follow him again
  window.centreMap = () => {
    if (!OWN) { window.reloadIframe(); return; }
    follow = true;
    if (worldMode) { worldTick(true); return; }
    if (lmap && !lastPos) { fitArea(false); return; } // before he sets off: back to the village
    if (lmap && lastPos) lmap.easeTo({ center: [lastPos[1], lastPos[0]], zoom: Math.max(lmap.getZoom(), 14), duration: 800 });
  };

  // ---- Christmas Eve: Santa "flies around the world", following midnight westwards (just for fun, not tracking) ----
  // From noon UK time on 24 Dec (when it's midnight at the date line) until noon on Christmas Day. His longitude is
  // wherever it's midnight right now; the latitude and place names come from a made-up list of stops.
  const WORLD = [[178, -18, "Fiji"], [174.8, -41, "New Zealand"], [151, -33.9, "Australia"], [139.7, 35.7, "Japan"], [127, 37.5, "Korea"],
    [116.4, 39.9, "China"], [103.8, 1.35, "Singapore"], [77.2, 28.6, "India"], [55.3, 25.2, "the Middle East"], [37.6, 55.7, "Russia"],
    [31.2, 30, "Egypt"], [18, 59.3, "Scandinavia"], [13.4, 52.5, "Germany"], [2.35, 48.85, "France"], [-0.18, 52.33, "Huntingdon"],
    [-6.3, 53.35, "Ireland"], [-22, 64, "Iceland"], [-43.2, -22.9, "Brazil"], [-58.4, -34.6, "Argentina"], [-74, 40.7, "New York"],
    [-79.4, 43.7, "Canada"], [-87.6, 41.9, "Chicago"], [-99.1, 19.4, "Mexico"], [-104.9, 39.7, "the Rocky Mountains"],
    [-118.2, 34, "California"], [-149.9, 61.2, "Alaska"], [-157.8, 21.3, "Hawaii"], [-171.7, -13.8, "Samoa"]];
  const eveRound = () => rounds.find((r) => r.special);
  const worldSetOff = () => { const r = eveRound(); return r ? Date.UTC(+r.date.slice(0, 4), +r.date.slice(5, 7) - 1, +r.date.slice(8, 10), 12) : 0; };
  function worldNow() { // Christmas Eve (all day, UK) until noon on Christmas Day
    const r = eveRound(); if (!r) return false;
    const n = now().getTime(), t = todayIso();
    return t === r.date || (n >= worldSetOff() && n < worldSetOff() + 24 * 3600e3);
  }
  function worldAt(lon) { // [lat, lon, place] on the made-up route where it's midnight at this longitude
    if (lon >= WORLD[0][0]) return [WORLD[0][1], lon, WORLD[0][2]];
    for (let i = 0; i < WORLD.length - 1; i++) {
      const [a, b] = [WORLD[i], WORLD[i + 1]];
      if (lon <= a[0] && lon >= b[0]) { const f = (a[0] - lon) / (a[0] - b[0]); return [a[1] + (b[1] - a[1]) * f, lon, f < 0.5 ? a[2] : b[2]]; }
    }
    const z = WORLD[WORLD.length - 1]; return [z[1], lon, z[2]];
  }
  let worldTimer = 0, worldMode = false;
  function openWorld() {
    worldMode = true; OWN = true; mapBox.classList.add("own");
    if (iframe.getAttribute("src")) { iframe.removeAttribute("src"); loadedOnce = false; }
    loading.classList.remove("done");
    loadMapLib().then(() => {
      if (!lmap) makeOwnMap();
      setTimeout(() => lmap.resize(), 700);
      return mapReady;
    }).then(() => {
      mapLoaded(); startFlag.remove(); flagShown = false; $("lt-me").hidden = true;
      santaMarker.setPopup(null);
      lmap.jumpTo({ zoom: 1.6, center: [0, 30] });
      worldTick(true);
      clearInterval(worldTimer); worldTimer = setInterval(() => worldTick(false), 3000);
    }).catch(() => { loading.classList.add("done"); showNote("Couldn't load the map. Check your connection and try again."); });
  }
  function worldTick(first) {
    const h = (now().getTime() - worldSetOff()) / 3600e3;
    let pos, text, path = [];
    if (h < 0) {
      pos = [84, 0];
      const left = Math.ceil(-h);
      text = left > 1 ? `🎅 Santa's at the North Pole loading his sleigh. He sets off around the world at noon, in about ${left} hours!`
        : "🎅 Santa's at the North Pole loading his sleigh. He sets off at noon!";
    } else if (h >= 24) {
      pos = [84, 0]; text = "🎅 Santa's home at the North Pole having a well-earned rest. Merry Christmas from Huntingdon Santa!";
    } else {
      const lon = 180 - 15 * h, here = worldAt(lon);
      for (let l = 180; l > lon; l -= 1) { const w = worldAt(l); path.push([w[1], w[0]]); }
      path.push([lon, here[0]]);
      pos = [here[0], lon];
      text = here[2] === "Huntingdon" ? "🎅 Santa's over Huntingdon right now! Time for bed, everyone: he won't come until you're asleep! 😴"
        : `🎅 Santa's delivering presents over ${here[2]}, where it's just about midnight. Merry Christmas!`;
    }
    lmap.getSource("trail").setData(lineData(path.map((p) => [p[1], p[0]])));
    santaMarker.setLngLat([pos[1], pos[0]]).addTo(lmap);
    if (first) lmap.jumpTo({ center: [pos[1], Math.max(-40, Math.min(60, pos[0]))], zoom: 1.6 });
    else if (follow) lmap.easeTo({ center: [pos[1], Math.max(-40, Math.min(60, pos[0]))], duration: 1000 });
    showNote(text); setWhere(text);
  }
  function stopWorld() { clearInterval(worldTimer); worldTimer = 0; worldMode = false; }

  // The live map only opens on round nights from 10 minutes before the start until 8:35pm. Any other time,
  // Track Santa shows a message instead (admins can test the map from the admin area).
  function restingText() {
    const t = todayIso(), first = rounds[0];
    const tonight = rounds.find((r) => r.date === t && !r.special), next = rounds.find((r) => r.date > t);
    const nextText = !next ? "That was the last round this year. See you next December!"
      : next.special ? "Next stop: all around the world on Christmas Eve!"
      : `His next round is <b>${baseArea(next.area)}</b> on ${longDate(next.date)}, from ${clock(startOf(next))}.`;
    if (tonight) {
      const n = now().getTime();
      if (n < mapOpensMs(tonight)) return `⏰ Tonight's round is <b>${baseArea(tonight.area)}</b>. The live map opens at ${clockAt(mapOpensMs(tonight))}, just before Santa sets off at ${clock(startOf(tonight))}.`;
      if (n >= mapClosesMs(tonight)) return `🎅 Santa's finished tonight's round in <b>${baseArea(tonight.area)}</b>. ${nextText}`
        + `<br><br>📸 <b>Did you see Santa?</b> <a href="/gallery/?round=${encodeURIComponent(baseArea(tonight.area))}#share">Share your photo</a>`
        + (roundPage(tonight) ? ` · <a href="${roundPage(tonight)}">See tonight's journey</a>` : "");
      return "";
    }
    if (worldNow()) return ""; // Christmas Eve: the "around the world" map instead
    if (t < first.date) return `🎅 Santa's still at the North Pole getting ready! His first round is <b>${baseArea(first.area)}</b> on ${longDate(first.date)}, from ${clock(startOf(first))}.`;
    if (!next) return `🎅 Santa's back at the North Pole for a well-earned rest. See you next December!`;
    if (next.special) return `😴 Santa's resting tonight, ready for his big night on Christmas Eve!`;
    return `😴 Santa's resting tonight. ${nextText}`;
  }
  // Called every minute: if the map is open when it should close (8:35pm), swap to the message (and vice versa)
  function refreshTracker() {
    if (!panel.classList.contains("open")) return;
    const resting = restingText();
    if (resting !== $("resting-text").innerHTML || (!resting) !== $("resting").hidden) setTracker(true, true);
  }
  function setTracker(open, quiet, noScroll) {
    const resting = open ? restingText() : "";
    $("resting").hidden = !resting;
    $("resting-text").innerHTML = resting;
    mapBox.hidden = !!resting;
    if (resting && iframe.getAttribute("src")) { iframe.removeAttribute("src"); loadedOnce = false; mapBox.classList.remove("ready"); } // stop the map
    if (open && !quiet) track(resting ? "map_resting" : "map_open");
    if (open && !resting) (worldNow() ? openWorld() : openLiveMap()); else stopOwnMap(); // world map, our map or GreenAlp
    panel.classList.toggle("open", open);
    panel.inert = !open; // closed map: hidden from screen readers and can't be tabbed into
    trackBtn.setAttribute("aria-expanded", String(open));
    $("track-label").innerHTML = trackLabel(open);
    if (open && !resting && !noScroll) setTimeout(showWholeMap, 650); // after the expand animation (not when it opened by itself)
    else setShareOpen(false);
  }
  // While the live map is open on a round night the button says so plainly (Tom 15 Dec: some people missed the button)
  const liveNow = () => { const t = todayIso(), r = rounds.find((x) => x.date === t && !x.special); return !!r && mapOpenNow(r); };
  const trackLabel = (open) => (open ? "Hide live map" : liveNow() ? '<span class="live-tag">LIVE</span> Where\'s Santa now?' : "Track Santa live");
  trackBtn.onclick = () => {
    const open = !panel.classList.contains("open");
    if (!open) try { sessionStorage.setItem("santa-map-closed", todayIso()); } catch (_) { /* ignore */ }
    setTracker(open);
    if (!open) setTimeout(whereClosed, 300); // keep showing where he is after closing the map
  };
  // "🎅 Santa is on …" with the map CLOSED (Tom, 15 Dec): a tiny plain file the server fills only while the map is open to the
  // public, fetched once a minute, only during a live round and only while the map is closed (open map: the map does it).
  // The round's been closed early: hide the live map and show "Santa's finished" instead (map panel open or not)
  function roundFinished() {
    const t = isoOf(new Date());
    if (finishedOn === t) return;
    finishedOn = t; stopOwnMap();
    const w = $("lt-where"); w.textContent = ""; w.hidden = true;
    setTracker(panel.classList.contains("open"), true, true);
  }
  async function whereClosed() {
    if (document.hidden || finishedOn === isoOf(new Date())) return;
    const r = rounds.find((x) => x.date === todayIso() && !x.special);
    if (!r || now().getTime() < mapOpensMs(r) || now().getTime() >= atMs(r, S.trackerClosesAt || "20:35")) return;
    try {
      const j = await (await fetch("/sleigh-where.json?m=" + Math.floor(Date.now() / 60000), { cache: "no-store" })).json();
      if (j && j.finished && j.date === isoOf(new Date())) { roundFinished(); return; }
      if (panel.classList.contains("open")) return;
      const fresh = j && j.text && j.date === isoOf(new Date()) && Date.now() / 1000 - j.t < 300;
      const w = $("lt-where"); w.textContent = fresh ? `🎅 Santa is ${j.text}.` : ""; w.hidden = !fresh;
    } catch (_) { /* not important */ }
  }
  setInterval(whereClosed, 60e3); setTimeout(whereClosed, 3000);
  // On a round night, while the map is open, it opens by itself (unless they closed it during this visit)
  function autoOpenMap() {
    let closed = ""; try { closed = sessionStorage.getItem("santa-map-closed") || ""; } catch (_) { /* ignore */ }
    // auto-open switched off 15 Dec 19:05: every visitor polling made the host return 429 Too Many Requests
    if (false && liveNow() && closed !== todayIso() && !panel.classList.contains("open")) { setTracker(true, true, true); track("map_auto"); }
    if (!panel.classList.contains("open")) $("track-label").innerHTML = trackLabel(false);
  }

  // Enter/Space on the map's div buttons
  document.querySelectorAll("#live-tracker-container [role=button]").forEach((b) =>
    b.addEventListener("keydown", (e) => { if (e.key === "Enter" || e.key === " ") { e.preventDefault(); b.click(); } }));

  // Share menu in the map's bottom-left corner
  const shareWrap = $("lt-share"), shareToggle = $("lt-share-toggle");
  const shareItems = [...shareWrap.querySelectorAll(".lt-share-item")];
  const fullText = `${S.shareText} ${S.shareUrl}`, enc = encodeURIComponent;
  const shareLinks = {
    facebook: "https://www.facebook.com/sharer/sharer.php?u=" + enc(S.shareUrl),
    whatsapp: "https://wa.me/?text=" + enc(fullText),
    x: "https://x.com/intent/tweet?text=" + enc(S.shareText) + "&url=" + enc(S.shareUrl),
    email: "mailto:?subject=" + enc("I'm tracking Huntingdon Santa!") + "&body=" + enc(fullText),
  };
  shareItems.forEach((el) => { if (shareLinks[el.dataset.share]) el.href = shareLinks[el.dataset.share]; });
  function setShareOpen(open) {
    shareWrap.classList.toggle("is-open", open);
    shareToggle.setAttribute("aria-expanded", String(open));
    shareItems.forEach((el, i) => (el.style.transitionDelay = open ? (shareItems.length - 1 - i) * 30 + "ms" : "0ms"));
  }
  shareToggle.addEventListener("click", (e) => { e.stopPropagation(); setShareOpen(!shareWrap.classList.contains("is-open")); });
  document.addEventListener("click", (e) => { if (!shareWrap.contains(e.target)) setShareOpen(false); });
  document.addEventListener("keydown", (e) => { if (e.key === "Escape") setShareOpen(false); });

  let toastTimer;
  function toast(msg) {
    const t = $("lt-toast");
    t.textContent = msg; t.classList.add("is-visible");
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => t.classList.remove("is-visible"), 3500);
  }
  function copy(text) {
    if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(text);
    return new Promise((resolve, reject) => {
      const ta = document.createElement("textarea");
      ta.value = text; ta.style.position = "fixed"; ta.style.opacity = "0";
      document.body.appendChild(ta); ta.select();
      try { document.execCommand("copy") ? resolve() : reject(); } catch (err) { reject(err); }
      ta.remove();
    });
  }
  const isTouch = matchMedia("(pointer: coarse)").matches;
  shareItems.forEach((el) => el.addEventListener("click", (e) => {
    const kind = el.dataset.share;
    if (kind === "facebook") {
      // Facebook won't take pre-written text, so copy it ready to paste
      copy(fullText).then(() => toast("Message copied, paste it into your Facebook post")).catch(() => {});
    } else if (kind === "instagram" || kind === "tiktok") {
      e.preventDefault();
      const name = kind === "instagram" ? "Instagram" : "TikTok";
      if (isTouch && navigator.share) navigator.share({ title: "Huntingdon Santa", text: S.shareText, url: S.shareUrl }).catch(() => {});
      else copy(fullText).then(() => toast(`Copied! Paste it into your ${name} post or story`)).catch(() => toast("Share this link: " + S.shareUrl));
    } else if (kind === "copy") {
      e.preventDefault();
      copy(fullText).then(() => toast("Link copied!")).catch(() => toast("Share this link: " + S.shareUrl));
    }
    setTimeout(() => setShareOpen(false), 150);
  }));

  // Scroll so the whole map, including its buttons, sits above the bottom tab bar
  function showWholeMap() {
    const room = innerHeight - document.querySelector(".tabs").offsetHeight - 12;
    const r = mapBox.getBoundingClientRect();
    const y = r.height > room ? scrollY + r.top - 8 : scrollY + r.bottom - room;
    if (y > scrollY + 1 || r.top < 0) scrollTo({ top: Math.max(0, y), behavior: "smooth" });
  }
  // "Track Santa" tab: back to the top (logo, tonight's round, Track button). If the map is open
  // and the page top would hide part of it, scroll just far enough to show the whole map instead.
  document.querySelector('.tabs a[href="#home"]').addEventListener("click", (e) => {
    e.preventDefault();
    if (!panel.classList.contains("open")) { scrollTo({ top: 0, behavior: "smooth" }); return; }
    const room = innerHeight - document.querySelector(".tabs").offsetHeight - 12;
    if (scrollY + mapBox.getBoundingClientRect().bottom <= room) scrollTo({ top: 0, behavior: "smooth" });
    else showWholeMap();
  });

  // Opening the app at …/#track shows the map straight away
  if (location.hash === "#track") setTracker(true);
  else autoOpenMap();
  setInterval(autoOpenMap, 60e3); // e.g. the page was already open when the map opened at 6pm

  // ---- pick up a newer version of the site by itself ----
  // Every publish stamps app.js?v=STAMP in the page and "santa-STAMP" in sw.js. When the app comes back onto the
  // screen (e.g. left open on the Home Screen since yesterday) and sw.js is newer, reload, with the live map open
  // again if it was. Never while someone's using it, so nothing they're typing is lost.
  const myStamp = (((document.querySelector('script[src*="app.js"]') || {}).src || "").match(/[?&]v=(\d+)/) || [])[1] || "";
  let updateChecked = Date.now();
  document.addEventListener("visibilitychange", async () => {
    if (document.hidden || !myStamp || Date.now() - updateChecked < 60e3) return;
    updateChecked = Date.now();
    try {
      const m = (await (await fetch("/sw.js?check=" + Date.now(), { cache: "no-store" })).text()).match(/santa-(\d{12})/);
      if (!m || m[1] <= myStamp) return;
      if (panel.classList.contains("open")) history.replaceState(null, "", location.pathname + location.search + "#track");
      location.reload();
    } catch (_) { /* offline: try next time */ }
  });

  // ---- share ----
  let pageToastTimer;
  function pageToast(msg) {
    const t = $("page-toast");
    t.textContent = msg; t.classList.add("is-visible");
    clearTimeout(pageToastTimer);
    pageToastTimer = setTimeout(() => t.classList.remove("is-visible"), 3000);
  }
  async function shareApp() {
    track("share");
    const text = "Find out when Santa's sleigh visits your street, and track him live 🎅";
    if (navigator.share) {
      try { await navigator.share({ title: "Huntingdon Santa", text, url: S.shareUrl }); } catch (_) { /* cancelled */ }
      return;
    }
    copy(`${text} ${S.shareUrl}`).then(() => pageToast("Link copied, paste it anywhere to share")).catch(() => pageToast("Share this link: " + S.shareUrl));
  }
  $("share-btn").onclick = shareApp;

  // ---- Install tab: one-tap install where the browser allows it (Android, Chrome/Edge on computers),
  //      otherwise a card with the steps (iPhone). Inside the installed app it becomes a Share tab. ----
  const tab = $("tab-install"), sheet = $("install-sheet");
  const ua = navigator.userAgent || "";
  const isIOS = /iphone|ipad|ipod/i.test(ua) || (navigator.platform === "MacIntel" && navigator.maxTouchPoints > 1);
  const installed = () => matchMedia("(display-mode: standalone)").matches || navigator.standalone === true;
  let installEvt = null;
  function setTab(kind) {
    tab.dataset.kind = kind;
    tab.innerHTML = kind === "install" ? "📲<span>Install Web App</span>" : "📤<span>Share</span>";
    tab.setAttribute("aria-label", kind === "install" ? "Install the app" : "Share the app");
  }
  setTab(installed() ? "share" : "install");
  window.addEventListener("beforeinstallprompt", (e) => { e.preventDefault(); installEvt = e; });
  window.addEventListener("appinstalled", () => {
    installEvt = null; sheet.hidden = true; setTab("share"); track("install");
    pageToast("Installed! Look for Track Huntingdon Santa on your home screen 🎅");
  });
  sheet.addEventListener("click", (e) => { if (e.target === sheet || e.target.closest(".sheet-close")) sheet.hidden = true; });
  document.addEventListener("keydown", (e) => { if (e.key === "Escape") sheet.hidden = true; });
  function installSteps() {
    if (isIOS) return `<ol><li>Open this page in <b>Safari</b>.</li>
      <li>Tap the <b>Share</b> button <span class="ios-share">⬆</span> (bottom of the screen, or top on iPad).</li>
      <li>Scroll down and tap <b>Add to Home Screen</b>, then <b>Add</b>.</li></ol>`;
    if (/android/i.test(ua)) return `<ol><li>Tap the <b>⋮</b> menu at the top right of Chrome.</li>
      <li>Tap <b>Add to Home screen</b> or <b>Install app</b>, then <b>Install</b>.</li></ol>`;
    return `<ol><li>In <b>Chrome</b> or <b>Edge</b>, click the install icon at the right-hand end of the address bar, or open the <b>⋮</b> menu and choose <b>Install</b>.</li>
      <li>In other browsers, bookmark this page instead.</li></ol>`;
  }
  tab.onclick = async () => {
    if (tab.dataset.kind === "share") { shareApp(); return; }
    if (installEvt) { // the browser's own install prompt
      const evt = installEvt; installEvt = null;
      evt.prompt();
      try { if ((await evt.userChoice).outcome === "accepted") setTab("share"); } catch (_) { /* ignore */ }
      return;
    }
    $("install-steps").innerHTML = installSteps();
    sheet.hidden = false;
  };
  // The other pages' "Install Web App" tab links to /#install: show the steps here
  if (location.hash === "#install") { if (installed()) shareApp(); else { $("install-steps").innerHTML = installSteps(); sheet.hidden = false; } }

  // ---- gentle snow ----
  (function snow() {
    const c = $("snow"); if (!c.getContext || matchMedia("(prefers-reduced-motion: reduce)").matches) return;
    const ctx = c.getContext("2d"); let w, h, flakes;
    const size = () => { w = c.width = innerWidth; h = c.height = innerHeight;
      flakes = Array.from({ length: Math.min(70, Math.floor(w / 12)) }, () => ({ x: Math.random() * w, y: Math.random() * h, r: 1 + Math.random() * 2.5, s: .3 + Math.random() * .8, d: Math.random() * 6 })); };
    size(); addEventListener("resize", size);
    (function frame(t) {
      ctx.clearRect(0, 0, w, h); ctx.fillStyle = "rgba(255,255,255,.8)";
      for (const f of flakes) {
        f.y += f.s; f.x += Math.sin(t / 1500 + f.d) * .3;
        if (f.y > h) { f.y = -5; f.x = Math.random() * w; }
        ctx.beginPath(); ctx.arc(f.x, f.y, f.r, 0, 7); ctx.fill();
      }
      requestAnimationFrame(frame);
    })(0);
  })();

  // ---- "Please be kind to our volunteers" box + full disclaimer pop-up (text in data.js) ----
  const kindSheet = $("disclaimer-sheet");
  $("kind-text").textContent = S.kindMessage || "";
  const disclaimer = [].concat(S.disclaimer || []).filter(Boolean);
  // plain text, with "- " for bullet points and **bold**
  const fmt = (t) => String(t).replace(/[&<>]/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;" })[c]).replace(/\*\*(.+?)\*\*/g, "<b>$1</b>");
  let discHtml = "", inList = false;
  for (const p of disclaimer) {
    const bullet = /^- /.test(p);
    if (bullet && !inList) { discHtml += "<ul>"; inList = true; }
    if (!bullet && inList) { discHtml += "</ul>"; inList = false; }
    discHtml += bullet ? `<li>${fmt(p.slice(2))}</li>` : `<p>${fmt(p)}</p>`;
  }
  if (inList) discHtml += "</ul>";
  $("disclaimer-text").innerHTML = discHtml;
  if (S.disclaimerTitle) $("disclaimer-title").textContent = S.disclaimerTitle;
  $("disclaimer-share").onclick = shareApp;
  $("kind-more").hidden = !disclaimer.length;
  $("kind-more").onclick = () => { track("kind_more"); kindSheet.hidden = false; kindSheet.querySelector(".sheet-card").scrollTop = 0; };
  kindSheet.addEventListener("click", (e) => { if (e.target === kindSheet || e.target.closest(".sheet-close")) kindSheet.hidden = true; });
  document.addEventListener("keydown", (e) => { if (e.key === "Escape") kindSheet.hidden = true; });

  // ---- "💡 Top tips" button (under Track Santa, next to Planned roads) + pop-up (text in data.js) ----
  const tipsSheet = $("tips-sheet"), tips = [].concat(S.topTips || []).filter((t) => t && t.title);
  $("tips-more").hidden = !tips.length;
  if (S.topTipsTitle) $("tips-title").textContent = `💡 ${S.topTipsTitle}`;
  $("tips-list").innerHTML = tips.map((t) => {
    const title = t.link ? `<a href="${esc(t.link)}" class="tip-link">${esc(t.title)}</a>` : esc(t.title);
    return `<li><b>${title}</b>${t.text ? ` <span>${esc(t.text)}</span>` : ""}</li>`;
  }).join("");
  $("tips-more").onclick = () => { track("tips_open"); tipsSheet.hidden = false; tipsSheet.querySelector(".sheet-card").scrollTop = 0; };
  $("tips-share").onclick = shareApp;
  tipsSheet.addEventListener("click", (e) => {
    if (e.target === tipsSheet || e.target.closest(".sheet-close") || e.target.closest(".tip-link")) tipsSheet.hidden = true; // a tip's link closes it
  });
  document.addEventListener("keydown", (e) => { if (e.key === "Escape") tipsSheet.hidden = true; });

  document.addEventListener("click", (e) => { const a = e.target.closest("[data-ev]"); if (a) track(a.dataset.ev); });
  track("view_home");

  function renderAll() { renderHero(); renderRounds(); renderMine(); refreshTracker(); }
  renderAll();
  document.documentElement.classList.remove("booting"); // show the page now it's filled in (no jumping)
  loadStatus();
  // Refresh at midnight and when the app is reopened.
  document.addEventListener("visibilitychange", () => { if (!document.hidden) { renderAll(); loadStatus(); } });
  setInterval(renderAll, 60e3);

  // ---------- SantAI chat ----------
  // The button only shows while /api/chat.php says the chat is open (live 8am-10pm, or practice for signed-in admins).
  // Questions go to /api/chat.php; the NAS answers them (usually within half a minute). The conversation is kept on
  // this phone for a day (localStorage "santaChat") so volunteers' later answers still arrive.
  (function chat() {
    const fab = $("chat-fab"), sheet = $("chat-sheet"), log = $("chat-log"), form = $("chat-form"), input = $("chat-input");
    const note = $("chat-note");
    if (!fab || !sheet) return;
    const API = "/api/chat.php";
    let conv = null, seen = 0, waiting = false, pollT = null, waitSince = 0, taken = false; // taken: a volunteer has joined the chat
    try { const c = JSON.parse(localStorage.getItem("santaChat") || "null"); if (c && Date.now() - c.at < 864e5 && /^[a-f0-9]{24}$/.test(c.id)) conv = c; } catch (_) { /* none */ }
    const newId = () => Array.from(crypto.getRandomValues(new Uint8Array(12)), (b) => b.toString(16).padStart(2, "0")).join("");
    const save = () => { try { localStorage.setItem("santaChat", JSON.stringify(conv)); } catch (_) { /* private mode */ } };
    // Only our own website and the volunteers' WhatsApp become links
    const linkify = (el, text) => {
      text.split(/((?:https?:\/\/)?(?:www\.)?(?:huntingdonsanta\.co\.uk|chat\.whatsapp\.com)[^\s]*)/).forEach((part, i) => {
        if (i % 2 === 0) { el.appendChild(document.createTextNode(part)); return; }
        const m = part.match(/^(.*?)([.,!?;:)]*)$/), a = document.createElement("a");
        a.href = /^https?:/.test(m[1]) ? m[1] : "https://" + m[1]; a.textContent = m[1]; a.target = "_blank"; a.rel = "noopener";
        el.appendChild(a); if (m[2]) el.appendChild(document.createTextNode(m[2]));
      });
    };
    // Buttons the helper can put under an answer: each opens that part of the website (and closes the chat)
    const go = (id, then) => { sheet.hidden = true; const el = $(id); if (el) el.scrollIntoView({ behavior: "smooth", block: "start" }); if (then) setTimeout(then, 450); };
    const roundNames = new Set(rounds.map((r) => r.area));
    const BUTTONS = {
      track: ["📍 Track Santa live", () => go("home", () => { if (!$("tracker-panel").classList.contains("open")) setTracker(true); })],
      alerts: ["🔔 Get a heads-up when he's near", () => { sheet.hidden = true; popShow(true); }],
      finder: ["🔎 When is Santa near my street?", () => go("mine", () => $("find-input").focus())],
      donate: ["🎁 Donate", () => go("donate")],
      tips: ["💡 Top tips for seeing Santa", () => { sheet.hidden = true; $("tips-more").click(); }],
      rounds: ["🗓️ All the rounds", () => go("rounds")],
      volunteer: ["💬 Volunteers' WhatsApp", () => window.open(S.whatsapp, "_blank", "noopener")],
      gallery: ["📸 Photo gallery", () => { location.href = "/gallery/"; }],
      game: ["🎮 Spot the Sleigh game", () => { location.href = "/game/"; }],
      install: ["📲 Install the app", () => { sheet.hidden = true; $("tab-install").click(); }],
    };
    const button = (code) => {
      const [kind, area] = code.split(/:(.+)/);
      const def = kind === "roads" ? (roundNames.has(area) ? [`🗺️ ${area}: planned roads`, () => { sheet.hidden = true; showRoads(area); }] : null)
        // alerts:<postcode or street>: the alerts pop-up opens with their place already filled in and looked up, so it's one more tap
        : kind === "alerts" && area ? [`🔔 Notify me when he's near ${area}`, () => { sheet.hidden = true; popShow(true); popInput.value = area; popFind(); }]
        : BUTTONS[kind];
      if (!def) return null;
      const b = document.createElement("button"); b.type = "button"; b.className = "chat-btn"; b.textContent = def[0];
      b.onclick = () => { track("chat_btn_" + kind); def[1](); };
      return b;
    };
    // WhatsApp-style "typing" bubble while an answer is coming: the dots bounce for a few seconds, rest, then start again,
    // like someone thinking. It's only shown while we're really waiting, and the answer appears the moment it arrives.
    const dots = document.createElement("div");
    dots.className = "chat-msg helper chat-dots"; dots.setAttribute("aria-label", "Typing");
    dots.innerHTML = "<span></span><span></span><span></span>";
    let dotsT = null;
    const dotsCycle = () => {
      dots.classList.remove("resting");
      dotsT = setTimeout(() => { dots.classList.add("resting"); dotsT = setTimeout(dotsCycle, 600 + Math.random() * 1400); }, 1600 + Math.random() * 3200);
    };
    const add = (who, text, buttons) => {
      const d = document.createElement("div"); d.className = "chat-msg " + who; linkify(d, text);
      log.appendChild(d);
      if (dots.isConnected) log.appendChild(dots); // the typing bubble stays at the bottom
      const btns = (buttons || []).map(button).filter(Boolean);
      if (btns.length) { const row = document.createElement("div"); row.className = "chat-btns"; btns.forEach((b) => row.appendChild(b)); log.appendChild(row); }
      log.scrollTop = log.scrollHeight;
    };
    const show = (msgs) => { (msgs || []).forEach((m) => { if (m.n > seen) { add(m.who, m.text, m.buttons); seen = m.n; } }); };
    const setWaiting = (w) => {
      if (w && !waiting) { log.appendChild(dots); dotsCycle(); log.scrollTop = log.scrollHeight; }
      if (!w && waiting) { clearTimeout(dotsT); dots.remove(); }
      waiting = w;
      if (w && !waitSince) waitSince = Date.now(); if (!w) waitSince = 0;
      note.textContent = w && !taken && Date.now() - waitSince > 60e3 ? "Still working on it… it can take a minute when it's busy." : "";
    };
    async function poll() {
      clearTimeout(pollT);
      if (!conv) return;
      try {
        const r = await (await fetch(`${API}?action=poll&conv=${conv.id}&after=${seen}`, { cache: "no-store" })).json();
        if (r.ok) {
          const fresh = (r.msgs || []).filter((m) => m.n > seen && m.who !== "you");
          taken = !!r.taken; show(r.msgs); setWaiting(!!r.waiting);
          if (fresh.length) { conv.at = Date.now(); save(); if (sheet.hidden) fab.classList.add("chat-new"); }
        }
      } catch (_) { /* try again shortly */ }
      if (waiting && !taken && Date.now() - waitSince > 4 * 60e3) { setWaiting(false); note.textContent = "Sorry, our helper is taking a long time. Please try again, or ask us on Facebook."; }
      pollT = setTimeout(poll, waiting ? 1500 : (sheet.hidden ? 120e3 : 20e3));
    }
    async function status() {
      try {
        const r = await (await fetch(`${API}?action=status`, { cache: "no-store", credentials: "same-origin" })).json();
        fab.hidden = !r.open; $("chat-test").hidden = !r.test;
        if (r.open && conv) poll();
      } catch (_) { fab.hidden = true; }
    }
    fab.onclick = () => {
      track("chat_open"); sheet.hidden = false; fab.classList.remove("chat-new");
      if (conv && !seen) poll(); else if (conv) { clearTimeout(pollT); pollT = setTimeout(poll, waiting ? 1500 : 20e3); }
      setTimeout(() => input.focus(), 350);
    };
    sheet.addEventListener("click", (e) => { if (e.target === sheet || e.target.closest(".sheet-close")) sheet.hidden = true; });
    document.addEventListener("keydown", (e) => { if (e.key === "Escape") sheet.hidden = true; });
    input.addEventListener("input", () => { input.style.height = "auto"; input.style.height = Math.min(input.scrollHeight, 120) + "px"; });
    input.addEventListener("keydown", (e) => { if (e.key === "Enter" && !e.shiftKey) { e.preventDefault(); form.requestSubmit(); } });
    form.addEventListener("submit", async (e) => {
      e.preventDefault();
      const text = input.value.trim();
      if (!text) return;
      if (!conv) { conv = { id: newId(), at: Date.now() }; save(); }
      input.value = ""; input.style.height = "auto"; note.textContent = "";
      try {
        const r = await (await fetch(API, { method: "POST", credentials: "same-origin", body: new URLSearchParams({ action: "send", conv: conv.id, text }) })).json();
        if (!r.ok) { add("you", text); add("error", r.error || "Sorry, that didn't send. Please try again."); return; }
        if (!seen) track("chat_first_question");
        show(r.msgs); conv.at = Date.now(); save(); setWaiting(true); clearTimeout(pollT); pollT = setTimeout(poll, 1500);
      } catch (_) { input.value = text; note.textContent = "Couldn't send: are you online? Please try again."; }
    });
    setTimeout(status, 1500);
    document.addEventListener("visibilitychange", () => { if (!document.hidden) status(); });
  })();

  if ("serviceWorker" in navigator) navigator.serviceWorker.register("sw.js").catch(() => {});
})();
