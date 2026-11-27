(function () {
  "use strict";
  const S = window.SANTA;
  const $ = (id) => document.getElementById(id);

  // ---- dates (all local time). ?date=2026-12-06 previews any day. ----
  const params = new URLSearchParams(location.search);
  const toDate = (iso) => { const [y, m, d] = iso.split("-").map(Number); return new Date(y, m - 1, d); };
  const isoOf = (dt) => `${dt.getFullYear()}-${String(dt.getMonth() + 1).padStart(2, "0")}-${String(dt.getDate()).padStart(2, "0")}`;
  const override = params.get("date");
  const now = () => (override ? new Date(toDate(override).getTime() + 12 * 3600e3) : new Date());
  const todayIso = () => isoOf(now());
  const sleepsUntil = (iso) => Math.round((toDate(iso) - toDate(todayIso())) / 864e5);
  const longDate = (iso) => toDate(iso).toLocaleDateString("en-GB", { weekday: "long", day: "numeric", month: "long" });
  const plural = (n, w) => `${n} ${w}${n === 1 ? "" : "s"}`;

  const rounds = S.rounds.slice().sort((a, b) => a.date.localeCompare(b.date));
  const baseArea = (a) => a.replace(/\s+\d+$/, "");

  // ---- static bits ----
  document.querySelectorAll(".yr").forEach((e) => (e.textContent = S.year));
  $("wa-btn").href = S.whatsapp;
  $("fb-btn").href = S.facebook;
  $("site-link").href = S.website;
  $("cic").textContent = S.cic;
  const logo = $("logo");
  logo.onerror = () => { logo.hidden = true; $("logo-text").hidden = false; };
  logo.src = S.logo;

  $("donate-list").innerHTML = S.donate.map((d) =>
    `<a href="${d.url}" target="_blank" rel="noopener"><span class="i">${d.icon}</span>
     <span><b>${d.label}</b><small>${d.note}</small></span></a>`).join("");

  // ---- hero: tonight / next / countdown ----
  function renderHero() {
    const t = todayIso();
    const tonight = rounds.find((r) => r.date === t);
    const next = rounds.find((r) => r.date > t);
    const first = rounds[0], last = rounds[rounds.length - 1];
    const eb = $("hero-eyebrow"), h = $("hero-title"), sub = $("hero-sub");
    $("countdown").hidden = true;
    $("track-btn").classList.toggle("live", !!tonight); // gentle pulse when the sleigh is out

    if (tonight && tonight.special) {
      eb.textContent = "Christmas Eve";
      h.textContent = "Santa is flying all around the world tonight! 🌍";
      sub.textContent = "Off to bed early so he can visit. Thank you for supporting Huntingdon Santa!";
    } else if (tonight) {
      eb.textContent = "Tonight";
      h.textContent = `Santa is in ${tonight.area} tonight!`;
      sub.textContent = tonight.long ? "It's a long round tonight. Listen out for the sleigh." : "Listen out for the sleigh, and track it live below.";
    } else if (t < first.date) {
      eb.textContent = `Countdown to Huntingdon Santa ${S.year}`;
      h.textContent = `First round: ${first.area}`;
      sub.textContent = `${longDate(first.date)}. ${plural(sleepsUntil(first.date), "sleep")} to go!`;
      $("countdown").hidden = false;
      tick(first.date);
    } else if (next) {
      const n = sleepsUntil(next.date);
      eb.textContent = "No round tonight";
      h.textContent = next.special ? "Next: Christmas Eve, all around the world! 🌍" : `Next: ${next.area}`;
      sub.textContent = `${longDate(next.date)}${n === 1 ? ", tomorrow!" : `, in ${plural(n, "sleep")}`}`;
    } else if (t > last.date) {
      eb.textContent = "Back at the North Pole";
      h.textContent = "Thank you, Huntingdon! 🎄";
      sub.textContent = `Santa has finished his rounds for ${S.year}. See you next December!`;
    }
  }

  // Counts to midnight at the start of the first round day.
  let timer;
  function tick(iso) {
    clearInterval(timer);
    const target = toDate(iso).getTime();
    const draw = () => {
      let s = Math.max(0, Math.floor((target - now().getTime()) / 1000));
      $("cd-sleeps").textContent = sleepsUntil(iso);
      $("cd-hours").textContent = Math.floor((s % 86400) / 3600);
      $("cd-mins").textContent = Math.floor((s % 3600) / 60);
      $("cd-secs").textContent = s % 60;
      if (s === 0) { clearInterval(timer); renderAll(); }
    };
    draw();
    if (!override) timer = setInterval(draw, 1000);
  }

  // ---- schedule list ----
  function renderRounds() {
    const t = todayIso(), mine = localStorage.getItem("santa-area");
    $("round-list").innerHTML = rounds.map((r) => {
      const d = toDate(r.date);
      const cls = [r.date < t ? "past" : "", r.date === t ? "today" : "", mine && baseArea(r.area) === mine ? "mine" : ""].join(" ");
      return `<li class="${cls}">
        <span class="d"><span>${d.toLocaleDateString("en-GB", { weekday: "short" })}</span><b>${d.getDate()}</b><span>${d.toLocaleDateString("en-GB", { month: "short" })}</span></span>
        <span class="a">${r.area} ${r.long ? '<span class="badge">Long round</span>' : ""}</span>
        ${r.special ? "" : `<button class="cal" data-date="${r.date}" title="Add to calendar" aria-label="Add ${r.area} to calendar">📅</button>`}
      </li>`;
    }).join("");
  }

  // ---- my area ----
  const areas = [...new Set(rounds.filter((r) => !r.special).map((r) => baseArea(r.area)))].sort();
  const pick = $("area-pick");
  areas.forEach((a) => pick.add(new Option(a, a)));
  pick.value = localStorage.getItem("santa-area") || "";
  pick.onchange = () => { localStorage.setItem("santa-area", pick.value); renderAll(); };

  function renderMine() {
    const box = $("mine-result"), a = pick.value;
    if (!a) { box.hidden = true; return; }
    const t = todayIso();
    const visits = rounds.filter((r) => baseArea(r.area) === a);
    box.hidden = false;
    box.innerHTML = visits.map((r) => {
      const n = sleepsUntil(r.date);
      const when = r.date === t ? "<strong>Tonight!</strong>" : n > 0 ? `in ${plural(n, "sleep")}` : "already been, thank you!";
      return `<p style="margin:0 0 8px"><strong>${longDate(r.date)}</strong><br>${r.area}: ${when}${r.long ? ' <span class="badge">Long round</span>' : ""}</p>
        ${n >= 0 ? `<button class="btn ghost cal-btn" data-date="${r.date}">📅 Add to my calendar</button>` : ""}`;
    }).join('<hr style="border:0;border-top:1px solid #eadfd4;margin:12px 0">');
  }

  // ---- calendar (.ics, all-day event) ----
  function addToCalendar(iso) {
    const r = rounds.find((x) => x.date === iso);
    const d = iso.replace(/-/g, "");
    const end = isoOf(new Date(toDate(iso).getTime() + 36 * 3600e3)).replace(/-/g, "");
    const stamp = new Date().toISOString().replace(/[-:]/g, "").replace(/\.\d+/, "");
    const ics = ["BEGIN:VCALENDAR", "VERSION:2.0", "PRODID:-//Huntingdon Santa//App//EN", "BEGIN:VEVENT",
      `UID:${d}-${baseArea(r.area).replace(/\W/g, "")}@huntingdonsanta.co.uk`, `DTSTAMP:${stamp}`,
      `DTSTART;VALUE=DATE:${d}`, `DTEND;VALUE=DATE:${end}`,
      `SUMMARY:🎅 Huntingdon Santa in ${r.area.replace(/[,;]/g, "\\$&")}`,
      `DESCRIPTION:Santa's sleigh visits ${r.area.replace(/[,;]/g, "\\$&")} tonight. Track him live: ${S.trackerUrl}`,
      `URL:${S.trackerUrl}`, "END:VEVENT", "END:VCALENDAR"].join("\r\n");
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
  async function loadStatus() {
    const box = $("status"), txt = $("status-text");
    try {
      const res = await fetch(S.statusApi, { cache: "no-store" });
      const page = (await res.json())[0];
      const el = document.createElement("div");
      el.innerHTML = page.content.rendered;
      const msg = el.textContent.trim().replace(/\s+/g, " ");
      if (!msg) throw new Error("empty");
      const ok = /no reported issues|✅/i.test(msg);
      box.className = "status " + (ok ? "ok" : "warn");
      txt.textContent = ok ? "Sleigh status: no reported issues" : msg;
    } catch (_) {
      box.className = "status";
      txt.innerHTML = `Couldn't get the sleigh status. Check <a href="${S.facebook}" target="_blank" rel="noopener">Facebook</a> for updates.`;
    }
  }

  // ---- live tracker: expanding panel with the GreenAlp map ----
  const panel = $("tracker-panel"), trackBtn = $("track-btn"), iframe = $("live-tracker-iframe"), loading = $("lt-loading");
  let loadTimer;
  function setMapSrc(src) {
    loading.classList.remove("done");
    iframe.src = src;
    clearTimeout(loadTimer);
    loadTimer = setTimeout(() => loading.classList.add("done"), 8000); // never leave the cover up
  }
  iframe.addEventListener("load", () => { if (iframe.src) { clearTimeout(loadTimer); loading.classList.add("done"); } });
  window.reloadIframe = () => setMapSrc(iframe.src);
  // The map is on another site, so zoom by changing "zoom" in its address and reloading it.
  window.zoomMap = (step) => {
    const url = new URL(iframe.src);
    const cur = parseInt(url.searchParams.get("zoom"), 10) || 15;
    const next = Math.min(19, Math.max(10, cur + step));
    if (next === cur) return;
    url.searchParams.set("zoom", next);
    setMapSrc(url.toString());
  };
  function setTracker(open) {
    if (open && !iframe.getAttribute("src")) setMapSrc(S.trackerMap); // load the map on first open only
    panel.classList.toggle("open", open);
    panel.setAttribute("aria-hidden", String(!open));
    trackBtn.setAttribute("aria-expanded", String(open));
    $("track-label").textContent = open ? "Hide live map" : "Track Santa live";
    if (open) setTimeout(() => panel.scrollIntoView({ behavior: "smooth", block: "nearest" }), 450);
    else setShareOpen(false);
  }
  trackBtn.onclick = () => setTracker(!panel.classList.contains("open"));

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

  // Opening the app at …/#track shows the map straight away
  if (location.hash === "#track") setTracker(true);

  // ---- share ----
  $("share-btn").onclick = async () => {
    const data = { title: "Huntingdon Santa", text: "Find out when Santa's sleigh visits your street 🎅", url: location.href.split("?")[0] };
    try {
      if (navigator.share) await navigator.share(data);
      else { await navigator.clipboard.writeText(data.url); $("share-btn").textContent = "✅ Link copied"; }
    } catch (_) { /* user cancelled */ }
  };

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

  function renderAll() { renderHero(); renderRounds(); renderMine(); }
  renderAll();
  loadStatus();
  // Refresh at midnight and when the app is reopened.
  document.addEventListener("visibilitychange", () => { if (!document.hidden) { renderAll(); loadStatus(); } });
  setInterval(renderAll, 60e3);

  if ("serviceWorker" in navigator) navigator.serviceWorker.register("sw.js").catch(() => {});
})();
