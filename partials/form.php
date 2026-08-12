<?php
require_once __DIR__ . '/../config/config.php';

/**
 * POST the token to Google's siteverify endpoint.
 *
 * Uses cURL when available, and falls back to a stream context otherwise.
 * The old version called curl_init() unguarded: on a host without ext-curl
 * that throws an Error, and Error does not extend Exception — so the
 * catch block at the bottom of this file never ran and the visitor got a
 * blank 500 instead of a message. Some minimal/hardened shared hosts, and
 * some cPanel PHP selectors with a trimmed extension set, ship without it.
 *
 * @return string|false  Raw JSON response, or false on transport failure.
 */
function verify_recaptcha(string $secret, string $response)
{
  $endpoint = 'https://www.google.com/recaptcha/api/siteverify';
  $payload  = http_build_query([
    'secret'   => $secret,
    'response' => $response,
  ]);

  // --- Preferred: cURL ---
  if (function_exists('curl_init')) {
    $c = curl_init($endpoint);
    curl_setopt($c, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($c, CURLOPT_POST, true);
    curl_setopt($c, CURLOPT_POSTFIELDS, $payload);
    curl_setopt($c, CURLOPT_TIMEOUT, 10);
    curl_setopt($c, CURLOPT_CONNECTTIMEOUT, 5);
    $result = curl_exec($c);
    // PHP 8+ auto-closes curl handles when they go out of scope; explicit
    // curl_close() is deprecated and a no-op.
    return $result ?: false;
  }

  // --- Fallback: stream wrapper (needs allow_url_fopen) ---
  if (ini_get('allow_url_fopen')) {
    $ctx = stream_context_create([
      'http' => [
        'method'        => 'POST',
        'header'        => "Content-Type: application/x-www-form-urlencoded\r\n"
                         . "Content-Length: " . strlen($payload) . "\r\n",
        'content'       => $payload,
        'timeout'       => 10,
        'ignore_errors' => true,
      ],
      'ssl' => [
        'verify_peer'      => true,
        'verify_peer_name' => true,
      ],
    ]);
    $result = @file_get_contents($endpoint, false, $ctx);
    return $result ?: false;
  }

  // Neither transport available — the caller turns this into a clear message.
  return false;
}

/**
 * Is this address at a free consumer mail provider?
 *
 * Used to decide whether to set a Reply-To header. SpamAssassin's
 * FREEMAIL_FORGED_REPLYTO rule fires when Reply-To is freemail but From is a
 * business domain — the classic phishing shape — and scores 2.1-2.5 out of a
 * 5.0 spam threshold. That is the single largest penalty on this email, and it
 * applies to most consumer leads on a landing page.
 *
 * When true, we omit Reply-To and surface the address prominently in the body
 * instead, so nothing is lost but the penalty disappears.
 */
function is_freemail(string $email): bool
{
  $at = strrpos($email, '@');
  if ($at === false) return false;
  $domain = strtolower(substr($email, $at + 1));

  $freemail = [
    'gmail.com', 'googlemail.com', 'hotmail.com', 'hotmail.co.uk', 'outlook.com',
    'live.com', 'live.com.au', 'live.co.uk', 'msn.com', 'aol.com', 'yahoo.com',
    'yahoo.com.au', 'yahoo.co.uk', 'ymail.com', 'icloud.com', 'me.com', 'mac.com',
    'proton.me', 'protonmail.com', 'gmx.com', 'gmx.net', 'yandex.com', 'mail.ru',
    'zoho.com', 'fastmail.com', 'tutanota.com', 'hey.com', 'bigpond.com',
    'bigpond.net.au', 'optusnet.com.au', 'iinet.net.au', 'tpg.com.au',
  ];
  return in_array($domain, $freemail, true);
}

/**
 * Encode a UTF-8 body as quoted-printable, wrapped at 76 chars.
 *
 * Replaces Content-Transfer-Encoding: 8bit, which requires the receiving MTA to
 * advertise 8BITMIME. QP is universally safe and clears MIME_QP_LONG_LINE.
 */
function qp_encode(string $s): string
{
  return quoted_printable_encode($s);
}

/**
 * Build the plain-text alternative from the field data.
 *
 * Authored from $fields rather than strip_tags() on the HTML, so a future
 * redesign of the HTML template can never silently degrade the text part.
 */
function build_plain_text(array $fields, string $siteName, string $replyNotice = ''): string
{
  $out = "New enquiry\n" . str_repeat('=', 40) . "\n\n";
  if ($replyNotice !== '') {
    $out .= $replyNotice . "\n\n";
  }
  $width = 0;
  foreach (array_keys($fields) as $label) {
    $width = max($width, strlen($label));
  }
  foreach ($fields as $label => $value) {
    $out .= str_pad($label . ':', $width + 2) . $value . "\n";
  }
  $out .= "\nPlease follow up with this prospect at your earliest convenience.\n\n";
  $out .= "--\n" . $siteName . "\n";
  return $out;
}

/**
 * Strip CR/LF (and any other control chars) from a value before it goes into
 * an email header. Without this, attacker input like "Bob\r\nBcc: evil@x.com"
 * would inject extra headers — the classic email-header-injection vuln.
 *
 * Use this on ANY user-supplied value that ends up in a header (From, Reply-To,
 * Subject, Cc, Bcc, etc.). Body fields don't need it.
 */
function header_safe(string $value): string
{
  // Remove all ASCII control chars (0x00–0x1F, 0x7F) which includes \r and \n
  return trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value));
}

/**
 * Send the form email via SMTP using the bundled PHPMailer (lib/PHPMailer/).
 *
 * Called only when SMTP_HOST is set in .env. SMTP credentials, port, and
 * encryption all come from environment variables. Returns true on success,
 * false on any SMTP-side failure (auth rejected, connection refused, etc.).
 *
 * @return bool
 */
function sendViaSmtp(
  string $to,
  string $subject,
  string $html,
  string $text,
  string $no_reply_email,
  string $siteName,
  string $reply_to_email,
  string $reply_to_name,
  string $cc_email,
  string $bcc_email,
  string $messageId
): bool {
  require_once __DIR__ . '/../lib/PHPMailer/PHPMailer.php';
  require_once __DIR__ . '/../lib/PHPMailer/SMTP.php';
  require_once __DIR__ . '/../lib/PHPMailer/Exception.php';

  $mail = new \PHPMailer\PHPMailer\PHPMailer(true);

  try {
    // Transport — SMTP with auth
    $mail->isSMTP();
    $mail->Host       = env('SMTP_HOST', '');
    $mail->Port       = (int) env('SMTP_PORT', '587');
    $mail->SMTPAuth   = true;
    $mail->Username   = env('SMTP_USER', '');
    $mail->Password   = env('SMTP_PASS', '');

    // Encryption: tls (STARTTLS, port 587) | ssl/smtps (port 465) | none
    $encryption = strtolower(env('SMTP_ENCRYPTION', 'tls'));
    if ($encryption === 'ssl' || $encryption === 'smtps') {
      $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
    } elseif ($encryption === '' || $encryption === 'none') {
      $mail->SMTPSecure  = false;
      $mail->SMTPAutoTLS = false;
    } else {
      $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    }

    $mail->CharSet = 'UTF-8';
    // quoted-printable, not 8bit — 8bit needs the receiving MTA to advertise
    // 8BITMIME. Matches the mail() path so both transports emit the same thing.
    $mail->Encoding = \PHPMailer\PHPMailer\PHPMailer::ENCODING_QUOTED_PRINTABLE;
    // Don't advertise the mailer version to spam filters.
    $mail->XMailer = ' ';

    // Addresses
    $fromName = env('SMTP_FROM_NAME', '') ?: $siteName;
    $mail->setFrom($no_reply_email, $fromName);
    $mail->addAddress($to);
    if ($reply_to_email !== '') {
      $mail->addReplyTo($reply_to_email, $reply_to_name);
    }
    foreach (array_filter(array_map('trim', explode(',', $cc_email))) as $cc) {
      $mail->addCC($cc);
    }
    foreach (array_filter(array_map('trim', explode(',', $bcc_email))) as $bcc) {
      $mail->addBCC($bcc);
    }

    // Message
    $mail->MessageID = $messageId;
    $mail->isHTML(true);
    $mail->Subject = $subject;
    $mail->Body    = $html;
    // Use the authored text part, NOT strip_tags() on the HTML. The old
    // derivation produced a wall of collapsed whitespace and table markup
    // remnants, and would silently degrade whenever the HTML was redesigned.
    $mail->AltBody = $text;

    return $mail->send();
    // Non-capturing catch — `catch (Exception)` without a variable — is PHP
    // 8.0+ syntax and a fatal ParseError on 7.4. Keep the $e.
  } catch (\PHPMailer\PHPMailer\Exception $e) {
    // ErrorInfo carries the SMTP-side error; surfaces in PHP error log.
    // In dev mode (set in config.php), this also reaches the browser.
    error_log('SMTP send failed: ' . $mail->ErrorInfo);
    return false;
  }
}

// Only allow POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405);
  exit('Method Not Allowed');
}

try {
  // 1) Honeypot
  if (!empty($_POST['honeypot'] ?? '')) {
    throw new Exception('Bot detected');
  }
  // 2) reCAPTCHA token
  if (empty($_POST['token'] ?? '')) {
    throw new Exception('No reCAPTCHA token');
  }

  // verify reCAPTCHA (POST — keeps secret out of server logs)
  $verify = verify_recaptcha($recaptcha_server_secret, $_POST['token']);
  if ($verify === false) {
    // Distinguishes "no way to reach Google" from "Google said no", so a host
    // missing both ext-curl and allow_url_fopen produces an actionable message
    // in the log instead of a silent, permanent rejection of every lead.
    error_log('reCAPTCHA transport failed: no cURL and allow_url_fopen is off, or the request timed out.');
    throw new Exception('Could not verify the form right now. Please try again in a moment.');
  }
  $recap = json_decode($verify);
  if (!$recap || empty($recap->success) || $recap->success !== true) {
    throw new Exception('reCAPTCHA verification failed.');
  }
  // score is only present on v3 responses. Reading it unguarded on a v2 key
  // emits "Undefined property" and null < 0.5 is true, so EVERY submission was
  // rejected with the misleading "Low reCAPTCHA score" — masking the real
  // problem, which is that the wrong key type is configured.
  if (!isset($recap->score)) {
    error_log('reCAPTCHA response has no score — v2 keys configured? v3 keys are required.');
    throw new Exception('Captcha misconfigured. Please contact the site owner.');
  }
  if ($recap->score < 0.5) {
    throw new Exception('Low reCAPTCHA score. Please try again.');
  }

  // 3) Collect form fields
  // Deliberately NOT strip_tags(). Escaping belongs at the output boundary,
  // and it happens there: htmlspecialchars() for the email body,
  // header_safe() for anything entering a header. strip_tags() on input is
  // both redundant and lossy — it silently deletes legitimate customer text
  // ("3 <units> ASAP" arrived as "3  ASAP", "Smith <Ltd>" lost its suffix),
  // and it never protected the HTML context anyway since it leaves & and a
  // lone < unencoded.
  //
  // Length caps stop a bot posting megabytes into the email body.
  $full_name       = mb_substr(trim($_POST['full_name'] ?? ''), 0, 200);
  $contact_number  = preg_replace('/\D+/', '', trim($_POST['contact_number'] ?? ''));
  $email_address   = mb_substr(trim($_POST['email'] ?? ''), 0, 254); // RFC 5321 max
  $notes           = mb_substr(trim($_POST['notes'] ?? ''), 0, 5000);

  // 4) Required checks
  if (!$full_name || !$contact_number || !$email_address) {
    throw new Exception('Please complete all required fields.');
  }
  // Australian phone numbers only — pattern lives in config/config.php.
  if (!preg_match($phone_pattern, $contact_number)) {
    throw new Exception($phone_error);
  }
  // Validate directly. FILTER_SANITIZE_EMAIL first would silently *repair* an
  // invalid address into a valid-looking one (a<script>@b.com -> ascript@b.com)
  // and then accept it.
  if (!filter_var($email_address, FILTER_VALIDATE_EMAIL)) {
    throw new Exception('Invalid email address.');
  }

  // 5) Build email
  $to       = $admin_email;
  if ($to === '') {
    error_log('FORM_ADMIN_EMAIL is not set in .env — form submission had nowhere to go.');
    throw new Exception('This form is not configured yet. Please contact the site owner.');
  }
  $subject  = str_replace('{name}', $full_name, $email_subject);
  $year     = date('Y');
  $logoUrl  = $baseUrl . 'assets/images/logo.png';
  $siteName = $site;

  // ---- Smart Reply-To (see is_freemail() for the full reasoning) ----
  // Business-domain lead  -> normal Reply-To header, no spam penalty.
  // Freemail lead         -> no Reply-To; address shown at the top of the body.
  $leadIsFreemail = is_freemail($email_address);
  $replyNoticeTxt = $leadIsFreemail ? 'Reply to this lead: ' . $email_address : '';

  // ---- Escape every user value ONCE, before it reaches the heredoc ----
  // Heredocs interpolate; they do NOT execute PHP tags. Escaping has to happen
  // out here, not inline in the template.
  $e = function ($v) {
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
  };
  $full_name_e      = $e($full_name);
  $email_address_e  = $e($email_address);
  $contact_number_e = $e($contact_number);
  $notes_e          = $e($notes);
  $siteName_e       = $e($siteName);

  // Ordered field list — drives BOTH the HTML table and the plain-text part,
  // so the two can never drift apart.
  $fields = [
    'Full Name'      => $full_name,
    'Email Address'  => $email_address,
    'Contact Number' => $contact_number,
  ];
  if ($notes !== '') {
    $fields['Notes'] = $notes;
  }

  // ------------------------------------------------------------------
  //  HTML part — house style. Per project, change only:
  //    $emailHeaderBg / $emailFooterBg  (from critical.css --brand-*)
  //    the logo, and the copy strings.
  //  CSS custom properties do NOT work in email clients, so these are
  //  literal hex values, never var(--brand-primary).
  // ------------------------------------------------------------------
  $emailHeaderBg   = '#1a1a1a';   // dark bar behind the logo
  $emailFooterBg   = '#f9f9f9';
  $emailFooterText = '#777777';

  // Build the detail rows from $fields so the HTML and plain-text parts
  // can never drift apart.
  $rowsHtml = '';
  foreach ($fields as $label => $value) {
    $l = $e($label);
    $v = nl2br($e($value));
    $rowsHtml .=
      '<tr>'
      . '<td width="35%" style="padding:10px; background-color:#fafafa; border:1px solid #dddddd; font-weight:bold; vertical-align:top;">'
      . $l . ':</td>'
      . '<td style="padding:10px; background-color:#ffffff; border:1px solid #dddddd;">'
      . $v . '</td>'
      . '</tr>';
  }

  // Freemail leads get the address as a prominent body line instead of a
  // Reply-To header (see is_freemail()).
  $replyNoticeHtml = '';
  if ($leadIsFreemail) {
    $replyNoticeHtml =
      '<p style="margin:0 0 18px 0; padding:12px 14px; background-color:#f0f7ff;'
      . ' border-left:4px solid ' . $emailHeaderBg . '; font-size:15px; line-height:1.5;">'
      . '<strong>Reply to this lead:</strong> '
      . '<a href="mailto:' . $email_address_e . '" style="color:#1a56db; text-decoration:underline;">'
      . $email_address_e . '</a></p>';
  }

  $html = <<<HTML
<!DOCTYPE html>
<html lang="en">
  <head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>New enquiry</title>
  </head>
  <body style="margin:0; padding:0; background-color:#f4f4f4;">
    <span style="display:none !important; font-size:1px; line-height:1px; max-height:0; max-width:0; opacity:0; overflow:hidden;">
      A new enquiry has been submitted. See details below.
    </span>

    <table width="100%" cellpadding="0" cellspacing="0" border="0" align="center"
      style="background-color:#f4f4f4; padding:20px 0; margin:0;">
      <tr>
        <td align="center">
          <table width="600" cellpadding="0" cellspacing="0" border="0"
            style="background-color:#ffffff; border-collapse:collapse; font-family:Arial,Helvetica,sans-serif; color:#333333; margin:0 auto;">

            <tr>
              <td align="center" style="padding:20px; background-color:{$emailHeaderBg};">
                <a href="{$baseUrl}" target="_blank" style="text-decoration:none;">
                  <img src="{$logoUrl}"
                       alt="{$siteName_e}"
                       width="175" height="60"
                       style="display:block; border:0; outline:none; text-decoration:none; color:#ffffff; font-size:16px; font-weight:bold;">
                </a>
              </td>
            </tr>

            <tr>
              <td style="padding:20px;">
                {$replyNoticeHtml}
                <p style="margin:0 0 15px 0; font-size:16px; line-height:1.5;"><strong>Dear Team,</strong></p>
                <p style="margin:0 0 20px 0; font-size:14px; line-height:1.5;">
                  A new enquiry has arrived. Below are the submitted details:
                </p>
              </td>
            </tr>

            <tr>
              <td style="padding:0 20px 20px 20px;">
                <table width="100%" cellpadding="0" cellspacing="0" border="0"
                  style="border-collapse:collapse; font-size:14px;">
                  {$rowsHtml}
                </table>
              </td>
            </tr>

            <tr>
              <td style="padding:0 20px 20px 20px;">
                <p style="margin:0 0 15px 0; font-size:14px; line-height:1.5;">
                  Please follow up with this prospect at your earliest convenience.
                </p>
                <p style="margin:0; font-size:14px; line-height:1.5;">
                  Kind regards,<br>
                  <strong>{$siteName_e}</strong><br>
                  <em>Customer Success Team</em>
                </p>
              </td>
            </tr>

            <tr>
              <td align="center"
                style="padding:20px; background-color:{$emailFooterBg}; font-size:12px; color:{$emailFooterText};">
                &copy; {$year} {$siteName_e}. All rights reserved.
              </td>
            </tr>

          </table>
        </td>
      </tr>
    </table>
  </body>
</html>
HTML;

  // ------------------------------------------------------------------
  //  Plain-text part
  // ------------------------------------------------------------------
  // Authored from $fields, NOT strip_tags() on the HTML — so a redesign of the
  // template above can never silently degrade the text alternative.
  // An HTML-only message trips SpamAssassin MIME_HTML_ONLY, and a real text
  // part is long-standing deliverability practice at Gmail and Outlook.
  $text = build_plain_text($fields, $siteName, $replyNoticeTxt);

  // ------------------------------------------------------------------
  //  6) Headers — identical for both transports
  // ------------------------------------------------------------------
  // RFC 5322 Message-ID on the no-reply domain helps DMARC alignment.
  // X-Mailer is deliberately NOT set: advertising "PHP/8.1.31" identifies the
  // mailer to spam filters without any upside.
  $messageId = '<' . bin2hex(random_bytes(16)) . '@' . $emailDomain . '>';
  $boundary  = 'bnd_' . bin2hex(random_bytes(12));

  // header_safe() strips CR/LF and other control chars. strip_tags() does NOT
  // remove \r\n, so without this `full_name=Bob\r\nBcc: evil@x.com` would
  // inject headers. Applied to the subject too — it also carries user input.
  $full_name_h = header_safe($full_name);
  $siteName_h  = header_safe($siteName);
  $subject_h   = header_safe($subject);

  $headers  = "MIME-Version: 1.0\r\n";
  $headers .= "Content-Type: multipart/alternative; boundary=\"{$boundary}\"\r\n";
  $headers .= "From: {$siteName_h} <{$no_reply_email}>\r\n";
  // Reply-To only for business-domain leads. A freemail Reply-To against a
  // business From is the phishing shape SpamAssassin scores 2.1-2.5 for
  // (FREEMAIL_FORGED_REPLYTO) — by far the largest penalty on this message.
  if (!$leadIsFreemail) {
    $headers .= "Reply-To: {$full_name_h} <{$email_address}>\r\n";
  }
  $headers .= "Return-Path: <{$no_reply_email}>\r\n";
  $headers .= "Message-ID: {$messageId}\r\n";
  $headers .= "Date: " . date('r') . "\r\n";
  if (!empty($cc_email))  $headers .= "Cc: {$cc_email}\r\n";
  if (!empty($bcc_email)) $headers .= "Bcc: {$bcc_email}\r\n";

  // multipart/alternative body. Text part first, HTML second — clients render
  // the LAST part they understand, so HTML wins wherever it is supported.
  // quoted-printable replaces 8bit, which needs the receiving MTA to advertise
  // 8BITMIME; QP is universally safe and wraps at 76 chars.
  $body  = "--{$boundary}\r\n";
  $body .= "Content-Type: text/plain; charset=UTF-8\r\n";
  $body .= "Content-Transfer-Encoding: quoted-printable\r\n\r\n";
  $body .= qp_encode($text) . "\r\n";
  $body .= "--{$boundary}\r\n";
  $body .= "Content-Type: text/html; charset=UTF-8\r\n";
  $body .= "Content-Transfer-Encoding: quoted-printable\r\n\r\n";
  $body .= qp_encode($html) . "\r\n";
  $body .= "--{$boundary}--\r\n";

  // 7) Choose transport: SMTP (if configured in .env) or mail() (default)
  $smtpHost = env('SMTP_HOST', '');
  $sent = false;

  if ($smtpHost !== '') {
    // SMTP path — uses bundled PHPMailer (see lib/PHPMailer/), which builds its
    // own multipart message from Body + AltBody, so it takes $html and $text
    // rather than the pre-assembled $body.
    // Reply-To is passed only for business-domain leads, matching the mail()
    // path exactly — an empty string tells sendViaSmtp() to skip the header.
    $sent = sendViaSmtp(
      $to, $subject_h, $html, $text,
      $no_reply_email, $siteName_h,
      $leadIsFreemail ? '' : $email_address,
      $leadIsFreemail ? '' : $full_name_h,
      $cc_email, $bcc_email,
      $messageId
    );
  } else {
    // mail() path — passes -f to set the envelope sender so SPF on $emailDomain
    // has a chance to align (works on any host that whitelists the web user
    // as a trusted MTA user — most shared hosts do).
    $sent = mail($to, $subject_h, $body, $headers, "-f {$no_reply_email}");
  }

  if ($sent) {
    header('Location: ' . $basePath . 'thankyou');
    exit;
  } else {
    throw new Exception('Failed to send. Please try again later.');
  }
  // Throwable, not Exception. An Error (missing extension function, TypeError,
  // etc.) does NOT extend Exception, so it used to escape this handler and the
  // visitor got a blank 500 — with error_reporting(0) in production, no message
  // and no clue. Catching Throwable means every failure produces a message.
} catch (Throwable $e) {
  error_log('Form submission failed: ' . $e->getMessage());
  // json_encode with HTML-safe flags, not addslashes — addslashes does not
  // escape `</script>` or `<`, so exception text containing those would break
  // out of the <script> context (an XSS vector).
  $msg = json_encode($e->getMessage(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
  echo '<script>alert(' . $msg . ');history.back();</script>';
  exit;
}
