// Banner for Facebook's (and Instagram's) built-in browser (Tom, 17 Dec 2026).
// Their in-app browser blocks some features (notifications for "Santa's nearby", some location prompts), so tell people
// to open the page in their normal browser. Android gets a one-tap "Open in Chrome"; on iPhone a page can't switch
// browsers itself, so it says where to tap. Closing hides it for the rest of the day. No extra requests (counts only).
(function () {
  var ua = navigator.userAgent || "";
  var fb = /FBAN|FBAV|FB_IAB|FBIOS|FB4A/i.test(ua), insta = /Instagram/i.test(ua);
  if (!fb && !insta) return;
  var KEY = "santa-inapp-hidden", today = new Date().toISOString().slice(0, 10);
  try { if (localStorage.getItem(KEY) === today) return; } catch (_) { /* storage blocked: just show it */ }
  var android = /Android/i.test(ua);
  var count = function (e) { try { navigator.sendBeacon("/api/count.php", new URLSearchParams({ e: e })); } catch (_) { /* ignore */ } };

  var css = document.createElement("style");
  css.textContent =
    ".inapp{position:relative;z-index:5;display:flex;gap:10px;align-items:flex-start;max-width:640px;margin:calc(8px + env(safe-area-inset-top)) auto 0;" +
    "padding:10px 12px;background:#fff8ef;color:#2a1a14;border-left:5px solid #f2c14e;border-radius:12px;box-shadow:0 4px 14px rgba(60,10,10,.25);" +
    "font:15px/1.4 system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;width:calc(100% - 20px)}" +
    ".inapp p{margin:0;flex:1}.inapp b{color:#7d0b15}.inapp .how{display:block;margin-top:4px;color:#7a6a62;font-size:14px}" +
    ".inapp a.go{display:inline-block;margin-top:8px;padding:7px 14px;border-radius:999px;background:#1d6b3a;color:#fff;font-weight:700;text-decoration:none}" +
    ".inapp button{flex:none;border:0;background:none;font-size:22px;line-height:1;padding:2px 4px;color:#7a6a62;cursor:pointer}";
  document.head.appendChild(css);

  var app = insta ? "Instagram" : "Facebook";
  var bar = document.createElement("div");
  bar.className = "inapp";
  bar.setAttribute("role", "region");
  bar.setAttribute("aria-label", "Open in your browser");
  var p = document.createElement("p");
  p.innerHTML = "<b>Opened inside " + app + "'s web browser.</b> Open in an external browser to access all features, like Santa's nearby alerts.";
  if (android) {
    // Chrome opens the same page; if Chrome isn't installed, the fallback reopens it here.
    var here = location.host + location.pathname + location.search;
    var go = document.createElement("a");
    go.className = "go";
    go.href = "intent://" + here + "#Intent;scheme=https;package=com.android.chrome;S.browser_fallback_url=" +
      encodeURIComponent(location.href) + ";end";
    go.textContent = "Open in Chrome";
    go.addEventListener("click", function () { count("inapp_open"); });
    p.appendChild(document.createElement("br"));
    p.appendChild(go);
  } else {
    var how = document.createElement("span");
    how.className = "how";
    how.textContent = "Tap ⋯ at the top of the screen, then “Open in browser”.";
    p.appendChild(how);
  }
  var x = document.createElement("button");
  x.type = "button";
  x.setAttribute("aria-label", "Close");
  x.textContent = "✕";
  x.addEventListener("click", function () {
    bar.remove();
    try { localStorage.setItem(KEY, today); } catch (_) { /* ignore */ }
    count("inapp_close");
  });
  bar.appendChild(p);
  bar.appendChild(x);
  var show = function () { document.body.insertBefore(bar, document.body.firstChild); count("inapp_show"); };
  if (document.body) show(); else document.addEventListener("DOMContentLoaded", show);
})();
