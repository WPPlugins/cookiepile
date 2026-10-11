/* CookiePile front end: banner, preferences dialog, consent signals, unblocking. ES5, no dependencies. */
(function (w, d) {
	'use strict';
	var api = w.CookiePile;
	if (!api || !api.config) { return; }
	var C = api.config;
	var UI = C.ui || {};
	var CATS = ['preferences', 'statistics', 'marketing'];
	var listeners = [];
	var root = null;
	var lastFocus = null;
	var markN = 0; /* Keeps every inline copy of the mark on a mask id of its own. */

	/* ---------- helpers ---------- */
	function el(tag, attrs, text) {
		var n = (api.createElement ? api.createElement(tag) : d.createElement(tag));
		if (attrs) {
			for (var k in attrs) {
				if (Object.prototype.hasOwnProperty.call(attrs, k)) { n.setAttribute(k, attrs[k]); }
			}
		}
		if (text) { n.textContent = text; }
		return n;
	}
	function uuid() {
		if (w.crypto && w.crypto.randomUUID) { return w.crypto.randomUUID(); }
		return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) {
			var r = Math.random() * 16 | 0;
			return (c === 'x' ? r : (r & 3 | 8)).toString(16);
		});
	}
	function copyGranted(src) {
		var o = { necessary: true };
		for (var i = 0; i < CATS.length; i++) { o[CATS[i]] = !!src[CATS[i]]; }
		return o;
	}
	function fmt(s, a) { return String(s || '').replace('%s', a); }
	function catLabel(id) {
		var cats = UI.cats || [];
		for (var i = 0; i < cats.length; i++) { if (cats[i].id === id) { return cats[i].label; } }
		return id;
	}

	/* ---------- look: light or dark, logo ---------- */
	function rgba(str) {
		var m = String(str || '').match(/rgba?\(([^)]+)\)/);
		if (!m) { return null; }
		var p = m[1].split(',');
		return { r: +p[0], g: +p[1], b: +p[2], a: p.length > 3 ? +p[3] : 1 };
	}
	function siteIsDark() {
		var nodes = [d.body, d.documentElement];
		for (var i = 0; i < nodes.length; i++) {
			if (!nodes[i]) { continue; }
			var c = rgba(w.getComputedStyle(nodes[i]).backgroundColor);
			if (c && c.a > 0.5) {
				var lum = (0.2126 * c.r + 0.7152 * c.g + 0.0722 * c.b) / 255;
				return lum < 0.45;
			}
		}
		return false;
	}
	var themeCls = null;
	function theme() {
		if (themeCls !== null) { return themeCls; }
		var t = UI.theme || 'auto';
		if (t === 'auto') { t = siteIsDark() ? 'dark' : 'light'; }
		themeCls = (t === 'dark' || t === 'light') ? 'cookiepile-theme-' + t : '';
		if (themeCls === 'cookiepile-theme-dark') { d.documentElement.classList.add('cookiepile-site-dark'); }
		return themeCls;
	}
	/* ---------- look: accent color borrowed from the site ---------- */
	function parseColor(str) {
		var s = String(str || '').trim();
		var m = s.match(/^#([0-9a-f]{3}|[0-9a-f]{6})$/i);
		if (m) {
			var h = m[1];
			if (h.length === 3) { h = h[0] + h[0] + h[1] + h[1] + h[2] + h[2]; }
			return { r: parseInt(h.slice(0, 2), 16), g: parseInt(h.slice(2, 4), 16), b: parseInt(h.slice(4, 6), 16), a: 1 };
		}
		var c = rgba(s);
		return c && c.a > 0.85 ? c : null;
	}
	function lum(c) { return (0.2126 * c.r + 0.7152 * c.g + 0.0722 * c.b) / 255; }
	/* An accent has to be colored and mid-toned: greys, near-white and near-black are page furniture. */
	function isAccent(c) {
		if (!c) { return false; }
		var l = lum(c);
		if (l > 0.92 || l < 0.06) { return false; }
		return (Math.max(c.r, c.g, c.b) - Math.min(c.r, c.g, c.b)) > 24;
	}
	function hex2(n) { var s = Math.max(0, Math.min(255, Math.round(n))).toString(16); return s.length < 2 ? '0' + s : s; }
	function toHex(c) { return '#' + hex2(c.r) + hex2(c.g) + hex2(c.b); }
	/*
	 * Contrast, the WCAG way: gamma-corrected relative luminance, not the raw average used above
	 * for the cheap light-or-dark test. Borrowing a color from the site is only safe if the result
	 * can still be seen: a dark navy is a perfectly good accent on a white page and invisible on a
	 * dark banner, and it is used for the logo, the primary button fill, the Preferences border and
	 * the switches all at once, so one unreadable value takes the whole banner with it.
	 */
	function srgb(v) { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); }
	function relLum(c) { return 0.2126 * srgb(c.r) + 0.7152 * srgb(c.g) + 0.0722 * srgb(c.b); }
	function contrast(a, b) {
		var l1 = relLum(a), l2 = relLum(b);
		return (Math.max(l1, l2) + 0.05) / (Math.min(l1, l2) + 0.05);
	}
	function mix(c, t, amt) {
		return { r: c.r + (t.r - c.r) * amt, g: c.g + (t.g - c.g) * amt, b: c.b + (t.b - c.b) * amt, a: 1 };
	}
	/*
	 * Walk a copy of the accent toward white on a dark banner, toward black on a light one, until it
	 * clears 5.5:1. This copy never fills a button: it draws the thin things that sit ON the banner
	 * and vanish otherwise, the cookie mark, the focus ring and the floating button's glyph, and
	 * thin shapes need more headroom than a filled block, which is why 5.5 and not the 3:1 WCAG
	 * asks of a user interface component. The hue survives, so a blue site still gets a blue mark,
	 * just a legible one, and anything already bright enough (a teal, an orange) comes back
	 * untouched.
	 */
	function fitToBg(c, bg) {
		var target = relLum(bg) < 0.18 ? { r: 255, g: 255, b: 255, a: 1 } : { r: 0, g: 0, b: 0, a: 1 };
		var out = c, i;
		for (i = 0; i < 24 && contrast(out, bg) < 5.5; i++) { out = mix(out, target, 0.08); }
		return { r: Math.round(out.r), g: Math.round(out.g), b: Math.round(out.b), a: 1 };
	}
	/*
	 * The background the banner will actually paint. Careful here: :root carries --cookiepile-bg
	 * from the Banner tab (white unless changed), while the light and dark themes override it on
	 * .cookiepile-root itself. Reading :root would report white on a dark banner and send the
	 * accent the wrong way, so the theme wins and :root is consulted only in Custom mode.
	 */
	function bannerBg() {
		var t = theme();
		if (t === 'cookiepile-theme-dark') { return parseColor('#161b24'); }
		if (t === 'cookiepile-theme-light') { return parseColor('#ffffff'); }
		return parseColor(w.getComputedStyle(d.documentElement).getPropertyValue('--cookiepile-bg')) || parseColor('#ffffff');
	}
	/*
	 * Page furniture is not the site's color. The WordPress admin bar is the clearest case: its links
	 * are #2271b1 on every WordPress site ever made, it is only there for logged-in users, and it sits
	 * near the top of the DOM, so "the first colored link" found the admin's own chrome and handed
	 * back WordPress blue to the one person most likely to be looking. Our own banner is skipped for
	 * the same reason, and anything with no box has no color worth reading.
	 */
	function furniture(n) {
		if (n.closest && (n.closest('#wpadminbar') || n.closest('.cookiepile-root'))) { return true; }
		var r = n.getBoundingClientRect();
		return r.width < 4 || r.height < 4;
	}
	/* The most common accent among the first `limit` nodes, with how many times it was seen. */
	function tallyAccent(nodes, prop, limit) {
		var tally = {}, best = null, bestN = 0, i, c, h;
		for (i = 0; i < nodes.length && i < limit; i++) {
			if (furniture(nodes[i])) { continue; }
			c = parseColor(w.getComputedStyle(nodes[i])[prop]);
			if (!isAccent(c)) { continue; }
			h = toHex(c);
			tally[h] = (tally[h] || 0) + 1;
			if (tally[h] > bestN) { bestN = tally[h]; best = c; }
		}
		return { color: best, count: bestN };
	}
	function siteAccent() {
		var i, c;
		/*
		 * 1. the theme's own palette. Read from body, not from html: custom properties inherit, so
		 * body sees everything html declares AND everything the theme puts on body itself, which is
		 * where Elementor writes its kit (.elementor-kit-N is a body class) and where several block
		 * themes write theirs. Reading html alone missed those sites entirely and left them on the
		 * stylesheet's default green, which looked like "Automatic does nothing".
		 */
		var cs = w.getComputedStyle(d.body || d.documentElement);
		var props = ['--wp--preset--color--primary', '--wp--preset--color--accent', '--wp--preset--color--accent-1',
			'--wp--preset--color--theme-1', '--wp--preset--color--secondary',
			'--e-global-color-primary', '--e-global-color-accent', '--e-global-color-secondary',
			'--ast-global-color-0', '--global-palette1', '--theme-palette-color-1', '--paletteColor1'];
		for (i = 0; i < props.length; i++) {
			c = parseColor(cs.getPropertyValue(props[i]));
			if (isAccent(c)) { return c; }
		}
		/*
		 * 2. a prominent button's fill. A filled button in a color is a deliberate choice, so one is
		 * enough, but the most common fill wins when they disagree.
		 */
		var hit = tallyAccent(d.querySelectorAll('.wp-block-button__link, .wp-element-button, .elementor-button, a.button, .button, .btn, .btn-primary, input[type="submit"], button[type="submit"]'), 'backgroundColor', 16);
		if (hit.count >= 1) { return hit.color; }
		/*
		 * 3. the color the page gives its links, and it has to be the page's habit, not one link.
		 * TWO occurrences minimum, because a single colored link is usually not the site's color at
		 * all: on one real site the only colored link anywhere was a red "smaller text" control in an
		 * accessibility widget in the footer, so every inner page came out red while the front page,
		 * which has no such link, came out blue from the admin bar. Whatever is picked has to be the
		 * same on every page of the site or the banner changes color as the visitor walks around.
		 */
		hit = tallyAccent(d.querySelectorAll('a[href]'), 'color', 120);
		if (hit.count >= 2) { return hit.color; }
		return null;
	}
	/*
	 * The color the admin set on the Banner tab, as class-cookiepile-banner.php printed it into
	 * :root, read once and kept. Reading it again later would read back whatever applyAccent last
	 * wrote, and each pass would drag the color further from the one that was chosen.
	 */
	var chosenAccent = null;
	function applyAccent() {
		var bg = bannerBg();
		if (!chosenAccent) {
			chosenAccent = parseColor(w.getComputedStyle(d.documentElement).getPropertyValue('--cookiepile-accent')) || parseColor('#2f6f4f');
		}
		/*
		 * The accent is used EXACTLY as chosen or borrowed. Nothing is "corrected": a filled button
		 * in the admin's own color is the whole point, and an earlier version that lightened it for
		 * contrast shipped buttons nobody had picked. Legibility is handled beside it instead:
		 *   -fg    black or white, whichever reads on the fill
		 *   -line  a fitted copy, for the thin things that sit ON the banner and would otherwise
		 *          disappear: the cookie mark, the focus ring, the floating button's glyph
		 *   -edge  the button's own border: the accent itself, so a filled button stays one flat
		 *          color, unless the fill is so close to the banner that the button loses its shape,
		 *          and only then the fitted copy, to give it a rim.
		 */
		var c = (UI.accentM || 'auto') === 'auto' ? (siteAccent() || chosenAccent) : chosenAccent;
		var fitted = fitToBg(c, bg);
		var dark = { r: 16, g: 21, b: 31, a: 1 }, white = { r: 255, g: 255, b: 255, a: 1 };
		var st = d.documentElement.style;
		st.setProperty('--cookiepile-accent', toHex(c));
		st.setProperty('--cookiepile-accent-fg', contrast(c, dark) >= contrast(c, white) ? '#10151f' : '#ffffff');
		st.setProperty('--cookiepile-accent-line', toHex(fitted));
		st.setProperty('--cookiepile-accent-edge', toHex(contrast(c, bg) >= 1.6 ? c : fitted));
	}
	function logo(cls) {
		/*
		 * The cookie icon is the default, drawn inline so it costs no request and follows the
		 * accent color. The Banner tab switches it to the site icon, the theme logo or nothing.
		 */
		if (UI.logoMark) {
			var box = el('span', { 'class': cls + ' cookiepile-logo-mark' });
			box.innerHTML = mark('cookiepile-mark-logo-' + (++markN));
			return box;
		}
		if (!UI.logo) { return null; }
		var img = el('img', { src: UI.logo, alt: '', 'class': cls, width: '40', height: '40', decoding: 'async' });
		img.addEventListener('error', function () { if (img.parentNode) { img.parentNode.removeChild(img); } });
		return img;
	}

	/* ---------- storage ---------- */
	function save(granted, choice) {
		if (C.diag) { return; }
		var prev = api.stored && !api.stored.diag ? api.stored : null;
		var rec = { v: C.v, id: (prev && prev.id) || uuid(), t: Math.floor(Date.now() / 1000), c: {} };
		for (var i = 0; i < CATS.length; i++) { rec.c[CATS[i]] = granted[CATS[i]] ? 1 : 0; }
		var secure = w.location.protocol === 'https:' ? '; Secure' : '';
		d.cookie = (C.cookie || 'cookiepile_consent') + '=' + encodeURIComponent(JSON.stringify(rec)) +
			'; Max-Age=' + ((C.days || 365) * 86400) + '; Path=/; SameSite=Lax' + secure;
		api.stored = rec;
		if (C.log) {
			var body = JSON.stringify({ id: rec.id, choice: choice, c: rec.c, v: C.v });
			try {
				w.fetch(C.log, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: body, keepalive: true, credentials: 'omit' });
			} catch (e) { /* logging never blocks the visitor */ }
		}
	}

	/* ---------- signals ---------- */
	function signal(granted) {
		if (C.cm && C.cm.on && typeof w.gtag === 'function') {
			w.gtag('consent', 'update', api.googleState(granted));
		}
		if (C.cm && C.cm.uet) {
			w.uetq = w.uetq || [];
			w.uetq.push('consent', 'update', { ad_storage: granted.marketing ? 'granted' : 'denied' });
		}
		if (C.cm && C.cm.clar && typeof w.clarity === 'function') {
			w.clarity('consentv2', {
				ad_Storage: granted.marketing ? 'granted' : 'denied',
				analytics_Storage: granted.statistics ? 'granted' : 'denied'
			});
		}
		if (C.cm && C.cm.dl) {
			w.dataLayer = w.dataLayer || [];
			w.dataLayer.push({
				event: 'cookiepile_consent_update',
				cookiepile_preferences: granted.preferences,
				cookiepile_statistics: granted.statistics,
				cookiepile_marketing: granted.marketing
			});
		}
		/* WP Consent API (Site Kit, WooCommerce and others read it). */
		if (typeof w.wp_set_consent === 'function') {
			w.wp_consent_type = 'optin';
			w.wp_set_consent('functional', 'allow');
			w.wp_set_consent('preferences', granted.preferences ? 'allow' : 'deny');
			w.wp_set_consent('statistics', granted.statistics ? 'allow' : 'deny');
			w.wp_set_consent('statistics-anonymous', granted.statistics ? 'allow' : 'deny');
			w.wp_set_consent('marketing', granted.marketing ? 'allow' : 'deny');
		}
		for (var i = 0; i < listeners.length; i++) {
			try { listeners[i](copyGranted(granted)); } catch (e) { /* a broken listener must not stop the others */ }
		}
		var ev;
		try { ev = new w.CustomEvent('cookiepile:consent', { detail: copyGranted(granted) }); } catch (e2) {
			ev = d.createEvent('CustomEvent'); ev.initCustomEvent('cookiepile:consent', false, false, copyGranted(granted));
		}
		d.dispatchEvent(ev);
	}

	/* ---------- unblocking ---------- */
	function runQueue(list, i, done) {
		if (i >= list.length) { if (done) { done(); } return; }
		var old = list[i];
		var s = api.createElement ? api.createElement('script') : d.createElement('script');
		for (var a = 0; a < old.attributes.length; a++) {
			var at = old.attributes[a];
			if (at.name === 'type' || at.name.indexOf('data-cookiepile') === 0) { continue; }
			s.setAttribute(at.name, at.value);
		}
		var t = old.getAttribute('data-cookiepile-type');
		if (t) { s.setAttribute('type', t); }
		s.setAttribute('data-cookiepile-ran', '1');
		var src = old.getAttribute('data-cookiepile-src');
		if (src) {
			var next = function () { runQueue(list, i + 1, done); };
			s.onload = next;
			s.onerror = next;
			s.src = src;
			old.parentNode.replaceChild(s, old);
		} else {
			s.text = old.text || old.textContent;
			old.parentNode.replaceChild(s, old);
			runQueue(list, i + 1, done);
		}
	}
	function unblock(granted) {
		var q = d.querySelectorAll('script[type="text/plain"][data-cookiepile-category]');
		var list = [];
		var cats = [], svcs = [];
		for (var i = 0; i < q.length; i++) {
			var qc = q[i].getAttribute('data-cookiepile-category');
			if (!granted[qc]) { continue; }
			list.push(q[i]);
			if (cats.indexOf(qc) < 0) { cats.push(qc); }
			var qs = q[i].getAttribute('data-cookiepile-service');
			if (qs && svcs.indexOf(qs) < 0) { svcs.push(qs); }
		}
		/*
		 * The queue is asynchronous: a script with a src finishes loading long after unblock()
		 * returns, and by then the theme's own DOM-ready init has already run and found nothing.
		 * cookiepile:consent fires too early to be useful for that, so announce the END of the
		 * queue separately. A theme listens for cookiepile:unblocked and initializes there instead
		 * of polling for a global or waiting for the visitor to reload.
		 */
		runQueue(list, 0, function () { announceRan(cats, svcs); });
		var frames = d.querySelectorAll('iframe[data-cookiepile-src]');
		for (var f = 0; f < frames.length; f++) {
			var fr = frames[f];
			var cat = fr.getAttribute('data-cookiepile-category');
			if (granted[cat]) {
				fr.setAttribute('src', fr.getAttribute('data-cookiepile-src'));
				fr.removeAttribute('data-cookiepile-src');
				var ph = fr.previousSibling;
				if (ph && ph.className === 'cookiepile-placeholder') { ph.parentNode.removeChild(ph); }
				fr.style.display = '';
			} else {
				placeholder(fr, cat);
			}
		}
		embeds(granted);
	}
	function announceRan(cats, svcs) {
		var detail = { categories: cats, services: svcs };
		var ev;
		try { ev = new w.CustomEvent('cookiepile:unblocked', { detail: detail }); } catch (e) {
			ev = d.createEvent('CustomEvent'); ev.initCustomEvent('cookiepile:unblocked', false, false, detail);
		}
		d.dispatchEvent(ev);
	}

	/* ---------- placeholders ---------- */
	/*
	 * Shared box. An iframe embed is replaced by one of these; a script-drawn embed gets one inside
	 * its own container, because the container is all that is left of it.
	 */
	function phBox(cat, name) {
		var box = el('div', { 'class': 'cookiepile-placeholder', 'data-cookiepile-ph': cat });
		box.appendChild(el('p', null, (name ? name + ': ' : '') + fmt(UI.blocked, catLabel(cat))));
		var b = el('button', { type: 'button', 'class': 'cookiepile-btn cookiepile-btn-primary' }, UI.load);
		b.addEventListener('click', function () {
			var g = copyGranted(api.granted);
			g[cat] = true;
			decide(g, 'custom');
		});
		box.appendChild(b);
		return box;
	}
	function placeholder(fr, cat) {
		var prev = fr.previousSibling;
		if (prev && prev.className === 'cookiepile-placeholder') { return; }
		var box = phBox(cat, fr.getAttribute('data-cookiepile-name') || '');
		var wdt = fr.getAttribute('width');
		var hgt = fr.getAttribute('height');
		if (wdt && /^\d+$/.test(wdt)) { box.style.maxWidth = wdt + 'px'; }
		if (hgt && /^\d+$/.test(hgt)) { box.style.minHeight = Math.min(parseInt(hgt, 10), 480) + 'px'; }
		fr.style.display = 'none';
		fr.parentNode.insertBefore(box, fr);
	}
	/*
	 * Script-drawn embeds. Blocking the script leaves the container the theme printed for it, empty
	 * and usually still holding its height: a silent hole in the page with nothing to click. There
	 * is no src to swap and no iframe to hide, so the only handle is the container, and only the
	 * site knows which element that is. Hence the opt-in attribute, plus the handful of containers
	 * common enough to recognize without being told.
	 */
	var EMBED_SELECTORS = { 'google-maps': '.acf-map' };
	function embedTargets(id) {
		if (!/^[a-z0-9_.-]+$/i.test(id)) { return []; }
		var sel = '[data-cookiepile-embed="' + id + '"]';
		if (EMBED_SELECTORS[id]) { sel += ', ' + EMBED_SELECTORS[id]; }
		try { return d.querySelectorAll(sel); } catch (e) { return []; }
	}
	function embeds(granted) {
		if (!C.ph) { return; }
		/*
		 * Clear first. A re-injected script drops its data-cookiepile-* attributes, so once a
		 * category is granted there is nothing left in the DOM that names it: the box has to carry
		 * its own category to be findable again.
		 */
		var done = d.querySelectorAll('.cookiepile-embed-box');
		for (var i = 0; i < done.length; i++) {
			var box = done[i];
			if (!granted[box.getAttribute('data-cookiepile-ph')] || !box.parentNode) { continue; }
			box.parentNode.classList.remove('cookiepile-embed-blocked');
			box.parentNode.removeChild(box);
		}
		var q = d.querySelectorAll('script[type="text/plain"][data-cookiepile-service]');
		var seen = {};
		for (var s = 0; s < q.length; s++) {
			var id = q[s].getAttribute('data-cookiepile-service');
			var cat = q[s].getAttribute('data-cookiepile-category');
			if (!id || seen[id] || granted[cat]) { continue; }
			seen[id] = 1;
			var t = embedTargets(id);
			for (var j = 0; j < t.length; j++) {
				if (t[j].querySelector('.cookiepile-embed-box')) { continue; }
				var box2 = phBox(cat, q[s].getAttribute('data-cookiepile-name') || '');
				box2.setAttribute('class', 'cookiepile-placeholder cookiepile-embed-box');
				t[j].classList.add('cookiepile-embed-blocked');
				t[j].appendChild(box2);
			}
		}
	}

	/* ---------- decisions ---------- */
	function decide(granted, choice) {
		var before = copyGranted(api.granted);
		var revoked = false;
		for (var i = 0; i < CATS.length; i++) {
			if (before[CATS[i]] && !granted[CATS[i]]) { revoked = true; }
		}
		api.granted = copyGranted(granted);
		for (var k in api.granted) {
			if (Object.prototype.hasOwnProperty.call(api.granted, k)) { api.granted[k] = !!api.granted[k]; }
		}
		save(api.granted, choice);
		signal(api.granted);
		closeAll();
		if (revoked && !C.diag) {
			/* Scripts that already ran cannot be un-run. Reload so the page starts clean. */
			w.location.reload();
			return;
		}
		unblock(api.granted);
		reopenButton();
	}
	function all(v) {
		var g = { necessary: true };
		for (var i = 0; i < CATS.length; i++) { g[CATS[i]] = v; }
		return g;
	}

	/* ---------- UI ---------- */
	function closeAll() {
		if (root && root.parentNode) { root.parentNode.removeChild(root); }
		root = null;
		d.documentElement.classList.remove('cookiepile-lock');
		if (lastFocus && lastFocus.focus) { try { lastFocus.focus(); } catch (e) { /* ignore */ } }
	}
	function trap(container) {
		container.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && api.stored) { closeAll(); return; }
			if (e.key !== 'Tab') { return; }
			var f = container.querySelectorAll('button, [href], input, [tabindex]:not([tabindex="-1"])');
			if (!f.length) { return; }
			var first = f[0], last = f[f.length - 1];
			if (e.shiftKey && d.activeElement === first) { last.focus(); e.preventDefault(); } else if (!e.shiftKey && d.activeElement === last) { first.focus(); e.preventDefault(); }
		});
	}
	function shell(kind) {
		closeAll();
		lastFocus = d.activeElement;
		root = el('div', { 'class': 'cookiepile-root ' + theme(), dir: C.rtl ? 'rtl' : 'ltr' });
		var box = el('div', {
			'class': 'cookiepile-' + kind + ' cookiepile-layout-' + (kind === 'prefs' ? 'modal' : UI.layout) + ' cookiepile-pos-' + UI.position,
			role: 'dialog',
			'aria-modal': (kind === 'prefs' || UI.layout === 'modal') ? 'true' : 'false',
			'aria-labelledby': 'cookiepile-title-' + kind
		});
		if (kind === 'prefs' || UI.layout === 'modal') {
			root.appendChild(el('div', { 'class': 'cookiepile-backdrop' }));
			d.documentElement.classList.add('cookiepile-lock');
		}
		root.appendChild(box);
		d.body.appendChild(root);
		trap(box);
		return box;
	}
	function buttons(parent, withPrefs, existingRow) {
		var row = existingRow || el('div', { 'class': 'cookiepile-actions' });
		var accept = el('button', { type: 'button', 'class': 'cookiepile-btn cookiepile-btn-primary', 'data-cookiepile-action': 'accept' }, UI.accept);
		var reject = el('button', { type: 'button', 'class': 'cookiepile-btn ' + (UI.equal ? 'cookiepile-btn-primary' : 'cookiepile-btn-secondary'), 'data-cookiepile-action': 'reject' }, UI.reject);
		accept.addEventListener('click', function () { decide(all(true), 'accept_all'); });
		reject.addEventListener('click', function () { decide(all(false), 'reject_all'); });
		if (withPrefs) {
			var prefs = el('button', { type: 'button', 'class': 'cookiepile-btn cookiepile-btn-secondary', 'data-cookiepile-action': 'prefs' }, UI.prefs);
			prefs.addEventListener('click', function () { openPrefs(); });
			row.appendChild(prefs);
		}
		row.appendChild(reject);
		row.appendChild(accept);
		if (!existingRow) { parent.appendChild(row); }
		return accept;
	}
	function openBanner() {
		var box = shell('banner');
		var inner = el('div', { 'class': 'cookiepile-inner' });
		var brand = el('div', { 'class': 'cookiepile-brand' });
		var img = logo('cookiepile-logo');
		if (img) { brand.appendChild(img); }
		brand.appendChild(el('h2', { 'class': 'cookiepile-title', id: 'cookiepile-title-banner' }, UI.title));
		inner.appendChild(brand);
		var p = el('p', { 'class': 'cookiepile-message' }, UI.message);
		if (UI.policy) {
			p.appendChild(d.createTextNode(' '));
			p.appendChild(el('a', { href: UI.policy, 'class': 'cookiepile-link' }, UI.policyT));
		}
		inner.appendChild(p);
		box.appendChild(inner);
		var first = buttons(box, true);
		if (UI.layout === 'modal') { first.focus(); }
	}
	function openPrefs() {
		var box = shell('prefs');
		var head = el('div', { 'class': 'cookiepile-prefs-head' });
		var brand = el('div', { 'class': 'cookiepile-brand' });
		var img = logo('cookiepile-logo');
		if (img) { brand.appendChild(img); }
		brand.appendChild(el('h2', { 'class': 'cookiepile-title', id: 'cookiepile-title-prefs' }, UI.prefs));
		head.appendChild(brand);
		if (api.stored) {
			var x = el('button', { type: 'button', 'class': 'cookiepile-close', 'aria-label': UI.close }, '×');
			x.addEventListener('click', closeAll);
			head.appendChild(x);
		}
		box.appendChild(head);
		var list = el('div', { 'class': 'cookiepile-cats' });
		var inputs = {};
		var cats = UI.cats || [];
		for (var i = 0; i < cats.length; i++) {
			var c = cats[i];
			var row = el('div', { 'class': 'cookiepile-cat' });
			var id = 'cookiepile-cat-' + c.id;
			var label = el('label', { 'for': id, 'class': 'cookiepile-cat-label' }, c.label);
			var input = el('input', { type: 'checkbox', id: id, role: 'switch', 'class': 'cookiepile-switch' });
			if (c.locked) {
				input.checked = true;
				input.disabled = true;
				input.setAttribute('aria-describedby', id + '-always');
			} else {
				input.checked = !!api.granted[c.id];
				inputs[c.id] = input;
			}
			var top = el('div', { 'class': 'cookiepile-cat-top' });
			top.appendChild(label);
			if (c.locked) { top.appendChild(el('span', { 'class': 'cookiepile-always', id: id + '-always' }, UI.always)); }
			top.appendChild(input);
			row.appendChild(top);
			row.appendChild(el('p', { 'class': 'cookiepile-cat-desc' }, c.desc));
			list.appendChild(row);
		}
		box.appendChild(list);
		var actions = el('div', { 'class': 'cookiepile-actions cookiepile-actions-prefs' });
		var saveBtn = el('button', { type: 'button', 'class': 'cookiepile-btn cookiepile-btn-secondary cookiepile-btn-save', 'data-cookiepile-action': 'save' }, UI.save);
		saveBtn.addEventListener('click', function () {
			var g = { necessary: true };
			for (var k = 0; k < CATS.length; k++) { g[CATS[k]] = inputs[CATS[k]] ? inputs[CATS[k]].checked : false; }
			decide(g, 'custom');
		});
		actions.appendChild(saveBtn);
		box.appendChild(actions);
		buttons(box, false, actions);
		/*
		 * Vendor credit. OFF unless the site owner switches it on (WordPress.org guideline 10), and
		 * only ever here in the dialog, never on the banner bar.
		 */
		if (UI.brand && UI.brandT && UI.brandU) {
			var credit = el('div', { 'class': 'cookiepile-credit' });
			var creditLink = el('a', { href: UI.brandU, target: '_blank', rel: 'noopener nofollow' });
			creditLink.innerHTML = mark('cookiepile-mark-credit');
			creditLink.appendChild(el('span', {}, UI.brandT));
			credit.appendChild(creditLink);
			box.appendChild(credit);
		}
		var firstInput = inputs.preferences || saveBtn;
		firstInput.focus();
	}
	/*
	 * The CookiePile mark, drawn in currentColor so it follows the banner theme and the accent
	 * color. The gap between the stack and the front cookie is cut with a <mask>: an even-odd
	 * subpath would fill the area outside the stack instead of clearing it. Each copy needs its
	 * own mask id, because ids are document wide and the button and the credit can both be on
	 * the page at once.
	 */
	function mark(id, size) {
		var s = size ? ' width="' + size + '" height="' + size + '"' : '';
		return '<svg viewBox="0 0 24 24"' + s + ' fill="currentColor" fill-rule="evenodd" aria-hidden="true" focusable="false">' +
			'<mask id="' + id + '" maskUnits="userSpaceOnUse" x="0" y="0" width="24" height="24">' +
			'<rect width="24" height="24" fill="#fff"/><circle cx="15.9" cy="13.8" r="7.85" fill="#000"/></mask>' +
			'<path mask="url(#' + id + ')" d="M 1.6 7 A 6 2.7 0 0 1 13.6 7 L 13.6 18.9 A 6 2.7 0 0 1 1.6 18.9 Z M 1.6 9 A 6 2.7 0 0 0 13.6 9 L 13.6 10.3 A 6 2.7 0 0 1 1.6 10.3 Z M 1.6 12.3 A 6 2.7 0 0 0 13.6 12.3 L 13.6 13.6 A 6 2.7 0 0 1 1.6 13.6 Z M 1.6 15.6 A 6 2.7 0 0 0 13.6 15.6 L 13.6 16.9 A 6 2.7 0 0 1 1.6 16.9 Z M 4.7 6.2 a 1 1 0 1 0 2 0 a 1 1 0 1 0 -2 0 Z M 8.6 5.8 a 1 1 0 1 0 2 0 a 1 1 0 1 0 -2 0 Z"/>' +
			'<path d="M 22.18 11.78 A 6.6 6.6 0 1 1 17.92 7.52 A 3.1 3.1 0 0 0 22.18 11.78 Z M 12.85 11.4 a 1.15 1.15 0 1 0 2.3 0 a 1.15 1.15 0 1 0 -2.3 0 Z M 17.05 16.2 a 1.15 1.15 0 1 0 2.3 0 a 1.15 1.15 0 1 0 -2.3 0 Z M 12.45 16.4 a 1.15 1.15 0 1 0 2.3 0 a 1.15 1.15 0 1 0 -2.3 0 Z"/></svg>';
	}
	function reopenButton() {
		if (!UI.reopen || !C.show || d.querySelector('.cookiepile-reopen')) { return; }
		/*
		 * dir is set here as well as on the banner root. This button is appended to <body>, not
		 * inside the root, so it would otherwise take its direction from the page. On a right to
		 * left site whose theme does not put dir on <html>, the banner flipped and the button did
		 * not, leaving it on the wrong side. Its side rules use inset-inline, so dir decides.
		 */
		var b = el('button', { type: 'button', 'class': 'cookiepile-reopen cookiepile-side-' + UI.side + ' ' + theme(), dir: C.rtl ? 'rtl' : 'ltr', 'aria-label': UI.reopenT, title: UI.reopenT });
		/*
		 * Always the CookiePile mark, never the site logo. On a button that persists after the
		 * visitor has chosen, the site's own logo says nothing about what the button does; a pile
		 * of cookies does.
		 */
		b.innerHTML = mark('cookiepile-mark-button', 24);
		b.addEventListener('click', openPrefs);
		d.body.appendChild(b);
	}

	/* ---------- public API ---------- */
	api.open = openPrefs;
	api.on = function (cb) { if (typeof cb === 'function') { listeners.push(cb); } };
	api.acceptAll = function () { decide(all(true), 'accept_all'); };
	/* Apply a state WITHOUT recording a choice (used by region rules where no banner is needed). */
	api.apply = function (g, keepBanner) {
		api.granted = copyGranted(g);
		signal(api.granted);
		if (!keepBanner) { closeAll(); }
		unblock(api.granted);
	};
	api.rejectAll = function () { decide(all(false), 'reject_all'); };

	/* ---------- boot ---------- */
	function boot() {
		theme();
		applyAccent();
		d.addEventListener('click', function (e) {
			var t = e.target && e.target.closest ? e.target.closest('.cookiepile-open, [data-cookiepile-open]') : null;
			if (t) { e.preventDefault(); openPrefs(); }
		});
		if (C.diag) {
			unblock(api.granted);
			if (C.diag !== 'none') { signal(api.granted); }
			return;
		}
		if (api.stored) {
			unblock(api.granted);
			reopenButton();
		} else {
			unblock(api.granted);
			if (C.show) { openBanner(); }
		}
	}
	if (d.readyState === 'loading') { d.addEventListener('DOMContentLoaded', boot); } else { boot(); }
}(window, document));
