// Huntingdon Santa app: all the content organisers may need to change lives here.
// Each round: date (YYYY-MM-DD), area, optional long: true for long rounds.
// Nights with no round are simply left out.
window.SANTA = {
  year: 2026,
  website: "https://huntingdonsanta.co.uk/",
  trackerUrl: "https://huntingdonsanta.co.uk/#track", // calendar entries link here (opens the live map)
  // Live map (GreenAlp). zoom: 10 = furthest out, 19 = street level.
  trackerMap: "https://live.greenalp.com/HuntingdonSanta?frame=1&zoom=15",
  // What the tracker's share menu sends
  shareUrl: "https://huntingdonsanta.co.uk/",
  shareText: "I'm tracking Huntingdon Santa! 🎅 Follow his sleigh live:",
  statusApi: "https://huntingdonsanta.co.uk/wp-json/wp/v2/pages?slug=santaupdatemessage&_fields=content,modified",
  logo: "https://huntingdonsanta.co.uk/wp-content/uploads/2025/09/cropped-Website-logo-scaled-1.jpg",
  facebook: "https://www.facebook.com/huntingdonsanta/",
  whatsapp: "https://chat.whatsapp.com/H4U7P81veX4KeOAUbUECOD",
  donate: [
    { label: "Donate via your bank", note: "NatWest Payit: no fees, straight from your banking app",
      url: "https://paymentrequest.natwestpayit.com/reusable-links/59f1a630-c70f-4f4e-ac85-f595466836fd", icon: "🏦" },
    { label: "PayPal", note: "Pay with PayPal or a card",
      url: "https://www.paypal.com/ncp/payment/Z3H8BT2YP44QY", icon: "💳" },
    { label: "GoFundMe", note: "Give through our GoFundMe page",
      url: "https://www.gofundme.com/f/huntingdonsanta", icon: "💚" }
  ],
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
  cic: "Run by volunteers from Huntingdon Santa CIC (company no. 16830709), Orchard House, The Lane, Easton, Huntingdon PE28 0TY."
};
