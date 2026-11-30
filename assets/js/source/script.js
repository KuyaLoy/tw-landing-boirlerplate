// AOS scroll animations — only init if the library was loaded (opt-in via $useAos in config.php)
window.addEventListener("load", () => {
  if (typeof AOS !== "undefined") {
    AOS.init({ disable: "mobile" });
  }
});

document.querySelectorAll('a[href="#"]').forEach((link) => {
  link.addEventListener("click", (e) => e.preventDefault());
});

// Smooth scroll for anchor links without updating the URL hash
// Select all anchor links that start with # but are not just '#'
document.querySelectorAll('a[href^="#"]:not([href="#"])').forEach((link) => {
  link.addEventListener("click", function (e) {
    const targetId = this.getAttribute("href").slice(1);
    const target = document.getElementById(targetId);
    if (target) {
      e.preventDefault();
      target.scrollIntoView({ behavior: "smooth" });
      // Do not update the URL hash
      // Optionally, you can manage focus for accessibility:
      target.setAttribute("tabindex", "-1");
      target.focus({ preventScroll: true });
    }
  });
});


// ========== LEAD FORM: send with fetch, show errors inline ==========
// Works on every form with data-lead-form (partials/lead-form.php). Without
// JavaScript the form still posts normally and partials/form.php sends the
// visitor back with the same inline errors, so this is an enhancement only.
(function () {
  function setError(form, name, message) {
    const el = form.querySelector('[data-error-for="' + name + '"]');
    const input = form.elements[name];
    if (el) {
      el.textContent = message || "";
      el.hidden = !message;
    }
    if (input && input.setAttribute) {
      if (message) input.setAttribute("aria-invalid", "true");
      else input.removeAttribute("aria-invalid");
    }
  }

  function setMessage(form, message) {
    const box = form.querySelector("[data-form-message]");
    if (!box) return;
    box.textContent = message || "";
    box.hidden = !message;
  }

  function clearErrors(form) {
    form.querySelectorAll("[data-error-for]").forEach((el) => setError(form, el.getAttribute("data-error-for"), ""));
    setMessage(form, "");
  }

  document.querySelectorAll("form[data-lead-form]").forEach((form) => {
    // Our messages replace the browser's bubbles (they match the no-JS ones).
    form.noValidate = true;

    // A corrected field clears its own error.
    form.addEventListener("input", (e) => {
      if (e.target && e.target.name) setError(form, e.target.name, "");
    });

    form.addEventListener("submit", async (e) => {
      e.preventDefault();
      if (form.dataset.sending === "1") return;
      form.dataset.sending = "1";
      const button = form.querySelector('[type="submit"]');
      if (button) button.disabled = true;
      clearErrors(form);

      try {
        // A reCAPTCHA token is single-use: get a fresh one for every send.
        if (typeof window.lpRecaptchaToken === "function") {
          await window.lpRecaptchaToken();
        }
        const res = await fetch(form.action, {
          method: "POST",
          body: new FormData(form),
          headers: { Accept: "application/json" },
          credentials: "same-origin",
        });
        const data = await res.json();

        if (data.ok) {
          if (typeof window.lpLeadSent === "function") window.lpLeadSent(form);
          window.location.href = data.redirect;
          return;
        }

        const errors = data.errors || {};
        Object.keys(errors).forEach((name) => setError(form, name, errors[name]));
        setMessage(form, data.message || "Please check the form and try again.");
        const first = form.querySelector('[aria-invalid="true"]');
        if (first) first.focus();
      } catch (err) {
        // Network or unexpected answer: fall back to a normal post (no JS path).
        form.submit();
        return;
      }

      form.dataset.sending = "";
      if (button) button.disabled = false;
    });
  });
})();
