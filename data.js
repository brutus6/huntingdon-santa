// Huntingdon Santa app: all the content organisers may need to change lives here.
// Each round: date (YYYY-MM-DD), area, optional long: true for long rounds.
// Nights with no round are simply left out.
window.SANTA = {
  year: 2026,
  website: "https://huntingdonsanta.co.uk/",
  trackerUrl: "https://huntingdonsanta.co.uk/#track", // calendar entries link here (opens the live map)
  // Live map: "own" = our own map (OpenStreetMap, Santa's head and a red trail, from the sleigh phone's
  // Traccar positions via /api/sleigh.php), "greenalp" = the old GreenAlp embed below. Admin → Sleigh tracker
  // can switch it on the night without a publish; this is only used if that can't be read.
  liveMap: "own",
  // GreenAlp map (only used if liveMap is "greenalp"). zoom: 10 = furthest out, 19 = street level.
  trackerMap: "https://live.greenalp.com/HuntingdonSanta?frame=1&zoom=15",
  // What the tracker's share menu sends
  shareUrl: "https://huntingdonsanta.co.uk/",
  shareText: "I'm tracking Huntingdon Santa! 🎅 Follow his sleigh live:",
  // Sleigh status: written by the leaders' form at /update/. If it has never been used, the old
  // WordPress "Service Status" page (statusApi) is used instead.
  statusFile: "/sleigh-status.json",
  statusApi: "https://huntingdonsanta.co.uk/wp-json/wp/v2/pages?slug=santaupdatemessage&_fields=content,modified",
  facebook: "https://www.facebook.com/huntingdonsanta/",
  // Home page switches to "Thank you + countdown + Wrapped" at this local time (Tom, 21 Dec 2026: with the 7:30am Wrapped post)
  seasonOverAt: "2026-12-22T07:30:00",
  whatsapp: "https://chat.whatsapp.com/H4U7P81veX4KeOAUbUECOD",
  donate: [
    { label: "Donate via your bank", note: "NatWest Payit: no fees, straight from your banking app",
      url: "https://paymentrequest.natwestpayit.com/reusable-links/59f1a630-c70f-4f4e-ac85-f595466836fd", icon: "🏦" },
    { label: "PayPal", note: "Pay with PayPal or a card",
      url: "https://www.paypal.com/ncp/payment/Z3H8BT2YP44QY", icon: "💳" },
    { label: "GoFundMe", note: "Give through our GoFundMe page",
      url: "https://www.gofundme.com/f/huntingdonsanta", icon: "💚" }
  ],
  // The live map only opens on round nights: from this many minutes before the start until trackerClosesAt.
  // (Admins can test it any time from the admin area.)
  trackerOpensMinutesBefore: 30, // Tom 15 Dec: open sooner; the map shows Santa once he's clearly set off, even before the start time
  // 8:35pm so people can't follow the sleigh back to base. The NAS also stops the "nearby" alerts and Facebook
  // location updates at this time.
  trackerClosesAt: "20:35",
  // Setting-off times (24-hour UK time); countdowns run to these. A round can have its own time with start: "17:45".
  startTimes: {
    weekday: { time: "18:30" },
    weekend: { time: "16:30" }
  },
  rounds: [
    { date: "2026-12-01", area: "Sawtry" },
    { date: "2026-12-02", area: "Alconbury Weald" },
    { date: "2026-12-03", area: "Houghton & Wyton" },
    { date: "2026-12-06", area: "Brampton", long: true },
    { date: "2026-12-07", area: "Wyton on the Hill" },
    { date: "2026-12-08", area: "Stukeley Meadows" },
    { date: "2026-12-09", area: "Kimbolton & Tilbrook" },
    { date: "2026-12-10", area: "Buckden" },
    { date: "2026-12-11", area: "Elsworth" },
    { date: "2026-12-13", area: "Godmanchester", long: true },
    { date: "2026-12-14", area: "Hemingfords" },
    { date: "2026-12-15", area: "Papworth" },
    { date: "2026-12-16", area: "Oxmoor 1" },
    { date: "2026-12-17", area: "Hartford" },
    { date: "2026-12-20", area: "Oxmoor 2", long: true },
    { date: "2026-12-21", area: "Hinchingbrooke" },
    { date: "2026-12-24", area: "All around the world!", special: true }
  ],
  // "When is Santa near my street?" uses the Google My Maps map below:
  //  1. on (within routeMetres of) a route line named after a round, e.g. "Hartford" or "Oxmoor 1" -> that round
  //  2. inside (or within outlineMetres of) an outline -> that outline's round area (outlineToArea, where the names differ)
  //  3. no outline for that area yet -> the nearest areaPoints within fallbackKm
  // Shapes are copied into areas.js by update-areas.py every time the app is published,
  // from these Google My Maps (ids from the map links) plus any KML/KMZ/GPX files in the maps/ folder.
  myMapIds: [
    "1cvzR2wZ6y-MZhJFI91UdkGSR-3Sumwg", // Hartford route + all area outlines
    "11gGc0WHO6-Hz0bI38LC0QCYmhgq1Vf4", // Sawtry
    "177CSrM70A_9T9P892ybMfcgITQpWDtc", // Wyton on the Hill
    "1DXwY1-5j-vFkdtMX1EIimbQBN93255g", // Stukeley Meadows
    "1r5Jh-i6E3ocFAkjotF3UzqeBHuA4xhw", // Hinchingbrooke
    "1Riu8m_w15QnNg3WNLmbrvfCWxhFpP68", // Oxmoor (Sunday) route, used for both Oxmoor nights
    "1nOs-sHqrvZZugXQWFSf_3WgAJnutO_U"  // Elsworth
  ],
  // Route names on the maps that differ from the round names above
  // (Oxmoor's two nights are treated as one area: "your nearest is Oxmoor", both dates shown)
  routeToRound: { "Oxmoor (Sunday)": "Oxmoor" },
  outlineToArea: {
    "Houghton and Wyton": "Houghton & Wyton",
    "Hemmingford": "Hemingfords",
    // One outline, several rounds: the closest of their routes (within sharedRouteMetres) decides,
    // otherwise the first one listed
    "Huntingdon and Hartford": ["Oxmoor", "Hartford"]
  },
  routeMetres: 80,
  // "Remind me on the night" alerts: public key of the NAS sender (private key stays on the NAS)
  vapidPublicKey: "BARB7kqrkykfQcBVTNKPXIzrWzJHWkGv_VlUJXlT4WChStchsW0sTAj9JA10abUsQXJvtHJ1vzclF97w1gKkvjE",
  // Gallery "are you human" check (Cloudflare Turnstile site key; the secret is the GitHub secret TURNSTILE_SECRET).
  // Empty = the gallery shows "Sharing opens soon".
  turnstileSiteKey: "0x4AAAAAAGW06zxWnFEieRKs",
  // Streets the map gets wrong: street name (lower case, as the street finder shows it) -> round area
  placeOverrides: { "banks end": "Houghton & Wyton" },
  secondNearestMetres: 800, // also show the second nearest round when it's this close (metres)
  sharedRouteMetres: 250,
  outlineMetres: 75, // just outside an outline still counts (outlines are often drawn along roads)
  fallbackKm: 2,
  // Map points [latitude, longitude]: the fallback for areas without an outline, and "the closest round is…".
  // Names match the rounds above without the trailing number ("Oxmoor 1" -> "Oxmoor").
  areaPoints: {
    "Sawtry": [[52.43898, -0.28443]],
    "Alconbury Weald": [[52.37353, -0.22269], [52.37423, -0.23735]],
    "Houghton & Wyton": [[52.33032, -0.11502], [52.33584, -0.13051]],
    "Brampton": [[52.32052, -0.22906], [52.32392, -0.23312]],
    "Wyton on the Hill": [[52.34738, -0.11829]],
    "Stukeley Meadows": [[52.33767, -0.19404]],
    "Kimbolton & Tilbrook": [[52.29740, -0.38969], [52.30833, -0.41783]],
    "Buckden": [[52.29384, -0.25439]],
    "Elsworth": [[52.25557, -0.07226]],
    "Godmanchester": [[52.31933, -0.17500]],
    "Hemingfords": [[52.31822, -0.10173], [52.32305, -0.12097]],
    "Papworth": [[52.24911, -0.11790]],
    "Oxmoor": [[52.34561, -0.17462], [52.34426, -0.18002], [52.34375, -0.17503], [52.34197, -0.16996],
               [52.34106, -0.17255], [52.34876, -0.16805], [52.35171, -0.17158]],
    "Hartford": [[52.33798, -0.15961], [52.33989, -0.16332]],
    "Hinchingbrooke": [[52.33356, -0.20776], [52.33254, -0.20512]]
  },
  cic: ["Run by volunteers from Huntingdon Santa CIC",
        "Company no. 16830709",
        "Orchard House, The Lane, Easton, Huntingdon PE28 0TY"],
  // "Please be kind to our volunteers" box: short message, and the full reminder shown by "Read more".
  // In the reminder, one string per paragraph; "- " at the start makes a bullet point, **text** is bold.
  kindMessage: "Huntingdon Santa CIC is completely non-profit and run by volunteers in their spare time. Please treat our crew with warmth and respect, both online and on the street.",
  disclaimerTitle: "💛 A Quick Reminder for Families",
  disclaimer: [
    "Huntingdon Santa CIC is completely non-profit and run by volunteers in their spare time:",
    "- **Patience & Kindness:** Please treat our volunteer crew with warmth and respect, both online and on the street. They are giving up their cold winter nights to make this happen.",
    "- **Managing Expectations:** Santa loves seeing everyone, but safety and time limits mean we can't visit every road or make special diversions. Keep an eye on our live tracker so you don't miss him!",
    "- **Zero-Tolerance Policy:** Anyone being abusive or trolling our team online or on the road will be blocked immediately.",
    "Tell your neighbours, share this post, and let's make this our best year yet!"
  ],

  // "10 Top Tips When Seeing Santa" card + pop-up. "link" (optional) turns the tip's title into a link.
  topTipsTitle: "10 Top Tips When Seeing Santa",
  topTips: [
    { title: "Tell your neighbours", text: "Help spread the word, as not everyone follows us online." },
    { title: "Don't stay inside", text: "Track us online and come outside to find Santa; it's more fun!" },
    { title: "Don't wait until the end of the round", text: "Come to an earlier road; we face more challenges at the end of our rounds." },
    { title: "Manage expectations", text: "There are many factors at play that mean sometimes plans change; say, \"we might see Santa\", or \"let's try and find him\"." },
    { title: "Wrap up warm", text: "You could be waiting outside for a while." },
    { title: "Keep an eye on children", text: "Kids can understandably get over-excited, but getting too close to the moving sleigh can be dangerous." },
    { title: "Donate online", text: "If you don't have cash on you, consider donating online instead.", link: "#donate" },
    { title: "Be kind to our volunteers", text: "You might have been waiting outside for 15 minutes, but they have likely been out for hours." },
    { title: "Share your photos with us", text: "We love seeing the kids enjoy themselves.", link: "/gallery/" },
    { title: "Have fun!", text: "" }
  ],
};
