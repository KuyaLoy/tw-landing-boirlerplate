<?php
/**
 * partials/form.php: the lead form's POST endpoint (the only partial that is a
 * real page; .htaccess lets it through).
 *
 * Order: method, attempt limit, honeypot, field checks (all at once, so the
 * visitor sees every error together), reCAPTCHA, send limit, lead email,
 * auto-reply to the visitor (config/autoreply.php; its failure is only logged).
 * Field checks run BEFORE reCAPTCHA: a token is single-use, so a typo no
 * longer burns it.
 *
 * Answers: JSON when the browser asks for it (the JS submit in script.js),
 * else a 303 redirect: to thankyou on success, back to the form with inline
 * errors on failure (config/forms.php). No alert(), no history.back().
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/forms.php';
require_once __DIR__ . '/../config/attribution.php';
require_once __DIR__ . '/../config/lead-email.php';
require_once __DIR__ . '/../config/autoreply.php';
require_once __DIR__ . '/../config/rate-limit.php';

/**
 * An error the visitor may read (anything else gets a generic message).
 * $reason is the machine code sent back with it (see form_back_url()).
 */
class FormError extends Exception
{
  public $reason;

  public function __construct(string $message, string $reason = 'send_failed')
  {
    parent::__construct($message);
    $this->reason = $reason;
  }
}

/**
 * POST the token to Google's siteverify endpoint.
 *
 * Uses cURL when available, and falls back to a stream context otherwise
 * (some trimmed cPanel PHP builds ship without ext-curl).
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

  // Neither transport available: the caller turns this into a clear message.
  return false;
}

/**
 * Is this address at a free consumer mail provider?
 *
 * SpamAssassin's FREEMAIL_FORGED_REPLYTO fires when Reply-To is freemail but
 * From is a business domain (scores 2.1-2.5 of a 5.0 threshold). For freemail
 * leads we omit Reply-To and show the address at the top of the body instead.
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

/** Quoted-printable (universally safe, unlike 8bit; clears MIME_QP_LONG_LINE). */
function qp_encode(string $s): string
{
  return quoted_printable_encode($s);
}

/**
 * Build the plain-text alternative from the field data (not strip_tags() on
 * the HTML, so a redesign of the HTML can never degrade the text part).
 *
 * The intent line comes first, then the form's rows, the two attribution
 * sections and, before the signature, the lead record ("— Lead record —",
 * then "Label: value": the standard's eleven, then the columns, CSV-safe) for
 * a CRM or spreadsheet that reads the email; the same block as the landing
 * page skill's Next.js starter.
 *
 * @param array<string, string> $record attribution_record()
 */
function build_plain_text(array $fields, string $siteName, string $replyNotice, string $header, string $sections, array $record): string
{
  $out = $header . "\n" . str_repeat('=', 40) . "\n\n";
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
  $out .= "\n" . $sections . "\n";
  $out .= "\nPlease follow up with this prospect at your earliest convenience.\n\n";
  $labels = attribution_standard() + attribution_columns();
  $out   .= "— Lead record —\n";
  foreach ($record as $name => $value) {
    $out .= ($labels[$name] ?? $name) . ': ' . $value . "\n";
  }
  $out .= "\n--\n" . $siteName . "\n";
  return $out;
}

/**
 * Strip CR/LF (and any other control chars) from a value before it goes into
 * an email header. Without this, "Bob\r\nBcc: evil@x.com" injects headers.
 * Use on ANY user-supplied value that ends up in a header.
 */
function header_safe(string $value): string
{
  return trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value));
}

/**
 * Send the form email via SMTP using the bundled PHPMailer (lib/PHPMailer/).
 * Called only when SMTP_HOST is set in .env.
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

    $mail->CharSet  = 'UTF-8';
    $mail->Encoding = \PHPMailer\PHPMailer\PHPMailer::ENCODING_QUOTED_PRINTABLE;
    $mail->XMailer  = ' '; // don't advertise the mailer version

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

    $mail->MessageID = $messageId;
    $mail->isHTML(true);
    $mail->Subject = $subject;
    $mail->Body    = $html;
    $mail->AltBody = $text;

    return $mail->send();
  } catch (\PHPMailer\PHPMailer\Exception $e) {
    error_log('SMTP send failed: ' . $mail->ErrorInfo);
    return false;
  }
}

/**
 * Answer a failed submit: JSON for the JS submit, else keep the errors and the
 * typed values for one request and send the visitor back to the form, with
 * ?form_error=<code> for a page that can't read the session (static HTML).
 *
 * JSON: {"ok": false, "code": "<code>", "message": "...", "errors": {"field": "message"}}
 *
 * @param array<string,string> $errors field name => message
 */
function form_fail(array $errors, string $message, int $status = 422, string $code = 'invalid'): void
{
  if (form_wants_json()) {
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    echo json_encode(['ok' => false, 'code' => $code, 'message' => $message, 'errors' => (object) $errors],
      JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
    exit;
  }
  $old = [];
  foreach (['full_name' => 200, 'email' => 254, 'contact_number' => 30, 'notes' => 5000] as $name => $max) {
    $old[$name] = mb_substr(trim((string) ($_POST[$name] ?? '')), 0, $max);
  }
  form_flash_put($errors + ($message !== '' ? ['_form' => $message] : []), $old);
  header('Location: ' . form_back_url($code, array_keys(array_diff_key($errors, ['_form' => 1]))), true, 303);
  exit;
}

/** Answer a successful submit (or a bot we pretend to accept). */
function form_success(): void
{
  global $basePath;
  $to = $basePath . 'thankyou';
  if (form_wants_json()) {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    echo json_encode(['ok' => true, 'redirect' => $to], JSON_UNESCAPED_SLASHES);
    exit;
  }
  header('Location: ' . $to, true, 303);
  exit;
}

/** Local dry run: write the email to storage/mail/ instead of sending it. */
function write_dry_run_mail(string $to, string $subject, string $headers, string $body): bool
{
  $file = storage_dir('mail') . '/' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.eml';
  $ok   = @file_put_contents($file, "To: {$to}\r\nSubject: {$subject}\r\n{$headers}\r\n{$body}") !== false;
  error_log('MAIL_DRY_RUN: email written to ' . $file);
  return $ok;
}

/**
 * Send one email, multipart text + HTML, by the transport .env picks: dry run
 * (local only, storage/mail/) | SMTP (SMTP_HOST set) | mail() (default).
 * Every header value goes through header_safe() (no header injection).
 *
 * @param array{to:string, subject:string, html:string, text:string, reply_to?:string, reply_name?:string,
 *              cc?:string, bcc?:string} $m
 */
function send_mail(array $m): bool
{
  global $mail_dry_run, $no_reply_email, $emailDomain, $site;

  $to        = header_safe($m['to']);
  $subject   = header_safe($m['subject']);
  $siteName  = header_safe($site);
  $replyTo   = header_safe($m['reply_to'] ?? '');
  $replyName = header_safe($m['reply_name'] ?? '');
  $cc        = header_safe($m['cc'] ?? '');
  $bcc       = header_safe($m['bcc'] ?? '');
  // X-Mailer is deliberately NOT set (it identifies the mailer to spam filters).
  $messageId = '<' . bin2hex(random_bytes(16)) . '@' . $emailDomain . '>';

  if (!$mail_dry_run && env('SMTP_HOST', '') !== '') {
    // PHPMailer builds its own multipart message from Body + AltBody.
    return sendViaSmtp($to, $subject, $m['html'], $m['text'], $no_reply_email, $siteName, $replyTo, $replyName,
      $cc, $bcc, $messageId);
  }

  $boundary = 'bnd_' . bin2hex(random_bytes(12));
  $headers  = "MIME-Version: 1.0\r\n";
  $headers .= "Content-Type: multipart/alternative; boundary=\"{$boundary}\"\r\n";
  $headers .= "From: {$siteName} <{$no_reply_email}>\r\n";
  if ($replyTo !== '') {
    $headers .= "Reply-To: " . ($replyName !== '' ? "{$replyName} " : '') . "<{$replyTo}>\r\n";
  }
  $headers .= "Return-Path: <{$no_reply_email}>\r\n";
  $headers .= "Message-ID: {$messageId}\r\n";
  $headers .= "Date: " . date('r') . "\r\n";
  if ($cc !== '')  $headers .= "Cc: {$cc}\r\n";
  if ($bcc !== '') $headers .= "Bcc: {$bcc}\r\n";

  // multipart/alternative: text first, HTML last (clients show the last part
  // they understand). quoted-printable, not 8bit.
  $body  = "--{$boundary}\r\n";
  $body .= "Content-Type: text/plain; charset=UTF-8\r\n";
  $body .= "Content-Transfer-Encoding: quoted-printable\r\n\r\n";
  $body .= qp_encode($m['text']) . "\r\n";
  $body .= "--{$boundary}\r\n";
  $body .= "Content-Type: text/html; charset=UTF-8\r\n";
  $body .= "Content-Transfer-Encoding: quoted-printable\r\n\r\n";
  $body .= qp_encode($m['html']) . "\r\n";
  $body .= "--{$boundary}--\r\n";

  if ($mail_dry_run) {
    return write_dry_run_mail($to, $subject, $headers, $body);
  }
  // -f sets the envelope sender so SPF on $emailDomain can align.
  return mail($to, $subject, $body, $headers, "-f {$no_reply_email}");
}

// Only allow POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405);
  header('Allow: POST');
  exit('Method Not Allowed');
}

try {
  // 1) Attempt limit: any POST from this IP (FORM_RATE_ATTEMPTS per window).
  if (rate_limit_hit('form-attempt', $form_rate_attempts, $form_rate_window)) {
    form_fail([], 'Too many attempts. Please wait a few minutes and try again.', 429, 'rate_limited');
  }

  // 2) Honeypot. A bot gets the normal success answer and no email, so it
  //    learns nothing about what gave it away.
  if (!empty($_POST['honeypot'] ?? '')) {
    error_log('Form: honeypot filled, submission dropped.');
    form_success();
  }

  // 3) Collect form fields.
  // Deliberately NOT strip_tags(): escaping happens at the output boundary
  // (htmlspecialchars() for the email body, header_safe() for headers), and
  // strip_tags() on input is lossy ("3 <units> ASAP" arrived as "3  ASAP").
  // Length caps stop a bot posting megabytes into the email body.
  $full_name       = mb_substr(trim((string) ($_POST['full_name'] ?? '')), 0, 200);
  $contact_number  = preg_replace('/\D+/', '', trim((string) ($_POST['contact_number'] ?? '')));
  // +61 412 345 678, 0061 ... and +61 (0)412 ... are 0412 345 678.
  $contact_number  = preg_replace('/^(?:0011|00)?610?(?=[23478]\d{8}$)/', '0', $contact_number);
  $email_address   = mb_substr(trim((string) ($_POST['email'] ?? '')), 0, 254); // RFC 5321 max
  $notes           = mb_substr(trim((string) ($_POST['notes'] ?? '')), 0, 5000);

  // 4) Field checks: all at once, each error under its own field.
  $errors = [];
  if ($full_name === '') {
    $errors['full_name'] = 'Please enter your name.';
  }
  if ($email_address === '') {
    $errors['email'] = 'Please enter your email address.';
  } elseif (!filter_var($email_address, FILTER_VALIDATE_EMAIL)) {
    // Validate directly. FILTER_SANITIZE_EMAIL first would silently *repair*
    // an invalid address into a valid-looking one and then accept it.
    $errors['email'] = 'Please enter a valid email address.';
  }
  if ($contact_number === '') {
    $errors['contact_number'] = 'Please enter your phone number.';
  } elseif (!preg_match($phone_pattern, $contact_number)) {
    // Australian phone numbers only; pattern and message live in config.php.
    $errors['contact_number'] = $phone_error;
  }
  if ($errors) {
    form_fail($errors, 'Please check the highlighted fields.');
  }

  // 5) reCAPTCHA v3 (POST, keeps the secret out of server logs).
  if ($recaptcha_server_secret === '') {
    if (!$isLocalDev) {
      error_log('RECAPTCHA_SECRET_KEY is not set in .env: every submission is refused on a live host.');
      throw new FormError('This form is not configured yet. Please contact us by phone or email.', 'not_configured');
    }
    error_log('Form: reCAPTCHA skipped (local host, no RECAPTCHA_SECRET_KEY).');
  } else {
    $token = (string) ($_POST['token'] ?? '');
    if ($token === '') {
      throw new FormError('Could not verify the form. Please try again.', 'verify_failed');
    }
    $verify = verify_recaptcha($recaptcha_server_secret, $token);
    if ($verify === false) {
      // "No way to reach Google" vs "Google said no": an actionable log line.
      error_log('reCAPTCHA transport failed: no cURL and allow_url_fopen is off, or the request timed out.');
      throw new FormError('Could not verify the form right now. Please try again in a moment.', 'verify_failed');
    }
    $recap = json_decode($verify);
    if (!$recap || empty($recap->success) || $recap->success !== true) {
      throw new FormError('Could not verify the form. Please try again.', 'verify_failed');
    }
    // score is only present on v3 responses: a missing score means v2 keys.
    if (!isset($recap->score)) {
      error_log('reCAPTCHA response has no score: v2 keys configured? v3 keys are required.');
      throw new FormError('This form is not configured correctly. Please contact us by phone or email.', 'not_configured');
    }
    if ($recap->score < 0.5) {
      throw new FormError('Could not verify the form. Please try again.', 'verify_failed');
    }
  }

  // 6) Send limit: submissions that would email someone (FORM_RATE_LIMIT).
  if (rate_limit_hit('form-send', $form_rate_sends, $form_rate_window)) {
    form_fail([], 'Too many enquiries from this connection. Please wait a few minutes or call us.', 429, 'rate_limited');
  }

  // 7) Build email
  $to = $admin_email;
  if ($to === '' && $mail_dry_run) {
    $to = 'dry-run@localhost.test';
  }
  if ($to === '') {
    error_log('FORM_ADMIN_EMAIL is not set in .env: form submission had nowhere to go.');
    throw new FormError('This form is not configured yet. Please contact us by phone or email.', 'not_configured');
  }
  $subject  = str_replace('{name}', $full_name, $email_subject);
  $year     = date('Y');
  $siteName = $site;
  $brand    = $email_brand_colour;

  // ---- Smart Reply-To (see is_freemail()) ----
  $leadIsFreemail = is_freemail($email_address);
  $replyNoticeTxt = $leadIsFreemail ? 'Reply to this lead: ' . $email_address : '';

  // ---- Escape every user value ONCE, before it reaches the heredoc ----
  // Heredocs interpolate; they do NOT execute PHP tags.
  $e = function ($v) {
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
  };
  $email_address_e = $e($email_address);
  $siteName_e      = $e($siteName);
  $brand_e         = $e($brand);
  $baseUrl_e       = $e($baseUrl);
  $logoUrl_e       = $e($email_logo_url);

  // Ordered field list: drives BOTH the HTML table and the plain-text part.
  // No "Page" or "Received" row: the "Sent from" line says both.
  $fields = [
    'Full Name'      => $full_name,
    'Email Address'  => $email_address,
    'Contact Number' => $contact_number,
  ];
  if ($notes !== '') {
    $fields['Notes'] = $notes;
  }

  // Where the lead came from and what the visitor did (config/attribution.php,
  // config/lead-email.php): the intent line, the two sections, the lead record.
  $lead     = attribution_posted($_POST);
  $formName = mb_substr(attribution_text((string) ($_POST['form_name'] ?? '')), 0, 60, 'UTF-8');
  $lines    = attribution_lines(attribution_clean($lead), attribution_form_page(), $formName, $brand);
  $header   = attribution_header((int) ($lead['intent_score'] ?? 0));
  $header_e = $e($header);
  $sectionsHtml = attribution_sections($lines, true, $brand);

  // ------------------------------------------------------------------
  //  HTML part: house style. Per project, change only:
  //    $email_brand_colour (config.php, from critical.css --brand-*), the
  //    logo ($email_logo_url) and the copy strings.
  //  CSS custom properties do NOT work in email clients: literal hex only.
  // ------------------------------------------------------------------
  $emailFooterBg   = '#f9f9f9';
  $emailFooterText = '#777777';
  // The agency badge in the footer, as in the auto-reply ($autoreply['badge']).
  $badgeHtml = autoreply_badge((array) ($autoreply['badge'] ?? []), true);
  $badgeHtml = $badgeHtml !== '' ? '<div style="margin:0 0 12px;">' . $badgeHtml . '</div>' : '';

  $rowsHtml = '';
  foreach ($fields as $label => $value) {
    $rowsHtml .=
      '<tr>'
      . '<td width="35%" style="padding:10px; background-color:#fafafa; border:1px solid #dddddd; font-weight:bold; vertical-align:top;">'
      . $e($label) . ':</td>'
      . '<td style="padding:10px; background-color:#ffffff; border:1px solid #dddddd;">'
      . nl2br($e($value)) . '</td>'
      . '</tr>';
  }

  // Freemail leads get the address as a prominent body line instead of a
  // Reply-To header (see is_freemail()).
  $replyNoticeHtml = '';
  if ($leadIsFreemail) {
    $replyNoticeHtml =
      '<p style="margin:0 0 18px 0; padding:12px 14px; background-color:#f0f7ff;'
      . ' border-left:4px solid ' . $brand_e . '; font-size:15px; line-height:1.5;">'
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
              <td align="center" style="padding:20px; background-color:{$brand_e};">
                <a href="{$baseUrl_e}" target="_blank" style="text-decoration:none;">
                  <img src="{$logoUrl_e}"
                       alt="{$siteName_e}"
                       width="175" height="60"
                       style="display:block; border:0; outline:none; text-decoration:none; color:#ffffff; font-size:16px; font-weight:bold;">
                </a>
              </td>
            </tr>

            <tr>
              <td style="padding:20px;">
                <p style="margin:0 0 20px 0; padding:10px; border-left:4px solid {$brand_e}; background-color:#fafafa; font-size:16px; line-height:1.4; font-weight:bold;">{$header_e}</p>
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
                {$sectionsHtml}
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
                {$badgeHtml}&copy; {$year} {$siteName_e}. All rights reserved.
              </td>
            </tr>

          </table>
        </td>
      </tr>
    </table>
  </body>
</html>
HTML;

  // Plain-text part: authored from $fields, NOT strip_tags() on the HTML.
  $text = build_plain_text($fields, $siteName, $replyNoticeTxt, $header, attribution_sections($lines, false, $brand),
    attribution_record($lead));

  // 8) Send: Reply-To only for business-domain leads (FREEMAIL_FORGED_REPLYTO).
  $sent = send_mail([
    'to'         => $to,
    'subject'    => $subject,
    'html'       => $html,
    'text'       => $text,
    'reply_to'   => $leadIsFreemail ? '' : $email_address,
    'reply_name' => $leadIsFreemail ? '' : $full_name,
    'cc'         => (string) $cc_email,
    'bcc'        => (string) $bcc_email,
  ]);
  if (!$sent) {
    throw new FormError('Sorry, your enquiry could not be sent. Please try again later or call us.');
  }

  // 9) Auto-reply to the visitor (config/autoreply.php): the email is valid,
  //    the honeypot and the limits passed. Reply-To = the client's inbox. A
  //    failure is logged, never shown: the lead itself has been sent.
  if (!empty($autoreply['enabled'])) {
    try {
      $reply   = autoreply_email([
        'site'     => $siteName,
        'site_url' => $baseUrl,
        'logo'     => $email_logo_url,
        'brand'    => $brand,
        'name'     => $full_name,
        'phone'    => (string) $phone_number,
        'email'    => (string) $emailcont,
        'settings' => $autoreply,
      ]);
      $inbox   = array_values(array_filter(array_map('trim', array_merge([(string) $emailcont], explode(',', $admin_email))),
        function ($a) { return (bool) filter_var($a, FILTER_VALIDATE_EMAIL); }));
      $replyOk = send_mail([
        'to'       => $email_address,
        'subject'  => $reply['subject'],
        'html'     => $reply['html'],
        'text'     => $reply['text'],
        'reply_to' => $inbox[0] ?? '',
      ]);
      if (!$replyOk) {
        error_log('Form: the auto-reply could not be sent (the lead email was sent).');
      }
    } catch (Throwable $err) {
      error_log('Form: the auto-reply failed: ' . $err->getMessage());
    }
  }

  form_success();

  // Throwable, not Exception: an Error (TypeError, missing extension) must
  // also produce a message instead of a blank 500.
} catch (FormError $e) {
  error_log('Form submission refused: ' . $e->getMessage());
  form_fail([], $e->getMessage(), 400, $e->reason);
} catch (Throwable $e) {
  error_log('Form submission failed: ' . $e->getMessage());
  form_fail([], 'Sorry, something went wrong. Please try again later or call us.', 500, 'server_error');
}
