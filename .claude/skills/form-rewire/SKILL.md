---
name: form-rewire
description: Re-syncs partials/form.php when the contact form HTML in partials/main.php has changed (different field names, different validation, different email rows). Triggers on "update form.php", "rewire the form", "the form fields changed", "connect the form to the HTML", or after building or replacing a form section.
---

# Form Rewire

`partials/form.php` is the POST handler. Its field extraction, validation, and email body are tied to whatever form markup is in `partials/main.php`. When the design changes, re-wire the handler to match.

Read `partials/form.php` in full before editing. Line numbers drift — anchor on the numbered comment markers (`// 3) Sanitize & assign form fields`), never on a line number.

---

## NON-NEGOTIABLE — read before touching anything

These are load-bearing. Breaking any one loses leads silently, with no error anywhere.

### Field names the handler reads

| Purpose | `name` attribute | Read at |
|---|---|---|
| reCAPTCHA token | **`token`** | `$_POST['token']` |
| Honeypot | **`honeypot`** | `$_POST['honeypot']` |

```html
<input type="hidden" name="token" class="recaptchaResponse">
<input type="hidden" name="honeypot">
```

`partials/footer.php` writes the token by **CSS class** (`.recaptchaResponse`), not by name. So if you rename the input to `g-recaptcha-response`, the JS still populates it and everything *looks* fine — but `form.php` reads `$_POST['token']`, finds nothing, and throws "No reCAPTCHA token" on **every** submission. The form dies completely and silently. Same for the honeypot: rename it and it never fires, so every bot gets through.

Never rename these two.

### Phone validation — Australian numbers only

Every project using this boilerplate is Australian. The handler accepts **only** AU mobile and landline numbers. Do not swap in a US, UK, or "international" pattern, and do not relax it to accept `+61` without normalising first.

```php
// Digits only — strips spaces, +, (), and dashes before validating
$contact_number = preg_replace('/\D+/', '', trim($_POST['contact_number'] ?? ''));

// AU: 10 digits starting 0, second digit 2/3/4/7/8
// 04xx = mobile - 02/03/07/08 = landline area codes
if (!preg_match('/^0[23478]\d{8}$/', $contact_number)) {
    throw new Exception('Please enter a valid Australian phone number.');
}
```

The character class is `[23478]` — **not** `[2|3|4|7|8]`. Inside `[]` a pipe is a literal character, so the second form also matches a `|`. It is currently harmless because `preg_replace('/\D+/','',…)` runs first and strips pipes, but it is wrong as written and one edit away from being a real hole.

The form field itself should be `type="tel"`, and must **not** carry a `pattern` attribute that conflicts with the server rule — browser-side rejection before submit produces a worse message than the server's.

### Security rules

- Any value that reaches an email **header** (`From`, `Reply-To`, `Subject`, `Cc`, `Bcc`) goes through `header_safe()` first. `strip_tags()` does **not** remove `\r\n`, so without it `full_name=Bob\r\nBcc: evil@x.com` injects headers.
- Exception messages are JSON-encoded into a JS `alert()` with `JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT`. Never `addslashes()` — it doesn't escape `</script>`.
- The reCAPTCHA score floor is `0.5`. Don't lower it without a reason.
- All mail sending stays in `form.php`. Never call `mail()` or instantiate PHPMailer anywhere else.

---

## Workflow

### 1. Inventory the form markup in `main.php`

For every `<input>`, `<select>`, `<textarea>` inside the form, record: `name`, `type`, whether `required`, any constraint, and the visible label. The labels become the email row headings, so keep the wording.

Confirm the form posts to the clean URL:

```html
<form method="POST" action="<?= $basePath ?>partials/form">
```

Not `action="/partials/form.php"` (hardcoded) and not `action="form.php"` (relative). It must be extensionless: `.htaccess` 301-redirects any `.php` URL to its clean form, and browsers downgrade a 301'd POST to GET — the body is lost and `form.php` answers 405.

### 2. Update field extraction

Find the `// 3) Sanitize & assign form fields` marker. Match the sanitiser to the field type:

```php
// Plain text
$full_name = strip_tags(trim($_POST['full_name'] ?? ''));

// Email — validate, don't sanitize-then-validate
$email_address = filter_var(trim($_POST['email'] ?? ''), FILTER_VALIDATE_EMAIL);

// Phone — digits only (see AU rule above)
$contact_number = preg_replace('/\D+/', '', trim($_POST['contact_number'] ?? ''));

// Select — whitelist against known values, never trust the POST
$allowed_services = ['Repair', 'Install', 'Maintenance'];
$service = in_array($_POST['service'] ?? '', $allowed_services, true) ? $_POST['service'] : '';

// Optional textarea
$notes = strip_tags(trim($_POST['notes'] ?? ''));
```

### 3. Update the required-field check

```php
if (!$full_name || !$contact_number || !$email_address) {
    throw new Exception('Please complete all required fields.');
}
if (!filter_var($email_address, FILTER_VALIDATE_EMAIL)) {
    throw new Exception('Invalid email address.');
}
```

### 4. Update the email body

The email body is built in a `<<<HTML` heredoc.

**Heredocs do not execute PHP tags.** Writing a `<?=` echo tag inside one puts that text into the email *literally* — the client receives PHP source instead of the lead's name, and you only find out when someone reads their inbox. Heredocs interpolate variables directly:

```
CORRECT   <td style="padding:10px;">{$full_name}</td>
WRONG     <td style="padding:10px;"><?= htmlspecialchars($full_name) ?></td>
```

To escape for HTML, escape **before** the heredoc, into a separate variable:

```php
$full_name_e = htmlspecialchars($full_name, ENT_QUOTES | ENT_HTML5, 'UTF-8');
$notes_e     = htmlspecialchars($notes,     ENT_QUOTES | ENT_HTML5, 'UTF-8');
// …then use {$full_name_e} inside the heredoc
```

`strip_tags()` on input is not a substitute — it removes tags but leaves `&` and a lone `<` unencoded, so `Smith & Sons` renders as a broken entity.

Add or remove one `<tr>` per field, keeping the two-column label/value pattern. Optional fields wrap in `if ($notes !== '')` so empty rows don't render.

### 5. Match the email design to the client's brand

The template's header bar, footer bar, and logo should match the landing page you just built. Read the brand colours from `assets/css/source/critical.css :root` (`--brand-primary`, `--brand-secondary`) and write the hex values **directly** into the template — CSS custom properties do not work in email clients, so `var(--brand-primary)` renders as nothing.

House style, consistent across projects: dark header bar with the centred logo, "Dear Team," greeting, bordered detail table, follow-up line, sign-off, footer bar.

Give the logo `width`, `height`, and an inline `color` so its **alt text** stays readable — Outlook blocks remote images by default, and on a dark header bar unstyled alt text is dark-on-dark, i.e. an empty band:

```html
<img src="{$logoUrl}" alt="{$siteName}" width="175" height="60"
     style="display:block;border:0;color:#ffffff;font-size:16px;font-weight:bold;">
```

### 6. Update the subject

Make it scannable in a full inbox:

```php
$subject = "New enquiry from {$full_name}";
```

Keep the noun matching the form ("quote request", "booking", "enquiry"). Avoid words like "loan", "free", "urgent" — they carry spam weight.

### 7. Verify

- Submit empty → alert naming the missing fields
- Submit `abc` as phone → "valid Australian phone number"
- Submit `0412345678` → accepted; submit `0512345678` → rejected (5 is not a valid AU second digit)
- Submit `bad@` as email → email validation message
- Submit valid → reCAPTCHA passes → email arrives → redirect to `thankyou`
- **Open the received email** and confirm no literal PHP echo tag appears anywhere
- Confirm the honeypot input is present, empty, and named `honeypot`

---

## Reply format

```
## Form rewired

### Fields synced (main.php -> form.php)
full_name, email, contact_number, service, notes

### Validation
- Required: full_name, email, contact_number
- Email: FILTER_VALIDATE_EMAIL
- Phone: AU only /^0[23478]\d{8}$/
- service whitelisted: ['Repair','Install','Maintenance']

### Security preserved
- token + honeypot field names unchanged
- header_safe() on all header values
- reCAPTCHA score floor 0.5

### Email
- Subject: "New enquiry from {name}"
- Header bar #<hex> from critical.css --brand-primary
- All values escaped before the heredoc

### Verified
- 0412345678 accepted / 0512345678 rejected / abc rejected
- No literal PHP echo tag in the received email
```

## Project assumptions

- `partials/form.php` is the only form handler
- `header_safe()` defined in `form.php`
- reCAPTCHA v3, token written by `class="recaptchaResponse"`, read as `$_POST['token']`
- Honeypot read as `$_POST['honeypot']`
- Email body in a `<<<HTML` heredoc (variable interpolation, no PHP tags)
