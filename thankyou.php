<?php
require_once(__DIR__ . '/config/config.php');
require_once(__DIR__ . '/config/functions.php');

// Tells partials/footer.php to skip the reCAPTCHA loader + 60s token-refresh
// interval. The form is already submitted; loading grecaptcha here just wastes
// bandwidth and runs a setInterval that never gets used.
$isThankYou = true;

// SEO: a conversion page must not be indexed, and must not claim the site root
// as its canonical. Both were inherited from header.php's old hardcoded values,
// which meant this page was indexable AND told Google it was the homepage.
$robots     = 'noindex, follow';
$canonical  = $site_url . 'thankyou';
$page_title = 'Thank you';
$jsonld     = false;   // no LocalBusiness / FAQ markup on a conversion page

// The generate_lead event fires here from assets/js/source/attribution.js,
// once per sent form (a refresh or a direct visit pushes nothing).

include(__DIR__ . '/partials/header.php');
?>
<style>
    .thankyou-message * {
        line-height: normal;
    }

    .thankyou-message {
        position: fixed;
        top: 0;
        right: 0;
        left: 0;
        bottom: 0;
        background: rgba(0, 0, 0, 0.7);
        z-index: 9999;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 20px;
        opacity: 0;
        visibility: hidden;
        pointer-events: none;
        transition: opacity 0.4s ease, visibility 0.4s ease;
    }

    .thankyou-message.show {
        opacity: 1;
        visibility: visible;
        pointer-events: auto;
    }

    .thankyou-message .content {
        background: #fff;
        border-top: 6px solid var(--brand-accent);
        padding: 40px 30px;
        border-radius: 20px;
        text-align: center;
        max-width: 420px;
        width: 100%;
        position: relative;
        box-shadow: 0 20px 50px rgba(0, 0, 0, 0.2);
    }

    .thankyou-message .popup-check {
        font-size: 3rem;
        color: var(--brand-accent);
        margin-bottom: 10px;
    }

    .thankyou-message h2 {
        font-size: 1.8rem;
        font-weight: 800;
        margin-bottom: 10px;
        color: #1a1a1a;
    }

    .thankyou-message p {
        font-size: 1rem;
        color: #555;
        line-height: 1.5;
    }

    .thankyou-message .close-btn {
        position: absolute;
        top: 15px;
        right: 20px;
        font-size: 1.4rem;
        border: none;
        background: none;
        color: #888;
        cursor: pointer;
        transition: color 0.2s;
    }

    .thankyou-message .close-btn:hover {
        color: #000;
    }

    body.modal-open {
        overflow: hidden;
    }
</style>




<div class="thankyou-message" id="thankyouPopup" role="dialog" aria-modal="true"
     aria-labelledby="thankyouTitle" aria-describedby="thankyouBody">
    <div class="content">
        <button class="close-btn" type="button" aria-label="Close">&times;</button>
        <div class="popup-check">
            <span class="icon">✅</span>
        </div>
        <h2 id="thankyouTitle">Message Sent!</h2>
        <p id="thankyouBody">Thanks for reaching out. Our team will get in touch shortly.</p>
    </div>
</div>


<script>
    // Wrapped in an IIFE. These used to be bare `const body` / `const popup` /
    // `const closeBtn` in global scope — a second `const body` from
    // script.min.js or live-edit.js throws "Identifier 'body' has already been
    // declared", which kills the ENTIRE script including anything after it.
    (function () {
        var popup = document.getElementById('thankyouPopup');
        if (!popup) return;                       // was unguarded — threw if absent
        var closeBtn = popup.querySelector('.close-btn');

        function open() {
            popup.classList.add('show');
            document.body.classList.add('modal-open');
        }
        function close() {
            popup.classList.remove('show');
            document.body.classList.remove('modal-open');
            // Return focus so keyboard users aren't stranded
            if (document.querySelector('h1')) document.querySelector('h1').focus();
        }

        window.addEventListener('load', function () {
            setTimeout(function () {
                open();
                if (closeBtn) closeBtn.focus();   // focus the modal, not the page behind it
            }, 1500);
        });

        if (closeBtn) closeBtn.addEventListener('click', close);

        // Escape closes it — expected of any modal
        document.addEventListener('keydown', function (ev) {
            if (ev.key === 'Escape' && popup.classList.contains('show')) close();
        });

        // Click the backdrop to close
        popup.addEventListener('click', function (ev) {
            if (ev.target === popup) close();
        });
    })();
</script>






<?php
include(__DIR__ . '/partials/main.php');
include(__DIR__ . '/partials/footer.php');
?>