<?php
if (!defined('LP_APP')) { http_response_code(403); exit; } // include only

/**
 * partials/lead-form.php: the lead form. Include it where the form goes:
 *
 *   <?php include __DIR__ . '/lead-form.php'; ?>
 *
 * Load-bearing, never rename: name="token" (reCAPTCHA, filled by JS through
 * class="recaptchaResponse"), name="honeypot" (bot trap), data-lead-form (the
 * attribution script adds its one hidden field, "attribution"; script.js sends
 * the form with fetch and shows errors inline), name="form_name" (the lead
 * email's "Sent from" line; keep it equal to data-form-name). The field names
 * match partials/form.php.
 *
 * Styling: Tailwind utilities below, plus BEM hooks (lead-form__*) for a
 * custom-CSS project; restyle either way. Errors print here after a
 * submit without JavaScript (config/forms.php); with JS, script.js fills the
 * same [data-error-for] elements.
 *
 * Only one lead form per page carries id="lead-form" (the error redirect
 * scrolls to it). A second form: copy this file and drop the id.
 */
$formMessage = form_error('_form');
$fieldClass  = 'lead-form__input mt-1 block w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-gray-900 focus:border-primary focus:outline-none';
$errorClass  = 'lead-form__error mt-1 text-sm text-red-700';
$formFields  = [
    ['full_name', 'Full name', 'text', 'name', true],
    ['email', 'Email address', 'email', 'email', true],
    ['contact_number', 'Phone', 'tel', 'tel', true],
];
?>
<form id="lead-form" class="lead-form mt-8 space-y-5" action="<?= $basePath ?>partials/form" method="post" data-lead-form data-form-name="Lead form">
  <div class="lead-form__message rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800"
       data-form-message role="alert"<?= $formMessage === '' ? ' hidden' : '' ?>><?= $formMessage ?></div>

  <?php foreach ($formFields as [$name, $label, $type, $autocomplete, $required]):
      $err = form_error($name); ?>
  <div class="lead-form__field">
    <label for="lf-<?= $name ?>" class="lead-form__label block text-sm font-medium text-gray-800">
      <?= $label ?><?= $required ? ' <span aria-hidden="true">*</span>' : '' ?>
    </label>
    <input id="lf-<?= $name ?>" name="<?= $name ?>" type="<?= $type ?>" autocomplete="<?= $autocomplete ?>"
           class="<?= $fieldClass ?>" value="<?= form_old($name) ?>"<?= $required ? ' required' : '' ?>
           aria-describedby="lf-<?= $name ?>-error"<?= $err !== '' ? ' aria-invalid="true"' : '' ?>
           <?= $type === 'tel' ? 'inputmode="tel"' : '' ?>>
    <p id="lf-<?= $name ?>-error" class="<?= $errorClass ?>" data-error-for="<?= $name ?>"<?= $err === '' ? ' hidden' : '' ?>><?= $err ?></p>
  </div>
  <?php endforeach; ?>

  <div class="lead-form__field">
    <label for="lf-notes" class="lead-form__label block text-sm font-medium text-gray-800">Message</label>
    <textarea id="lf-notes" name="notes" rows="4" class="<?= $fieldClass ?>"><?= form_old('notes') ?></textarea>
  </div>

  <!-- Bot trap: hidden from people and screen readers; a filled value drops the submission. -->
  <div aria-hidden="true" style="position:absolute;left:-10000px;width:1px;height:1px;overflow:hidden;">
    <label for="lf-honeypot">Leave this empty</label>
    <input id="lf-honeypot" type="text" name="honeypot" tabindex="-1" autocomplete="off" value="">
  </div>
  <input type="hidden" name="token" class="recaptchaResponse" value="">
  <input type="hidden" name="form_name" value="Lead form">

  <button type="submit" class="lead-form__submit inline-flex w-full items-center justify-center rounded-lg bg-primary px-6 py-3 font-semibold text-white transition hover:opacity-90 disabled:opacity-60">
    Send enquiry
  </button>
  <p class="lead-form__note text-center text-xs text-gray-500">This site is protected by reCAPTCHA. Fields marked * are required.</p>
</form>
