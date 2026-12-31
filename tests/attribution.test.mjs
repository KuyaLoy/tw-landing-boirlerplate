// The company attribution standard in the lead email, and the auto-reply: the nine channel rules and the platform,
// the intent score and its labels, the two sections (row order, rows hidden when empty, the landing page linked only
// on the site's own host), forged plain fields ignored, the CSV guard, the auto-reply's logo, badge and blocks, and a
// dry run of partials/form.php writing both emails. The browser script runs in a fake browser with the settings
// config/attribution.php prints, so the browser and the server must agree. Run: npm test (needs the php CLI).
import { test } from "node:test";
import assert from "node:assert/strict";
import { spawnSync } from "node:child_process";
import fs from "node:fs";
import os from "node:os";
import path from "node:path";
import vm from "node:vm";
import { fileURLToPath } from "node:url";

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");
const hasPhp = spawnSync("php", ["-v"], { encoding: "utf8" }).status === 0;
const tmp = fs.mkdtempSync(path.join(os.tmpdir(), "lp-attribution-"));
process.on("exit", () => fs.rmSync(tmp, { recursive: true, force: true }));

// Run PHP with the attribution, lead-email and auto-reply functions loaded (the site's host is example.org), echo
// json_encode() of the last expression's value. $settings: $attribution_settings.
let n = 0;
function php(expr, settings = {}) {
  const file = path.join(tmp, `t${n++}.php`);
  const inc = (f) => JSON.stringify(path.join(root, "config", f).replace(/\\/g, "/"));
  fs.writeFileSync(
    file,
    `<?php define('LP_APP', true); putenv('SITE_TIMEZONE=Australia/Sydney'); $hostName = 'example.org';
$attribution_settings = json_decode(${JSON.stringify(JSON.stringify(settings))}, true);
require ${inc("env.php")}; require ${inc("attribution.php")}; require ${inc("lead-email.php")}; require ${inc("autoreply.php")};
$_SERVER['HTTP_REFERER'] = 'https://example.org/contact/';
echo json_encode(${expr}, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);`
  );
  const r = spawnSync("php", [file], { encoding: "utf8" });
  assert.equal(r.status, 0, r.stderr + r.stdout);
  return JSON.parse(r.stdout);
}
const j = (v) => `json_decode(${JSON.stringify(JSON.stringify(v))}, true)`;
// attribution_posted() on a post: the form's fields, the "attribution" JSON (null: no script) and plain fields.
const MESSAGE = "Hi, could you send me a price for replacing the hot water system? We would like it done soon, any day suits us.";
const posted = (attribution, plain = {}) =>
  php(`attribution_posted(${j({ full_name: "Sam", notes: MESSAGE, ...plain, ...(attribution ? { attribution: JSON.stringify(attribution) } : {}) })})`);
// The two sections as {title: {label: value}} from the HTML (a line on its own has the label "").
function sections(html) {
  const got = {};
  let head = null;
  for (const [, row] of html.matchAll(/<tr>(.*?)<\/tr>/g)) {
    const cells = [...row.matchAll(/<td[^>]*>(.*?)<\/td>/g)].map((m) => m[1].replace(/<[^>]+>/g, "").replace(/&amp;/g, "&"));
    if (cells.length === 1 && /^(Where this lead came from|What they did)$/.test(cells[0])) got[(head = cells[0])] = {};
    else if (cells.length === 1) got[head][""] = cells[0];
    else got[head][cells[0].replace(/:$/, "")] = cells[1];
  }
  return got;
}
const email = (a) => sections(php(`attribution_sections(attribution_lines(attribution_clean(${j(a)}), 'https://example.org/contact/', 'Lead form', '#123456'), true, '#123456')`));

const FULL = {
  utm_source: "google", utm_medium: "cpc", utm_campaign: "Acme-Generic", utm_term: "blocked drain", utm_content: "Banner-A",
  gclid: "TEST", landing_page: "https://example.org/offer/?utm_source=google&utm_medium=cpc&gclid=TEST",
  referrer: "https://www.google.com/", last_seen: "2026-12-08 03:14", first_referrer: "https://www.bing.com/",
  first_landing_page: "https://example.org/", first_seen: "2026-11-26 01:00", visits: 3, engaged_seconds: 400, pages_viewed: 8,
  page_path: ["Home", "Services", "Pricing", "About", "Reviews", "Blocked drains", "Pricing", "Contact"],
  device: "mobile", sent_page: "Contact", clicks: ["Phone"], previous_enquiries: ["2026-12-02 01:00"],
};

test("the nine channel rules, top to bottom, and the platform from the click id", { skip: !hasPhp && "needs php" }, () => {
  const cases = [
    [{ gclid: "TEST" }, "Paid Search (Google Ads)"],
    [{ gbraid: "TEST" }, "Paid Search (Google Ads)"],
    [{ wbraid: "TEST" }, "Paid Search (Google Ads)"],
    [{ msclkid: "TEST" }, "Paid Search (Microsoft Ads)"],
    [{ utm_source: "bing", utm_medium: "ppc" }, "Paid Search"],
    [{ utm_medium: "cpc", referrer: "https://www.facebook.com/" }, "Paid Search"], // rule 1 before rule 6
    [{ fbclid: "TEST" }, "Paid Social (Meta)"],
    [{ ttclid: "TEST" }, "Paid Social (TikTok Ads)"],
    [{ li_fat_id: "TEST" }, "Paid Social (LinkedIn Ads)"],
    [{ utm_source: "fb", utm_medium: "Paid-Social" }, "Paid Social"],
    [{ utm_source: "newsletter", utm_medium: "email" }, "Email"],
    [{ referrer: "https://chatgpt.com/" }, "AI Assistant (ChatGPT)"],
    [{ referrer: "https://www.perplexity.ai/search" }, "AI Assistant (Perplexity)"],
    [{ referrer: "https://www.google.com.au/" }, "Organic Search"],
    [{ referrer: "https://duckduckgo.com/" }, "Organic Search"],
    [{ referrer: "https://l.instagram.com/" }, "Organic Social"],
    [{ referrer: "https://t.co/abc" }, "Organic Social"],
    [{ utm_source: "partner", utm_medium: "banner" }, "Other campaign (partner)"],
    [{ referrer: "https://www.example.net/list" }, "Referral"],
    [{}, "Direct"],
  ];
  const got = php(`array_map(fn($t) => attribution_channel($t)['label'], ${j(cases.map((c) => c[0]))})`);
  assert.deepEqual(got, cases.map((c) => c[1]));
});

test("the intent score: 0, mid, the defaults' 65, the cap, and the labels", { skip: !hasPhp && "needs php" }, () => {
  const score = (a, msg = "", s = {}) => php(`attribution_intent(${j(a)}, ${JSON.stringify(msg)})`, s);
  assert.equal(score({}), 0);
  assert.equal(score({ engaged_seconds: "150", pages_viewed: "3", visits: "2" }, MESSAGE), 45);
  assert.equal(score({ engaged_seconds: "301", pages_viewed: "6", visits: "3" }, "ASAP " + "x".repeat(100)), 65);
  assert.equal(score({}, "what is the PRICE"), 10); // any case
  assert.equal(score({ engaged_seconds: "400", visits: "4" }, "", { intent_weights: { engaged_over_5_min: 80, visit_3_plus: 80 } }), 100);
  const labels = php("array_map('attribution_header', [0, 19, 20, 39, 40, 65])");
  assert.deepEqual(labels, ["NEW LEAD · Intent 0/100", "NEW LEAD · Intent 19/100", "WARM LEAD · Intent 20/100",
    "WARM LEAD · Intent 39/100", "HOT LEAD · Intent 40/100", "HOT LEAD · Intent 65/100"]);
});

test("the lead email's sections: row order and values", { skip: !hasPhp && "needs php" }, () => {
  const got = email(FULL);
  const where = got["Where this lead came from"];
  const did = got["What they did"];
  assert.deepEqual(Object.keys(where), ["Source", "Campaign", "Keyword", "Ad", "Landing page", "Referral URL", "First visit"]);
  assert.equal(where.Source, "Paid Search (Google Ads)");
  assert.deepEqual([where.Campaign, where.Keyword, where.Ad], ["Acme-Generic", "blocked drain", "Banner-A"]);
  assert.equal(where["Landing page"], FULL.landing_page);
  assert.equal(where["Referral URL"], "https://www.google.com/");
  assert.match(where["First visit"], /^26 Nov \(\d+ days ago\) via Organic Search$/);
  assert.deepEqual(Object.keys(did), ["", "Path", "Device", "Clicked", "Sent from", "Previous enquiry"]);
  assert.equal(did[""], "3 visits · 6m 40s engaged · 8 pages");
  assert.equal(did.Path, "Home → Services → Pricing → About → Reviews → Blocked drains +2 more");
  assert.deepEqual([did.Device, did.Clicked, did["Previous enquiry"]], ["Mobile", "Phone", "2 Dec"]);
  assert.match(did["Sent from"], /^Contact page \(Lead form\) · \w{3} \d{1,2} \w{3}, \d{1,2}:\d{2} [ap]m$/);
  assert.equal(php(`attribution_header((int) attribution_posted(${j({ attribution: JSON.stringify(FULL) })})['intent_score'])`),
    "HOT LEAD · Intent 45/100");
});

test("rows without a value are left out; the Ad only for a paid channel; no script data", { skip: !hasPhp && "needs php" }, () => {
  const bare = { ...FULL, first_seen: FULL.last_seen, first_referrer: "" };
  for (const k of ["utm_term", "clicks", "previous_enquiries", "referrer"]) delete bare[k];
  const got = email(bare);
  assert.deepEqual(Object.keys(got["Where this lead came from"]), ["Source", "Campaign", "Ad", "Landing page"]);
  assert.deepEqual(Object.keys(got["What they did"]), ["", "Path", "Device", "Sent from"]);
  const organic = email({ utm_source: "news", utm_medium: "email", utm_content: "Banner-A", last_seen: "2026-12-08 03:14" });
  assert.ok(!("Ad" in organic["Where this lead came from"]));
  const none = email({});
  assert.deepEqual(none["Where this lead came from"], { "": "Not recorded (the visitor&#039;s browser did not run the page script)." });
  assert.deepEqual(Object.keys(none["What they did"]), ["Sent from"]);
});

test("the landing page is a link only on the site's own host; the referral address is plain text", { skip: !hasPhp && "needs php" }, () => {
  const html = (a) => php(`attribution_sections(attribution_lines(attribution_clean(${j({ last_seen: "2026-12-08 03:14", ...a })}), '', '', '#123456'), true, '#123456')`);
  assert.match(html({ landing_page: "https://www.example.org/offer/" }), /<a href="https:\/\/www\.example\.org\/offer\/" style="color:#123456;">/);
  const off = html({ landing_page: "https://evil.example/login" });
  assert.ok(!off.includes("<a "));
  assert.ok(off.includes("https://evil.example/login"));
  assert.ok(!html({ referrer: "https://www.example.net/x" }).includes("<a "));
});

test("forged plain fields are ignored; personal values never kept", { skip: !hasPhp && "needs php" }, () => {
  const got = posted({ utm_source: "google", gclid: "TEST", last_seen: "2026-12-08 03:14", landing_page: "https://example.org/?email=a%40b.c&gclid=TEST" },
    { lead_source: "Forged", utm_source: "evil", intent_score: "99", visits: "9", lead_channel: "Email" });
  assert.deepEqual([got.lead_source, got.utm_source, got.lead_channel], ["Paid Search (Google Ads)", "google", "Paid Search"]);
  assert.ok(!("visits" in got));
  assert.equal(got.intent_score, "20"); // the message only, not the posted 99
  assert.ok(!("attribution" in got));
  assert.equal(got.landing_page, "https://example.org/?gclid=TEST");
  const noJs = posted(null);
  assert.equal(noJs.lead_source, "Not recorded");
});

test("the lead record: the eleven names, then the new columns, spreadsheet-safe", { skip: !hasPhp && "needs php" }, () => {
  const rec = php(`attribution_record(attribution_posted(${j({ notes: MESSAGE, attribution: JSON.stringify(FULL) })}))`);
  assert.deepEqual(Object.keys(rec), ["lead_source", "google_ads_campaign_id", "google_click_id", "landing_page", "referrer",
    "lead_source_date", "form_submitted_from", "first_touch_source", "first_visit_date", "first_touch_landing_page",
    "first_touch_referrer", "lead_channel", "lead_platform", "intent_score", "visits", "engaged_seconds", "pages_viewed",
    "page_path", "device", "previous_enquiries"]);
  assert.deepEqual([rec.lead_source, rec.google_ads_campaign_id, rec.lead_platform, rec.intent_score], ["Paid Search (Google Ads)", "none", "Google Ads", "65"]);
  const guard = php(`attribution_record(attribution_posted(${j({ attribution: JSON.stringify({ page_path: ["=SUM(1+1)", "Contact"], utm_source: "-2+3", last_seen: "2026-12-08 03:14" }) })}))`);
  assert.ok(guard.page_path.startsWith("'=SUM(1+1)"), guard.page_path);
  assert.equal(guard.lead_platform, "'-2+3");
  assert.deepEqual(php(`array_map('attribution_csv_safe', ["=1", "+1", "-1", "@a", "\\t1", "\\r1", "ok", "a=1"])`),
    ["'=1", "'+1", "'-1", "'@a", "'\t1", "'\r1", "ok", "a=1"]);
});

test("the auto-reply: logo, badge, blocks hidden when empty, the name capped and never in the subject", { skip: !hasPhp && "needs php" }, () => {
  const base = { site: "Acme Plumbing", site_url: "https://example.org/", logo: "https://example.org/logo.png", brand: "#123456",
    name: "Sam<b> " + "N".repeat(90), phone: "", email: "", settings: { subject: "Thank you for contacting {site}",
      badge: { src: "https://example.org/badge.png", link: "https://aiims.group/like-our-work/", alt: "Empowered by AIIMS", hide: false } } };
  const empty = php(`autoreply_email(${j(base)})`);
  assert.equal(empty.subject, "Thank you for contacting Acme Plumbing");
  assert.ok(!empty.subject.includes("Sam"));
  assert.ok(empty.html.indexOf('<img src="https://example.org/logo.png"') < empty.html.indexOf("Hi "));
  assert.match(empty.html, /<a href="https:\/\/aiims\.group\/like-our-work\/"[^>]*><img src="https:\/\/example\.org\/badge\.png" width="120" alt="Empowered by AIIMS"/);
  assert.ok(empty.html.lastIndexOf("badge.png") > empty.html.indexOf("Kind regards"));
  const greeting = empty.text.split("\n")[0];
  assert.equal(greeting, "Hi Sam " + "N".repeat(36) + ","); // tags stripped, 40 characters
  for (const gone of ["If you need us sooner", "Read our reviews", "Our services", "Next steps"]) assert.ok(!empty.html.includes(gone), gone);

  const full = php(`autoreply_email(${j({ ...base, phone: "1300 000 000", email: "hello@example.org", settings: { ...base.settings,
    rating: "Rated 4.9 on Google", reviews_url: "https://g.example/r",
    services: [1, 2, 3, 4, 5].map((i) => [`Service ${i}`, i === 2 ? "javascript:alert(1)" : `https://example.org/s${i}/`]),
    next_steps: [["Book a call", "https://example.org/book/"], ["See prices", "https://example.org/prices/"], ["Third", "https://example.org/3/"]] } })})`);
  assert.match(full.html, /call <a href="tel:1300000000"[^>]*>1300 000 000<\/a> or email <a href="mailto:hello@example\.org"/);
  assert.ok(full.html.includes('Rated 4.9 on Google · <a href="https://g.example/r" style="color:#123456;">Read our reviews</a>'));
  assert.deepEqual([...full.html.matchAll(/>(Service \d)</g)].map((m) => m[1]), ["Service 1", "Service 3", "Service 4"]);
  assert.deepEqual([...full.html.matchAll(/>(Book a call|See prices|Third)</g)].map((m) => m[1]), ["Book a call", "See prices"]);
  assert.ok(full.text.includes("Rated 4.9 on Google · Read our reviews: https://g.example/r"));

  const textBadge = php(`autoreply_email(${j({ ...base, settings: { ...base.settings, badge: { ...base.settings.badge, src: "" } } })})`);
  assert.match(textBadge.html, /<a href="https:\/\/aiims\.group\/like-our-work\/"[^>]*>Empowered by AIIMS<\/a>/);
  const hidden = php(`autoreply_email(${j({ ...base, settings: { ...base.settings, badge: { ...base.settings.badge, hide: true } } })})`);
  assert.ok(!hidden.html.includes("aiims.group") && !hidden.text.includes("aiims.group"));
});

// partials/form.php in a copy of the site (local host, MAIL_DRY_RUN=1): both emails written to storage/mail/.
function qp(part) {
  const bytes = part.replace(/=\r?\n/g, "").replace(/=([0-9A-F]{2})/g, (m, h) => String.fromCharCode(parseInt(h, 16)));
  return Buffer.from(bytes, "latin1").toString("utf8");
}
function dryRun(post, referer, env = "") {
  const site = fs.mkdtempSync(path.join(tmp, "site-"));
  for (const dir of ["config", "partials", "data"]) fs.cpSync(path.join(root, dir), path.join(site, dir), { recursive: true });
  const config = path.join(site, "config", "config.php");
  fs.writeFileSync(config, fs.readFileSync(config, "utf8").replace('$site       = "";', '$site       = "Acme Plumbing";'));
  fs.writeFileSync(path.join(site, ".env"), "MAIL_DRY_RUN=1\nFORM_ADMIN_EMAIL=team@example.com\nSITE_TIMEZONE=Australia/Sydney\n"
    + "EMAIL_LOGO_URL=https://example.org/logo.png\nEMAIL_BADGE_URL=https://example.org/badge.png\n" + env);
  fs.writeFileSync(path.join(site, "driver.php"), `<?php
$_SERVER['REQUEST_METHOD'] = 'POST'; $_SERVER['HTTP_HOST'] = 'localhost'; $_SERVER['HTTP_ACCEPT'] = 'application/json';
$_SERVER['HTTP_REFERER'] = ${JSON.stringify(referer)}; $_SERVER['DOCUMENT_ROOT'] = __DIR__;
$_POST = json_decode(file_get_contents('php://stdin'), true);
require __DIR__ . '/partials/form.php';`);
  const r = spawnSync("php", [path.join(site, "driver.php")], { input: JSON.stringify(post), encoding: "utf8" });
  const dir = path.join(site, "storage", "mail");
  const mails = fs.existsSync(dir) ? fs.readdirSync(dir).map((f) => fs.readFileSync(path.join(dir, f), "utf8")) : [];
  return {
    answer: JSON.parse(r.stdout || "null"),
    mails: mails.map((raw) => {
      const parts = [...raw.matchAll(/quoted-printable\r\n\r\n([\s\S]*?)\r\n--bnd_/g)].map((m) => qp(m[1]));
      return { to: raw.match(/^To: (.*)$/m)[1], subject: raw.match(/^Subject: (.*)$/m)[1], replyTo: (raw.match(/^Reply-To: (.*)$/m) || [])[1], text: parts[0], html: parts[1] };
    }),
  };
}

test("dry run: partials/form.php writes the lead email and the auto-reply", { skip: !hasPhp && "needs php" }, () => {
  const attribution = { ...FULL, landing_page: "http://localhost/offer/?gclid=TEST" };
  const { answer, mails } = dryRun({ full_name: "Sam Test", email: "sam@example.com", contact_number: "0412345678",
    notes: MESSAGE, form_name: "Lead form", lead_source: "Forged", attribution: JSON.stringify(attribution) }, "http://localhost/contact/");
  assert.deepEqual(answer, { ok: true, redirect: "/thankyou" });
  assert.equal(mails.length, 2);
  const lead = mails.find((m) => m.to === "team@example.com");
  const reply = mails.find((m) => m.to === "sam@example.com");

  assert.equal(lead.subject, "New enquiry from Sam Test");
  assert.ok(lead.html.indexOf("HOT LEAD · Intent 65/100") < lead.html.indexOf("Dear Team"));
  const labels = [...lead.html.matchAll(/<td width="35%"[^>]*>([^<]*):<\/td>/g)].map((m) => m[1]);
  assert.deepEqual(labels, ["Full Name", "Email Address", "Contact Number", "Notes"]);
  for (const gone of ["Page:", "Received:", "Lead Attribution", "Forged"]) assert.ok(!lead.html.includes(gone), gone);
  assert.ok(lead.html.indexOf("Where this lead came from") < lead.html.indexOf("What they did"));
  assert.match(lead.html, /<a href="http:\/\/localhost\/offer\/\?gclid=TEST"/);
  const footer = lead.html.slice(lead.html.indexOf("Kind regards"));
  assert.match(footer, /<a href="https:\/\/aiims\.group\/like-our-work\/"[^>]*><img src="https:\/\/example\.org\/badge\.png" width="120" alt="Empowered by AIIMS"/);
  assert.match(lead.text, /^HOT LEAD · Intent 65\/100\n/);
  assert.ok(lead.text.includes("— Where this lead came from —\nSource: Paid Search (Google Ads)\n"));
  assert.ok(lead.text.includes("Sent from: Contact page (Lead form) · "));
  const record = lead.text.slice(lead.text.indexOf("\n— Lead record —\n") + 1, lead.text.indexOf("\n\n--\n"));
  const recordLines = record.split("\n");
  assert.equal(recordLines[0], "— Lead record —");
  assert.deepEqual(recordLines.slice(1).map((l) => l.slice(0, l.indexOf(": "))), ["Lead Source", "Google Ads Campaign ID",
    "Google Click ID", "Landing Page", "Referrer", "Lead Source Date", "Form Submitted From", "First Touch Source",
    "First Visit Date", "First Touch Landing Page", "First Touch Referrer", "Lead Channel", "Lead Platform",
    "Intent Score", "Visits", "Engaged Seconds", "Pages Viewed", "Page Path", "Device", "Previous Enquiries"]);
  assert.ok(record.includes("\nLead Source: Paid Search (Google Ads)\n") && record.includes("\nIntent Score: 65\n"));
  assert.ok(lead.text.endsWith("\n--\nAcme Plumbing\n"), "the signature closes the text part");

  assert.equal(reply.subject, "Thank you for contacting Acme Plumbing");
  assert.equal(reply.replyTo, "<team@example.com>");
  assert.ok(reply.html.includes('<img src="https://example.org/logo.png"') && reply.html.includes('src="https://example.org/badge.png"'));
  assert.match(reply.text, /^Hi Sam Test,\n/);
});

test("dry run: an Australian number typed with its country code is taken as the local one", { skip: !hasPhp && "needs php" }, () => {
  const send = (contact_number) => dryRun({ full_name: "Sam", email: "sam@example.com", contact_number }, "http://localhost/", "AUTOREPLY=0\n");
  for (const typed of ["+61 412 345 678", "61412345678", "0061 412 345 678", "0011 61 412 345 678", "+61 (0)412 345 678", "0412 345 678"]) {
    const { answer, mails } = send(typed);
    assert.equal(answer.ok, true, typed);
    assert.ok(mails[0].text.includes("Contact Number: 0412345678"), typed);
  }
  for (const typed of ["+61 512 345 678", "+61 412 345 67", "+61 412 345 6789", "+1 412 345 6789", "+64 21 234 5678"]) {
    const { answer, mails } = send(typed);
    assert.notEqual(answer.ok, true, typed);
    assert.equal(mails.length, 0, typed);
  }
});

test("dry run: a filled honeypot sends nothing; the auto-reply switch", { skip: !hasPhp && "needs php" }, () => {
  const post = { full_name: "Sam", email: "sam@example.com", contact_number: "0412345678" };
  const bot = dryRun({ ...post, honeypot: "x" }, "http://localhost/");
  assert.equal(bot.answer.ok, true);
  assert.equal(bot.mails.length, 0);
  const off = dryRun(post, "http://localhost/", "AUTOREPLY=0\nEMAIL_BADGE_URL=\n");
  assert.deepEqual(off.mails.map((m) => m.to), ["team@example.com"]);
  // No badge image: the lead email's footer shows the badge text as the link.
  assert.match(off.mails[0].html, /<a href="https:\/\/aiims\.group\/like-our-work\/"[^>]*>Empowered by AIIMS<\/a>/);
});

// The browser script with a fake browser and clock, its settings printed by PHP, then the server reads its field.
const JOURNEY_SETTINGS = { referral_exclusions: ["booking.example.net"], page_names: { "/our-prices-2025/": "Pricing" } };
function journey() {
  const config = php(`attribution_script_config(90, 'auto', 'https://example.org/thankyou', 'Acme Plumbing & Gas')`, JOURNEY_SETTINGS);
  const SOURCE = fs.readFileSync(path.join(root, "assets/js/source/attribution.js"), "utf8");
  let clock = Date.UTC(2026, 10, 25, 9, 0);
  class FakeDate extends Date {
    constructor(...a) { super(...(a.length ? a : [clock])); }
    static now() { return clock; }
  }
  const store = () => { const m = new Map(); return { getItem: (k) => (m.has(k) ? m.get(k) : null), setItem: (k, v) => m.set(k, String(v)), removeItem: (k) => m.delete(k) }; };
  const browser = () => ({ session: store(), local: store() });
  function page(b, url, o = {}) {
    const wh = {}, dh = {}, inputs = [];
    const on = (h) => (t, f) => { (h[t] = h[t] || []).push(f); };
    const fire = (h, t, e) => (h[t] || []).forEach((f) => f(e || {}));
    const form = { inputs, elements: { notes: { value: o.message || "" } },
      hasAttribute: (n) => n === "data-lead-form",
      getAttribute: (n) => (n === "data-form-name" ? "Lead form" : null),
      querySelector: (sel) => inputs.find((i) => sel === 'input[type="hidden"][name="' + i.name + '"]') || null,
      appendChild: (i) => inputs.push(i) };
    const window = { location: new URL(url), sessionStorage: b.session, localStorage: b.local, lpAttributionConfig: config,
      performance: { getEntriesByType: () => [{ type: o.nav || "navigate" }] }, screen: { width: 390, height: 844 },
      matchMedia: () => ({ matches: true }), addEventListener: on(wh) };
    const document = { referrer: o.referrer || "", title: o.title || "", readyState: "complete", visibilityState: "visible",
      forms: [form], createElement: () => ({}), addEventListener: on(dh) };
    vm.runInContext(SOURCE, vm.createContext({ window, document, URL, URLSearchParams, Date: FakeDate, JSON, decodeURIComponent }));
    return { window,
      submit: () => { fire(dh, "submit", { target: form }); window.lpLeadSent(form); },
      input: (ms) => { clock += ms; fire(wh, "pointerdown"); },
      hidden: () => JSON.parse(inputs.find((i) => i.name === "attribution").value),
      fields: () => JSON.parse(JSON.stringify(window.lpAttribution())) };
  }
  const tick = (ms) => { clock += ms; };
  return { page, browser, tick };
}

test("browser: journey, page names, reload, own host and exclusions; it agrees with the server", { skip: !hasPhp && "needs php" }, () => {
  const { page, browser, tick } = journey();
  const MIN = 60e3;
  let b = browser();
  page(b, "https://example.org/", { title: "Home | Acme Plumbing & Gas" });
  tick(10 * MIN);
  page(b, "https://example.org/services/", { title: "Services - Acme Plumbing & Gas" });
  tick(31 * MIN);
  const after = page(b, "https://example.org/our-prices-2025", { title: "Our prices | Acme Plumbing & Gas" }).fields();
  assert.deepEqual([after.visits, after.pages_viewed, after.page_path, after.device], [2, 3, ["Home", "Services", "Pricing"], "mobile"]);

  b = browser();
  page(b, "https://example.org/a/", { title: "A" });
  tick(MIN);
  assert.equal(page(b, "https://example.org/a/", { nav: "reload" }).fields().pages_viewed, 1);

  const own = [["https://example.org/", "https://www.example.org/blog/"], ["https://example.org/", "https://pay.booking.example.net/x"],
    ["https://example.org/", "https://other.example/a?b=1"]].map(([u, r]) => page(browser(), u, { referrer: r }).fields().referrer || "");
  assert.deepEqual(own, ["", "", "https://other.example/a"]);

  const cases = [["https://example.org/?gclid=TEST", "", "Paid Search"], ["https://example.org/?fbclid=TEST", "", "Paid Social"],
    ["https://example.org/?utm_source=news&utm_medium=email", "", "Email"], ["https://example.org/", "https://chatgpt.com/", "AI Assistant"],
    ["https://example.org/", "https://www.google.co.uk/", "Organic Search"], ["https://example.org/", "https://m.facebook.com/", "Organic Social"],
    ["https://example.org/?utm_source=partner", "", "Other campaign"], ["https://example.org/", "https://www.example.net/list", "Referral"],
    ["https://example.org/", "", "Direct"]];
  for (const [url, referrer, channel] of cases) {
    const b2 = browser();
    const p = page(b2, url, { referrer, message: MESSAGE });
    p.submit();
    const dl = page(b2, "https://example.org/thankyou").window.dataLayer || [];
    const server = php(`attribution_posted(${j({ notes: MESSAGE, attribution: JSON.stringify(p.hidden()) })})`, JOURNEY_SETTINGS);
    assert.equal(server.lead_channel, channel, url + " " + referrer);
    assert.equal(dl.length, 1);
    assert.deepEqual([dl[0].lead_channel, dl[0].intent_score], [server.lead_channel, Number(server.intent_score)]);
  }
});

test("browser: generate_lead once on the thank-you page with lead_channel and intent_score; a new journey after", { skip: !hasPhp && "needs php" }, () => {
  const { page, browser, tick } = journey();
  const b = browser();
  page(b, "https://example.org/");
  tick(31 * 60e3);
  page(b, "https://example.org/services/");
  const p = page(b, "https://example.org/contact/", { message: MESSAGE });
  for (let i = 0; i < 5; i++) p.input(30e3);
  p.submit();
  const thanks = page(b, "https://example.org/thankyou");
  const refresh = page(b, "https://example.org/thankyou");
  // JSON round trip: plain objects (the page ran in its own realm).
  assert.deepEqual(JSON.parse(JSON.stringify(thanks.window.dataLayer)), [{ event: "generate_lead", form_name: "Lead form", lead_source: "direct", lead_medium: "",
    lead_channel: "Direct", intent_score: 45 }]);
  assert.equal(refresh.window.dataLayer, undefined); // a refresh pushes nothing
  const server = php(`attribution_posted(${j({ notes: MESSAGE, attribution: JSON.stringify(p.hidden()) })})`);
  assert.equal(server.intent_score, "45");
  const next = page(b, "https://example.org/").fields();
  assert.deepEqual([next.visits, next.pages_viewed, next.previous_enquiries.length], [1, 1, 1]);
});
