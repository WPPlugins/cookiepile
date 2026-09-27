/* CookiePile head snippet. Runs inline at the top of <head>, before any tag. Keep it small and ES5. */
(function (w, d) {
	'use strict';
	var C = w.cookiepileConfig || {};
	var CATS = ['preferences', 'statistics', 'marketing'];

	function readStored() {
		var m = d.cookie.match(new RegExp('(?:^|; )' + (C.cookie || 'cookiepile_consent') + '=([^;]*)'));
		if (!m) { return null; }
		try {
			var o = JSON.parse(decodeURIComponent(m[1]));
			if (!o || typeof o.c !== 'object' || o.v !== C.v) { return null; }
			return o;
		} catch (e) { return null; }
	}

	var stored = null;
	var granted = { necessary: true, preferences: false, statistics: false, marketing: false };
	if (C.diag === 'accept') {
		granted.preferences = granted.statistics = granted.marketing = true;
		stored = { diag: true };
	} else if (C.diag === 'reject') {
		stored = { diag: true };
	} else if (!C.diag) {
		stored = readStored();
		if (stored) {
			for (var i = 0; i < CATS.length; i++) { granted[CATS[i]] = !!stored.c[CATS[i]]; }
		}
	}

	var api = w.CookiePile = w.CookiePile || {};
	api.config = C;
	api.stored = stored;
	api.granted = granted;
	/* Read api.granted, not the local object: cookiepile.js replaces api.granted when the visitor decides. */
	api.allowed = function (cat) { return cat === 'necessary' || !!(api.granted || {})[cat]; };

	function googleState(g) {
		var out = {}, map = (C.cm && C.cm.map) || {};
		for (var k in map) {
			if (Object.prototype.hasOwnProperty.call(map, k)) {
				out[k] = (map[k] === 'necessary' || g[map[k]]) ? 'granted' : 'denied';
			}
		}
		return out;
	}
	api.googleState = googleState;

	w.dataLayer = w.dataLayer || [];
	if (typeof w.gtag !== 'function') {
		w.gtag = function () { w.dataLayer.push(arguments); };
	}

	if (C.cm && C.cm.on) {
		var def = googleState({ necessary: true });
		if (C.cm.wait) { def.wait_for_update = C.cm.wait; }
		w.gtag('consent', 'default', def);
		if (C.cm.redact) { w.gtag('set', 'ads_data_redaction', true); }
		if (C.cm.pass) { w.gtag('set', 'url_passthrough', true); }
		if (stored) { w.gtag('consent', 'update', googleState(granted)); }
	}

	if (C.cm && C.cm.uet) {
		w.uetq = w.uetq || [];
		w.uetq.push('consent', 'default', { ad_storage: 'denied' });
		if (granted.marketing) { w.uetq.push('consent', 'update', { ad_storage: 'granted' }); }
	}

	if (C.cm && C.cm.clar) {
		w.clarity = w.clarity || function () { (w.clarity.q = w.clarity.q || []).push(arguments); };
		w.clarity('consentv2', {
			ad_Storage: granted.marketing ? 'granted' : 'denied',
			analytics_Storage: granted.statistics ? 'granted' : 'denied'
		});
	}

	if (C.cm && C.cm.dl && stored) {
		w.dataLayer.push({
			event: 'cookiepile_consent_update',
			cookiepile_preferences: granted.preferences,
			cookiepile_statistics: granted.statistics,
			cookiepile_marketing: granted.marketing
		});
	}

	/* Scripts added later by other code (tag managers, page builders). The server already rewrote
	 * the ones in the HTML; these rules catch the ones created in the browser. */
	var rules = C.bl || [];
	/* First match wins; a rule with c = null means "known, but not blocked". */
	function ruleFor(text) {
		if (!text) { return null; }
		for (var r = 0; r < rules.length; r++) {
			if (text.indexOf(rules[r].p) !== -1) { return rules[r].c || null; }
		}
		return null;
	}
	api.ruleFor = ruleFor;

	if (rules.length && w.HTMLScriptElement && Object.getOwnPropertyDescriptor) {
		var proto = w.HTMLScriptElement.prototype;
		var srcDesc = Object.getOwnPropertyDescriptor(proto, 'src');
		var typeDesc = Object.getOwnPropertyDescriptor(proto, 'type');
		var origCreate = d.createElement;
		api.createElement = function () { return origCreate.apply(d, arguments); };
		if (srcDesc && typeDesc && srcDesc.set && typeDesc.set) {
			d.createElement = function () {
				var el = origCreate.apply(d, arguments);
				if (String(arguments[0]).toLowerCase() !== 'script') { return el; }
				try {
					Object.defineProperties(el, {
						src: {
							configurable: true,
							get: function () { return srcDesc.get.call(el); },
							set: function (v) {
								var cat = ruleFor(String(v));
								if (cat && !api.allowed(cat)) {
									typeDesc.set.call(el, 'text/plain');
									el.setAttribute('data-cookiepile-category', cat);
									el.setAttribute('data-cookiepile-src', String(v));
									return;
								}
								srcDesc.set.call(el, v);
							}
						},
						type: {
							configurable: true,
							get: function () { return typeDesc.get.call(el); },
							set: function (v) {
								typeDesc.set.call(el, el.hasAttribute('data-cookiepile-src') ? 'text/plain' : v);
							}
						}
					});
					var origSet = el.setAttribute;
					el.setAttribute = function (n, v) {
						if (n === 'src' || n === 'type') { el[n] = v; return; }
						origSet.call(el, n, v);
					};
				} catch (e) { /* leave the element untouched */ }
				return el;
			};
		}
	}

	if (rules.length && w.MutationObserver) {
		var mo = new w.MutationObserver(function (list) {
			for (var i = 0; i < list.length; i++) {
				var nodes = list[i].addedNodes;
				for (var j = 0; j < nodes.length; j++) {
					var n = nodes[j];
					if (n.tagName !== 'SCRIPT' || n.type === 'text/plain' || n.hasAttribute('data-cookiepile-ignore')) { continue; }
					var cat = ruleFor(n.src || n.textContent);
					if (cat && !api.allowed(cat)) {
						n.type = 'text/plain';
						n.setAttribute('data-cookiepile-category', cat);
						if (n.src) { n.setAttribute('data-cookiepile-src', n.src); n.removeAttribute('src'); }
					}
				}
			}
		});
		mo.observe(d.documentElement, { childList: true, subtree: true });
		api.observer = mo;
	}
}(window, document));
