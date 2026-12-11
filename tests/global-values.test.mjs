// Global values (config/global-values.php): tokens() with the built-ins from config.php's contact values and the
// custom $global_values: known and custom tokens replaced, a built-in over a custom value of the same name, unknown
// and empty tokens kept as typed, values escaped for HTML (plain with $html false). Run: npm test (needs the php CLI).
import { test } from "node:test";
import assert from "node:assert/strict";
import { spawnSync } from "node:child_process";
import fs from "node:fs";
import os from "node:os";
import path from "node:path";
import { fileURLToPath } from "node:url";

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");
const hasPhp = spawnSync("php", ["-v"], { encoding: "utf8" }).status === 0;
const tmp = fs.mkdtempSync(path.join(os.tmpdir(), "lp-global-values-"));
process.on("exit", () => fs.rmSync(tmp, { recursive: true, force: true }));
const skip = !hasPhp && "needs php";

// Run tokens() over each text with the given config values; returns the outputs in order.
let n = 0;
function run(texts, { phone = "1300 000 000", href = "tel:+611300000000", email = "hello@example.com", values = {}, html = true } = {}) {
  const file = path.join(tmp, `t${n++}.php`);
  const j = (v) => `json_decode(${JSON.stringify(JSON.stringify(v))}, true)`;
  fs.writeFileSync(
    file,
    `<?php define('LP_APP', true); putenv('SITE_TIMEZONE=Australia/Sydney');
$phone_number = ${JSON.stringify(phone)}; $href_phone_number = ${JSON.stringify(href)}; $emailcont = ${JSON.stringify(email)};
$global_values = ${j(values)};
require ${JSON.stringify(path.join(root, "config", "env.php").replace(/\\/g, "/"))};
require ${JSON.stringify(path.join(root, "config", "global-values.php").replace(/\\/g, "/"))};
echo json_encode(array_map(fn($t) => tokens($t, ${html ? "true" : "false"}), ${j(texts)}), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);`
  );
  const r = spawnSync("php", [file], { encoding: "utf8" });
  assert.equal(r.status, 0, r.stderr + r.stdout);
  return JSON.parse(r.stdout);
}

test("the built-ins: phone, tel (digits and + only), email, year", { skip }, () => {
  const [phone, tel, email, year] = run(["Call {phone}", "tel:{tel}", "{email}", "© {year}"]);
  assert.equal(phone, "Call 1300 000 000");
  assert.equal(tel, "tel:+611300000000");
  assert.equal(email, "hello@example.com");
  assert.match(year, /^© 20\d\d$/);
  // Without $href_phone_number, {tel} comes from the display number.
  assert.deepEqual(run(["{tel}"], { href: "", phone: "(02) 0000 0000" }), ["0200000000"]);
});

test("custom values are replaced; a built-in wins over a custom value of the same name", { skip }, () => {
  const values = { price_day_pass: "$25", hours: "Mon to Fri", phone: "0400 000 000", email: "other@example.com" };
  assert.deepEqual(run(["Day pass {price_day_pass}, {hours}.", "{phone} {email}"], { values }),
    ["Day pass $25, Mon to Fri.", "1300 000 000 hello@example.com"]);
  // An empty built-in stays as typed (QA sees it); the custom value of its name still never shows.
  assert.deepEqual(run(["Call {phone}"], { phone: "", href: "", values }), ["Call {phone}"]);
});

test("unknown, malformed and empty tokens are left as typed", { skip }, () => {
  const texts = ["{unknown} stays", "{Phone} {phone number} {ph-one} {}", "no tokens", ""];
  assert.deepEqual(run(texts, { values: { Bad: "x", "with space": "y" } }), texts);
});

test("values are escaped for HTML; plain text with html false", { skip }, () => {
  const values = { offer: `<b>"50% off" & 'more'</b>` };
  assert.deepEqual(run(["<p>{offer}</p>"], { values }), ["<p>&lt;b&gt;&quot;50% off&quot; &amp; &apos;more&apos;&lt;/b&gt;</p>"]);
  assert.deepEqual(run(["{offer}"], { values, html: false }), [values.offer]);
});

test("every page has tokens(): config/functions.php loads it", () => {
  assert.match(fs.readFileSync(path.join(root, "config", "functions.php"), "utf8"), /require_once __DIR__ \. '\/global-values\.php';/);
  assert.match(fs.readFileSync(path.join(root, "data", "global-content.php"), "utf8"), /^\$global_values = \[/m);
});

test("the head and the JSON-LD print titles, descriptions and structured data through tokens()", { skip }, () => {
  const header = fs.readFileSync(path.join(root, "partials", "header.php"), "utf8");
  assert.match(header, /\$metaTitle = tokens\(.*, false\);/);
  assert.match(header, /\$metaDesc {2}= tokens\(\(string\) \$description, false\);/);
  assert.doesNotMatch(header, /e\(\$description\)/);
  const file = path.join(tmp, `jsonld${n++}.php`);
  fs.writeFileSync(
    file,
    `<?php define('LP_APP', true); putenv('SITE_TIMEZONE=Australia/Sydney');
$phone_number = "1300 000 000"; $href_phone_number = ""; $emailcont = "hello@example.com";
$global_values = ["price_day_pass" => "$25 & up"];
$site = "Example"; $site_url = "https://example.test/";
$business = ["name" => "Example", "telephone" => "{phone}", "priceRange" => "From {price_day_pass}"];
$faqs = ["How much?" => "A day pass is {price_day_pass}. {unknown_x}"];
require ${JSON.stringify(path.join(root, "config", "env.php").replace(/\\/g, "/"))};
require ${JSON.stringify(path.join(root, "config", "global-values.php").replace(/\\/g, "/"))};
require ${JSON.stringify(path.join(root, "partials", "jsonld.php").replace(/\\/g, "/"))};`
  );
  const r = spawnSync("php", [file], { encoding: "utf8" });
  assert.equal(r.status, 0, r.stderr + r.stdout);
  const doc = JSON.parse(r.stdout.replace(/^[\s\S]*?<script type="application\/ld\+json">/, "").replace(/<\/script>[\s\S]*$/, ""));
  const [biz, faq] = doc["@graph"];
  assert.equal(biz.telephone, "1300 000 000");
  assert.equal(biz.priceRange, "From $25 & up");
  assert.equal(faq.mainEntity[0].acceptedAnswer.text, "A day pass is $25 & up. {unknown_x}");
});
