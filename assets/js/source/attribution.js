/**
 * Form attribution: where each lead came from, on every form with data-lead-form.
 * Ported from the company standard (convert-to-wordpress assets/theme/assets/attribution.js);
 * keep the two in step. The server checks every value again (config/attribution.php) and
 * writes the 11 standard rows into the lead email.
 *
 * Settings (window.lpAttributionConfig, printed by partials/footer.php from .env): days
 * (ATTRIBUTION_DAYS, how long the first visit is kept; 0 = this visit only), consent
 * (ATTRIBUTION_CONSENT) and thankYou (the thank-you page's address).
 *
 * First party only: nothing leaves the browser until the visitor sends the form.
 *
 * Consent: the two visits go to localStorage only when the site has no consent banner, or once
 * the visitor accepted. "auto" reads Google Consent Mode from the dataLayer; "banner": the
 * site's banner calls window.lpConsent(true or false) (or dispatches an "lp:consent" event);
 * "none": no banner. Until an accept, and after a decline, only this visit is kept
 * (sessionStorage), and a decline removes the stored visits.
 *
 * Two visits: the first visit (kept `days`) and the latest campaign visit (the last one with
 * campaign tags, an ad click id or from another website). Each form gets them as hidden fields:
 * the latest visit as utm_*, the click ids, gad_campaignid, landing_page, referrer, last_seen;
 * the first visit as first_source ... first_content, first_id, first_gclid ... first_msclkid,
 * first_gad_campaignid, first_landing_page, first_referrer, first_seen.
 *
 * The conversion: script.js calls window.lpLeadSent(form) after the server accepted the form;
 * the thank-you page then pushes ONE generate_lead event to the dataLayer (form_name,
 * lead_source, lead_medium), and calls gtag / fbq when they are loaded. A refresh or a direct
 * visit pushes nothing. Without JavaScript nothing is pushed (and no tags load anyway).
 */
(function () {
	'use strict';

	var c = window.lpAttributionConfig || {};
	var days = parseInt(c.days, 10);
	days = isNaN(days) || days < 0 ? 90 : days;
	var TAGS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'utm_id'];
	var CLICKS = ['gclid', 'gbraid', 'wbraid', 'fbclid', 'msclkid', 'gad_campaignid'];
	var now = Date.now();

	function storage(kind) {
		try {
			var s = window[kind];
			s.setItem('lp_t', '1');
			s.removeItem('lp_t');
			return s;
		} catch (e) {
			return null; // blocked (private mode, strict settings): the form still gets this page's values
		}
	}
	function get(s, key) {
		try {
			return s ? JSON.parse(s.getItem(key) || 'null') : null;
		} catch (e) {
			return null;
		}
	}
	function put(s, key, value) {
		try {
			if (s) {
				s.setItem(key, JSON.stringify(value));
			}
		} catch (e) {
			// full or blocked: nothing to keep
		}
	}
	// Host and path; with withQuery the query string too (the campaign tags), without any parameter whose value
	// holds an "@" (an email address never goes in). Never the fragment.
	function page(url, withQuery) {
		try {
			var u = new URL(url, window.location.href);
			if (!/^https?:$/.test(u.protocol)) {
				return '';
			}
			var keep = withQuery
				? u.search
						.slice(1)
						.split('&')
						.filter(function (pair) {
							var v = pair;
							try {
								v = decodeURIComponent(pair.replace(/\+/g, ' '));
							} catch (e) {
								// malformed escape: judged as it is
							}
							return pair !== '' && v.indexOf('@') === -1;
						})
				: [];
			return u.origin + u.pathname + (keep.length ? '?' + keep.join('&') : '');
		} catch (e) {
			return '';
		}
	}
	function otherSite(ref) {
		try {
			return ref && new URL(ref).host !== window.location.host ? page(ref) : '';
		} catch (e) {
			return '';
		}
	}

	var query = new URLSearchParams(window.location.search);
	var arrived = {};
	TAGS.concat(CLICKS).forEach(function (k) {
		var v = query.get(k);
		if (v) {
			arrived[k] = v.slice(0, 200);
		}
	});
	var campaign = Object.keys(arrived).length > 0;
	var session = storage('sessionStorage');
	var local = days > 0 ? storage('localStorage') : null;

	// This page view as a visit; it counts as a campaign visit when it came with tags, a click id or from another site.
	var here = { t: now, landing: page(window.location.href, true), referrer: otherSite(document.referrer) };
	Object.keys(arrived).forEach(function (k) {
		here[k] = arrived[k];
	});
	var tagged = campaign || !!here.referrer;
	var mode = c.consent === 'banner' || c.consent === 'none' ? c.consent : 'auto';
	var choice = null; // the banner's answer through window.lpConsent(): true or false
	// Google Consent Mode in the dataLayer: null when the page sets none, else 'yes', 'no' or 'pending'.
	function consentMode() {
		var dl = window.dataLayer || [];
		var seen = false;
		var updated = false;
		var granted = false;
		for (var i = 0; i < dl.length; i++) {
			var e = dl[i];
			if (e && e[0] === 'consent' && (e[1] === 'default' || e[1] === 'update') && e[2]) {
				seen = true;
				updated = updated || e[1] === 'update';
				if (e[2].ad_storage || e[2].analytics_storage) {
					granted = e[2].ad_storage === 'granted' || e[2].analytics_storage === 'granted';
				}
			}
		}
		if (!seen) {
			return null;
		}
		return granted ? 'yes' : updated ? 'no' : 'pending';
	}
	// 'free' (no banner), 'yes' (accepted), 'no' (declined) or 'pending'.
	function consent() {
		if (mode === 'none') {
			return 'free';
		}
		if (choice !== null) {
			return choice ? 'yes' : 'no';
		}
		var cm = consentMode();
		return cm || (mode === 'banner' ? 'pending' : 'free');
	}
	function mayKeep() {
		var s = consent();
		return !!local && (s === 'free' || s === 'yes');
	}

	function fresh(v) {
		if (!v || !v.t || (days > 0 && now - v.t > days * 864e5)) {
			return null;
		}
		if (v.source !== undefined && !v.utm_source) {
			// an older stored shape: source, medium, campaign
			v.utm_source = v.source;
			v.utm_medium = v.medium;
			v.utm_campaign = v.campaign;
		}
		return v;
	}
	function load(key) {
		return fresh((mayKeep() && get(local, key)) || get(session, key));
	}
	var first = load('lp_attr_first') || here;
	var last = tagged ? here : load('lp_attr_last');
	put(session, 'lp_attr_first', first);
	if (last) {
		put(session, 'lp_attr_last', last);
	}
	// Apply the visitor's current choice: keep both visits after an accept, drop them after a decline.
	function sync() {
		[
			['lp_attr_first', first],
			['lp_attr_last', last],
		].forEach(function (p) {
			if (mayKeep() && p[1]) {
				put(local, p[0], p[1]);
			} else if (local && consent() === 'no') {
				try {
					local.removeItem(p[0]);
				} catch (e) {
					// blocked: nothing was stored
				}
			}
		});
	}
	sync();
	window.lpConsent = function (accepted) {
		choice = accepted === true || accepted === 'granted';
		sync();
	};
	document.addEventListener('lp:consent', function (e) {
		window.lpConsent(e && e.detail);
	});

	function stamp(t) {
		return new Date(t).toISOString().slice(0, 16).replace('T', ' '); // UTC
	}
	function fields() {
		var f = {};
		var keys = TAGS.concat(CLICKS);
		if (last) {
			keys.forEach(function (k) {
				if (last[k]) {
					f[k] = last[k];
				}
			});
			if (last.landing) {
				f.landing_page = last.landing;
			}
			if (last.referrer) {
				f.referrer = last.referrer;
			}
			f.last_seen = stamp(last.t);
		}
		keys.forEach(function (k) {
			if (first[k]) {
				f['first_' + k.replace('utm_', '')] = first[k];
			}
		});
		if (first.landing) {
			f.first_landing_page = first.landing;
		}
		if (first.referrer) {
			f.first_referrer = first.referrer;
		}
		f.first_seen = stamp(first.t);
		return f;
	}
	window.lpAttribution = fields;

	function isLeadForm(form) {
		return !!(form && form.hasAttribute && form.hasAttribute('data-lead-form'));
	}
	// Hidden fields are updated in place (a page restored from the back button keeps its inputs: never twice).
	function fill(form) {
		if (!isLeadForm(form)) {
			return;
		}
		sync(); // a Consent Mode update since the page loaded counts from here
		var f = fields();
		Object.keys(f).forEach(function (k) {
			var input = form.querySelector('input[type="hidden"][name="' + k + '"]');
			if (!input) {
				input = document.createElement('input');
				input.type = 'hidden';
				input.name = k;
				form.appendChild(input);
			}
			input.value = f[k];
		});
	}
	function fillAll() {
		Array.prototype.forEach.call(document.forms, fill);
	}
	// A form added later (a pop-up) is filled when it is first used.
	document.addEventListener(
		'focusin',
		function (e) {
			fill(e.target && e.target.form);
		},
		true
	);
	// Fill again at submit time (capture phase: before script.js sends the form).
	document.addEventListener(
		'submit',
		function (e) {
			fill(e.target);
		},
		true
	);
	// Called by script.js once the server accepted the form (and by a custom form handler).
	window.lpLeadSent = function (form) {
		var f = fields();
		put(session, 'lp_lead', {
			form: (form && form.getAttribute('data-form-name')) || '',
			source: f.utm_source || (f.gclid || f.gad_campaignid ? 'google' : f.referrer ? 'referral' : 'direct'),
			medium: f.utm_medium || (f.gclid ? 'cpc' : ''),
			at: Date.now(),
		});
	};
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', fillAll);
	} else {
		fillAll();
	}

	// generate_lead once per sent form, on the thank-you page only, within 30 minutes of the submit.
	var lead = c.thankYou && page(window.location.href) === page(c.thankYou) ? get(session, 'lp_lead') : null;
	if (lead && now - lead.at < 30 * 60 * 1000) {
		try {
			session.removeItem('lp_lead');
		} catch (e) {
			// blocked: the event may repeat on a refresh
		}
		window.dataLayer = window.dataLayer || [];
		window.dataLayer.push({
			event: 'generate_lead',
			form_name: lead.form,
			lead_source: lead.source,
			lead_medium: lead.medium,
		});
		// Direct tags (no GTM): GA4 through gtag.js, Meta Pixel. With GTM, fire them from the
		// generate_lead trigger in the container instead.
		if (typeof window.gtag === 'function' && !window.google_tag_manager) {
			window.gtag('event', 'generate_lead', { form_name: lead.form });
		}
		if (typeof window.fbq === 'function') {
			window.fbq('track', 'Lead');
		}
	}
})();
