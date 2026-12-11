/**
 * Form attribution: where each lead came from and what the visitor did first (the company standard), on every form
 * with data-lead-form. Ported from the convert-to-wordpress kit (assets/theme/assets/attribution.js and
 * attribution-lead.js); keep them in step. The server checks every value again (config/attribution.php).
 *
 * The record: the first touch and the latest touch that came with campaign tags, an ad click id or from another
 * website (each kept `days` from its own time, ATTRIBUTION_DAYS; 0 = this visit only), and the journey since the last
 * enquiry: visits (a new one after 30 minutes idle or with a new touch), engaged time (only while the tab is visible,
 * each gap between inputs at most 30 seconds), pages viewed and the last 20 page names (a reload is not a new page),
 * the clicks a page script reports ("aiims:click") and earlier enquiries. First party only: nothing leaves the browser
 * until the visitor sends a form.
 *
 * Settings: window.lpAttributionConfig, printed by partials/footer.php from config/attribution.php (the same lists and
 * weights the server uses), plus days, consent and thankYou from .env.
 *
 * Consent: localStorage only with no consent banner or after an accept; else this visit only (sessionStorage), and a
 * decline removes the record. "auto" reads Google Consent Mode in the dataLayer (a consent default means a banner;
 * ad_storage or analytics_storage "granted" is an accept, an update with neither a decline); "banner": the banner
 * calls window.lpConsent(true or false) or dispatches "lp:consent" (detail true or false); "none": no banner.
 *
 * The forms: one hidden field, "attribution" (JSON of window.lpAttribution()), on load, when a form is first used and
 * again as it is sent. script.js calls window.lpLeadSent(form) once the server accepted the form; the thank-you page
 * then records the enquiry and pushes ONE generate_lead event to the dataLayer (form_name, lead_source, lead_medium,
 * lead_channel, intent_score), and calls gtag / fbq when they are loaded directly. A refresh or a direct visit pushes
 * nothing.
 */
(function () {
	'use strict';

	var c = window.lpAttributionConfig || {};
	var days = parseInt(c.days, 10);
	days = isNaN(days) || days < 0 ? 90 : days;
	var KEY = 'lp_attr';
	var TOUCH = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'utm_id', 'gclid', 'gbraid', 'wbraid'];
	TOUCH = TOUCH.concat('msclkid', 'fbclid', 'ttclid', 'li_fat_id', 'gad_campaignid'); // as attribution_touch()
	var PERSONAL = /e-?mail|phone|mobile|^tel$|name|surname|address|street|post_?code|zip|dob|birth|user|pass|token/i;
	var SAFE = /^(gad_|hsa_|gclid|gbraid|wbraid|fbclid|msclkid|ttclid|li_fat_id)/i;
	var now = Date.now();
	var obj = (v) => (v && typeof v === 'object' ? v : {});
	var list = (v) => (Array.isArray(v) ? v : []);
	var bare = (host) => String(host || '').toLowerCase().replace(/^www\./, '');
	var alive = (t) => (t && t.t && (days === 0 || now - t.t <= days * 864e5) ? t : null);
	var stamp = (t) => new Date(t).toISOString().slice(0, 16).replace('T', ' '); // UTC

	function storage(kind) {
		try {
			var s = window[kind];
			s.setItem('lp_t', '1');
			s.removeItem('lp_t');
			return s;
		} catch (e) {
			return null; // blocked (private mode, strict settings): the form still gets this visit's values
		}
	}
	function get(s, key) {
		try {
			return s ? JSON.parse(s.getItem(key) || 'null') : null;
		} catch (e) {
			return null; // blocked or not JSON
		}
	}
	// Store a value, or remove the key (value null).
	function put(s, key, value) {
		try {
			if (s && value === null) {
				s.removeItem(key);
			} else if (s) {
				s.setItem(key, JSON.stringify(value));
			}
		} catch (e) {
			// full or blocked: nothing to keep
		}
	}
	// A host is one of these, or a subdomain of one; "google.*" is google.<any country ending>, with or without www.
	function hostIs(host, sites) {
		return list(sites).some(function (site) {
			var s = String(site).toLowerCase();
			var base = s.slice(0, -2).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
			var any = /\.\*$/.test(s) && new RegExp('^(www\\.)?' + base + '\\.[a-z.]+$').test(host);
			return host !== '' && (any || host === s || host.slice(-s.length - 1) === '.' + s);
		});
	}
	// An address with its query, without personal values (a parameter named for a person's details or holding an
	// email address; the ad platforms' ids are kept) and the fragment; '' when it is not a web address.
	function cleanPage(url) {
		try {
			var u = new URL(url, window.location.href);
			if (!/^https?:$/.test(u.protocol)) {
				return '';
			}
			Array.from(u.searchParams.keys()).forEach(function (k) {
				if ((!SAFE.test(k) && PERSONAL.test(k)) || (u.searchParams.get(k) || '').indexOf('@') !== -1) {
					u.searchParams.delete(k);
				}
			});
			u.hash = '';
			return (decodeURIComponent(u.pathname).indexOf('@') !== -1 ? u.origin + '/' + u.search : u.href).slice(0, 1000);
		} catch (e) {
			return '';
		}
	}
	// Another website's address, host and path only; '' for this site (www or not) and the referral exclusions.
	function otherSite(ref) {
		try {
			var u = new URL(ref);
			var own = bare(u.hostname) === bare(window.location.hostname) || hostIs(u.hostname, c.referralExclusions);
			if (!/^https?:$/.test(u.protocol) || own) {
				return '';
			}
			return decodeURIComponent(u.pathname).indexOf('@') !== -1 ? u.origin + '/' : u.origin + u.pathname;
		} catch (e) {
			return '';
		}
	}
	// This page's short name: config pageNames by path, else the title without the site name, else the last path part.
	function pageName() {
		var p = window.location.pathname.replace(/\/+$/, '') || '/';
		var names = {};
		Object.keys(obj(c.pageNames)).forEach((k) => {
			names[k.replace(/\/+$/, '') || '/'] = c.pageNames[k];
		});
		var site = String(c.siteName || '').toLowerCase();
		var title = String(document.title || '')
			.split(/\s[|–—-]\s/)
			.map((s) => s.trim())
			.filter((s) => s && (!site || s.toLowerCase().indexOf(site) !== 0))[0];
		var slug = p.split('/').pop().replace(/[-_]+/g, ' ');
		var name = Object.prototype.hasOwnProperty.call(names, p) && names[p];
		return String(name || title || slug.charAt(0).toUpperCase() + slug.slice(1) || 'Page').slice(0, 60);
	}
	// mobile, tablet or desktop: the screen's short side, and a touch screen as the main pointer.
	function device() {
		var sc = window.screen || {};
		var side = sc.width && sc.height ? Math.min(sc.width, sc.height) : window.innerWidth || 1280;
		var touch = !!(window.matchMedia && window.matchMedia('(pointer: coarse)').matches);
		return side < 600 ? 'mobile' : touch && side < 1100 ? 'tablet' : 'desktop';
	}

	var session = storage('sessionStorage');
	var local = days > 0 ? storage('localStorage') : null;
	var mode = c.consent === 'banner' || c.consent === 'none' ? c.consent : 'auto';
	var choice = null; // the banner's answer through window.lpConsent(): true or false
	// 'free' (no banner), 'yes' (accepted), 'no' (declined) or 'pending'; Google Consent Mode when the page sets it.
	function consent() {
		var seen = false;
		var updated = false;
		var granted = false;
		list(window.dataLayer).forEach(function (e) {
			if (e && e[0] === 'consent' && (e[1] === 'default' || e[1] === 'update') && e[2]) {
				seen = true;
				updated = updated || e[1] === 'update';
				if (e[2].ad_storage || e[2].analytics_storage) {
					granted = e[2].ad_storage === 'granted' || e[2].analytics_storage === 'granted';
				}
			}
		});
		if (mode === 'none' || choice !== null) {
			return mode === 'none' ? 'free' : choice ? 'yes' : 'no';
		}
		if (seen) {
			return granted ? 'yes' : updated ? 'no' : 'pending';
		}
		return mode === 'banner' ? 'pending' : 'free';
	}
	var mayKeep = () => !!local && (consent() === 'free' || consent() === 'yes');

	var state;
	var since = null; // time of the last input while the tab is visible; null while hidden
	// Session always; localStorage after an accept (or with no banner); a decline removes the stored record.
	function save() {
		put(session, KEY, state);
		if (mayKeep() || consent() === 'no') {
			put(local, KEY, mayKeep() ? state : null);
		}
	}
	function tick(t) {
		if (since !== null && state) {
			state.engaged += Math.min(t - since, 30e3);
			since = t;
		}
	}
	// Before v2.3.0 the two touches had their own keys: carry them over once, then remove them.
	function migrate() {
		var old = {};
		['first', 'last'].forEach(function (k) {
			[local, session].forEach(function (s) {
				old[k] = old[k] || get(s, 'lp_attr_' + k);
				put(s, 'lp_attr_' + k, null);
			});
		});
		return old.first ? { first: old.first, last: old.last } : null;
	}

	// This page view as a touch; a new one when it came with tags, a click id or from another site.
	var here = { t: now, landing: cleanPage(window.location.href) };
	var query = new URLSearchParams(window.location.search);
	TOUCH.forEach(function (k) {
		var v = query.get(k);
		if (v && v.indexOf('@') === -1) {
			here[k] = v.slice(0, 200);
		}
	});
	here.referrer = otherSite(document.referrer) || undefined;
	var campaign = TOUCH.concat('referrer').some((k) => here[k]);
	var kept = obj((mayKeep() && get(local, KEY)) || get(session, KEY) || migrate());
	var last = alive(kept.last);
	var known = alive(kept.first) || last; // an old first visit gone: the latest touch is the first one kept
	var changed = campaign && (!known || TOUCH.concat('referrer').some((k) => (here[k] || '') !== ((last || known)[k] || '')));
	var stale = !kept.seen || (days > 0 && now - kept.seen > days * 864e5);
	state = {
		first: known || here,
		last: changed && known ? here : last && last !== known ? last : undefined,
		visits: stale ? 0 : kept.visits || 0,
		engaged: stale ? 0 : kept.engaged || 0,
		pages: stale ? 0 : kept.pages || 0,
		path: stale ? [] : list(kept.path),
		clicks: stale ? [] : list(kept.clicks),
		enq: list(kept.enq).filter((t) => days === 0 || now - t <= days * 864e5),
		seen: kept.seen,
		at: stale ? '' : kept.at,
	};
	var visit = !state.seen || now - state.seen > 30 * 60e3 || changed;
	var nav = window.performance && window.performance.getEntriesByType ? window.performance.getEntriesByType('navigation') : [];
	state.visits += visit ? 1 : 0;
	if (visit || (state.at !== here.landing && !(nav[0] && nav[0].type === 'reload'))) {
		state.pages += 1;
		state.path = state.path.concat(pageName()).slice(-20);
	}
	state.at = here.landing;
	state.seen = now;
	save();

	since = document.visibilityState === 'hidden' ? null : now;
	function input() {
		if (document.visibilityState !== 'hidden') {
			var t = Date.now();
			tick(t);
			since = t;
			state.seen = t;
		}
	}
	['pointerdown', 'pointermove', 'keydown', 'scroll', 'wheel', 'touchstart'].forEach(function (type) {
		window.addEventListener(type, input, { passive: true, capture: true });
	});
	document.addEventListener('visibilitychange', function () {
		tick(Date.now());
		since = document.visibilityState === 'hidden' ? null : Date.now();
		save();
	});
	window.addEventListener('pagehide', function () {
		tick(Date.now());
		save();
	});
	window.lpConsent = function (accepted) {
		choice = accepted === true || accepted === 'granted';
		save();
	};
	document.addEventListener('lp:consent', (e) => window.lpConsent(e && e.detail));
	// Any page script can fire the event: only a known click type, or a GA4-shaped event name, is kept.
	document.addEventListener('aiims:click', function (e) {
		var d = obj(e && e.detail);
		var names = obj(c.clickNames);
		var known = typeof d.type === 'string' && Object.prototype.hasOwnProperty.call(names, d.type);
		var name = known ? String(names[d.type]) : typeof d.event === 'string' && /^[a-z][a-z0-9_]{0,39}$/.test(d.event) ? d.event : '';
		if (name) {
			state.clicks = state.clicks.filter((n) => n !== name).concat(name).slice(-10);
			save();
		}
	});

	// The values a form sends: the latest touch (else the first) as utm_*, the click ids, landing_page, referrer,
	// last_seen; the first as first_source ... first_gad_campaignid, first_landing_page, first_referrer, first_seen;
	// the journey as visits, engaged_seconds, pages_viewed, page_path, device, sent_page, clicks, previous_enquiries.
	function fields() {
		tick(Date.now());
		save();
		var touch = state.last || state.first;
		var f = {};
		TOUCH.forEach(function (k) {
			f[k] = touch[k];
			f['first_' + k.replace('utm_', '')] = state.first[k];
		});
		return Object.assign(f, {
			landing_page: touch.landing,
			referrer: touch.referrer,
			last_seen: stamp(touch.t),
			first_landing_page: state.first.landing,
			first_referrer: state.first.referrer,
			first_seen: stamp(state.first.t),
			visits: Math.max(1, state.visits),
			engaged_seconds: Math.round(state.engaged / 1000),
			pages_viewed: state.pages,
			page_path: state.path,
			device: device(),
			sent_page: pageName(),
			clicks: state.clicks.length ? state.clicks : undefined,
			previous_enquiries: state.enq.length ? state.enq.map(stamp) : undefined,
		}); // an undefined value is left out of the JSON
	}
	// window.lpAttribution(): the values a form sends; .enquiry(): a form was sent (its thank-you page), keep the date
	// for the next enquiry and start a new journey; .hostIs(): the host rule the channel rules share.
	fields.enquiry = function () {
		Object.assign(state, { enq: state.enq.concat(Date.now()).slice(-5), visits: 1, engaged: 0, pages: 0, path: [], clicks: [] });
		save();
	};
	fields.hostIs = hostIs;
	window.lpAttribution = fields;

	// The channel rules (the company standard, attribution_channel()), checked in order, first match wins.
	function channel(f) {
		var medium = String(f.utm_medium || '').toLowerCase().replace(/[- ]/g, '_');
		var host = '';
		try {
			host = f.referrer ? new URL(f.referrer).hostname.toLowerCase() : '';
		} catch (e) {
			// not an address: no referrer
		}
		var click = (ids) => ids.some((id) => f[id]);
		var rules = [
			['Paid Search', click(['gclid', 'gbraid', 'wbraid', 'msclkid']) || medium === 'cpc' || medium === 'ppc'],
			['Paid Social', click(['fbclid', 'ttclid', 'li_fat_id']) || medium === 'paid_social'],
			['Email', medium === 'email'],
			['AI Assistant', Object.keys(obj(c.aiHosts)).some((site) => hostIs(host, [site]))],
			['Organic Search', hostIs(host, c.searchHosts)],
			['Organic Social', hostIs(host, c.socialHosts)],
			['Other campaign', Object.keys(f).some((k) => /^utm_/.test(k) && f[k])],
			['Referral', host !== ''],
			['Direct', true],
		];
		return rules.filter((r) => r[1])[0][0];
	}
	// The intent score (attribution_intent()), 0 to 100: engaged time, pages viewed, the visit and the message.
	function intent(f, message) {
		var n = (k) => parseInt(obj(c.weights)[k], 10) || 0;
		var text = String(message || '');
		var word = list(c.words).some((w) => String(w) !== '' && text.toLowerCase().indexOf(String(w).toLowerCase()) !== -1);
		var score = f.engaged_seconds > 300 ? n('engaged_over_5_min') : f.engaged_seconds >= 120 ? n('engaged_2_5_min') : 0;
		score += f.pages_viewed >= 6 ? n('pages_6_plus') : f.pages_viewed >= 3 ? n('pages_3_5') : 0;
		score += f.visits >= 3 ? n('visit_3_plus') : f.visits === 2 ? n('visit_2') : 0;
		score += Array.from(text).length > 100 ? n('message_over_100') : 0;
		score += word ? n('message_timing_budget') : 0;
		return Math.max(0, Math.min(100, score));
	}

	var isLeadForm = (form) => !!(form && form.hasAttribute && form.hasAttribute('data-lead-form'));
	// One hidden field, updated in place (a page restored from the back button keeps its inputs: never twice).
	function fill(form) {
		if (!isLeadForm(form)) {
			return;
		}
		var input = form.querySelector('input[type="hidden"][name="attribution"]');
		if (!input) {
			input = document.createElement('input');
			input.type = 'hidden';
			input.name = 'attribution';
			form.appendChild(input);
		}
		input.value = JSON.stringify(fields());
	}
	// A form added later (a pop-up) is filled when it is first used; again at submit time (capture phase: before
	// script.js sends the form).
	document.addEventListener('focusin', (e) => fill(e.target && e.target.form), true);
	document.addEventListener('submit', (e) => fill(e.target), true);
	var fillAll = () => Array.prototype.forEach.call(document.forms, fill);
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', fillAll);
	} else {
		fillAll();
	}

	// Called by script.js once the server accepted the form (and by a custom form handler).
	window.lpLeadSent = function (form) {
		var f = fields();
		var message = list(c.messageFields)
			.map((name) => form && form.elements && form.elements[name] && String(form.elements[name].value || '').trim())
			.filter(Boolean)[0];
		put(session, 'lp_lead', {
			form: (form && (form.getAttribute('data-form-name') || form.getAttribute('aria-label'))) || '',
			source: f.utm_source || (f.gclid || f.gad_campaignid ? 'google' : f.referrer ? 'referral' : 'direct'),
			medium: f.utm_medium || (f.gclid ? 'cpc' : ''),
			channel: channel(f),
			score: intent(f, message),
			at: Date.now(),
		});
	};

	// The thank-you page within 30 minutes of a sent form: record the enquiry, then generate_lead once.
	var page = (url) => {
		try {
			var u = new URL(url, window.location.href);
			return u.origin + u.pathname;
		} catch (e) {
			return '';
		}
	};
	var lead = c.thankYou && page(window.location.href) === page(c.thankYou) ? get(session, 'lp_lead') : null;
	if (lead) {
		put(session, 'lp_lead', null);
	}
	if (lead && Date.now() - lead.at < 30 * 60e3) {
		fields.enquiry();
		window.dataLayer = window.dataLayer || [];
		window.dataLayer.push({
			event: 'generate_lead',
			form_name: lead.form,
			lead_source: lead.source,
			lead_medium: lead.medium,
			lead_channel: lead.channel,
			intent_score: lead.score,
		});
		// Direct tags (no GTM): GA4 through gtag.js, Meta Pixel. With GTM, fire them from the generate_lead trigger in
		// the container instead.
		if (typeof window.gtag === 'function' && !window.google_tag_manager) {
			window.gtag('event', 'generate_lead', { form_name: lead.form });
		}
		if (typeof window.fbq === 'function') {
			window.fbq('track', 'Lead');
		}
	}
})();
