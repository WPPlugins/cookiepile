/* CookiePile admin: color pickers, Tracking Diagnostics runner, cookie scanner. */
(function ($, w, d) {
	'use strict';
	var A = w.cookiepileAdmin || {};
	var T = A.i18n || {};
	var SERVICES = A.services || [];

	$(function () {
		if ($.fn.wpColorPicker) { $('.cookiepile-color').wpColorPicker(); }

		/*
		 * The marker inside the color picker's big square is an <a href="#">, which WordPress draws
		 * that way for keyboard focus. Drag it and jQuery UI swallows the event, but CLICK it without
		 * moving and nothing cancels the link, so the browser follows "#" and throws the admin back to
		 * the top of the page. On a long settings screen that means picking a color costs you your
		 * place. The click still has to reach Iris, so this only cancels the navigation.
		 *
		 * Capture phase, and native rather than delegated through jQuery: jQuery UI's draggable stops
		 * the click propagating, so a listener on the document never runs while bubbling. Capture runs
		 * first, before anything can stop it, and preventDefault there still cancels the navigation.
		 */
		d.addEventListener('click', function (e) {
			var a = e.target && e.target.closest ? e.target.closest('a[href="#"]') : null;
			if (a && a.closest('.wp-picker-container')) { e.preventDefault(); }
		}, true);

		/*
		 * Rows that only apply while another field holds a given value. The color picker under
		 * "Button color source: Automatic" was the case that prompted this: it looked live, and the
		 * color it showed was quietly overridden by the one borrowed from the theme.
		 * The row's inputs are disabled, not removed, and a hidden twin carries the value through
		 * the save, so dimming never costs the setting.
		 */
		var $rows = $('tr[data-cookiepile-dim-field]');
		function sync() {
			$rows.each(function () {
				var $row = $(this);
				var $ctrl = $('#' + $row.data('cookiepile-dim-field'));
				if (!$ctrl.length) { return; }
				var dim = String($ctrl.val()) === String($row.data('cookiepile-dim-value'));
				$row.toggleClass('cookiepile-row-dim', dim);
				/* Leave the hidden twin alone: it is what keeps the value on save. */
				$row.find('input:not([type=hidden]), select, textarea').prop('disabled', dim);
				/* wpColorPicker builds its own button and swatch outside the original input. */
				$row.find('.wp-picker-container button, .wp-picker-container input').prop('disabled', dim);
			});
		}
		if ($rows.length) {
			sync();
			$rows.each(function () {
				$(document).on('change', '#' + $(this).data('cookiepile-dim-field'), sync);
			});
		}
	});

	/* ---------- shared helpers ---------- */
	function fmt(s) {
		var args = Array.prototype.slice.call(arguments, 1), i = 0;
		return String(s || '').replace(/%(\d+\$)?[sd]/g, function (m, pos) {
			var idx = pos ? parseInt(pos, 10) - 1 : i++;
			return args[idx] !== undefined ? args[idx] : m;
		});
	}
	function esc(s) { return $('<div>').text(String(s)).html(); }
	function api(path, body) {
		return $.ajax({
			url: A.rest + path,
			method: 'POST',
			contentType: 'application/json',
			data: JSON.stringify(body || {}),
			beforeSend: function (x) { x.setRequestHeader('X-WP-Nonce', A.nonce); }
		});
	}
	function serviceForUrl(u) {
		var s = String(u);
		for (var i = 0; i < SERVICES.length; i++) {
			var h = SERVICES[i].hosts || [];
			for (var j = 0; j < h.length; j++) {
				if (h[j] && s.indexOf(h[j]) !== -1) { return SERVICES[i]; }
			}
		}
		return null;
	}
	function serviceForCookie(name) {
		for (var i = 0; i < SERVICES.length; i++) {
			var c = SERVICES[i].cookies || [];
			for (var j = 0; j < c.length; j++) {
				try { if (new RegExp(c[j]).test(name)) { return SERVICES[i]; } } catch (e) { /* bad pattern, skip */ }
			}
		}
		return null;
	}
	function gcsOf(u) {
		var m = String(u).match(/[?&]gcs=([^&]+)/);
		return m ? decodeURIComponent(m[1]) : '';
	}
	function isGoogleHit(u) {
		return /\/g\/collect|\/collect\?|googleadservices\.com\/pagead\/conversion|doubleclick\.net\/pagead|google\.com\/pagead|\/ccm\/collect/.test(String(u));
	}
	function frameUrl(base, state) {
		var sep = base.indexOf('?') === -1 ? '?' : '&';
		return base + sep + 'cookiepile_diag=' + state + '&cookiepile_diag_nonce=' + encodeURIComponent(A.diagNonce) + '&cookiepile_nocache=' + Date.now();
	}
	function cookieNames(str) {
		var out = [];
		String(str || '').split(';').forEach(function (p) {
			var n = p.split('=')[0].trim();
			if (n) { out.push(n); }
		});
		return out;
	}
	function clearTrackingCookies() {
		var host = w.location.hostname;
		var parts = host.split('.');
		var domains = ['', host, '.' + host];
		if (parts.length > 2) { domains.push('.' + parts.slice(-2).join('.')); }
		cookieNames(d.cookie).forEach(function (n) {
			var s = serviceForCookie(n);
			if (!s || s.category === 'necessary') { return; }
			domains.forEach(function (dm) {
				d.cookie = n + '=; Max-Age=0; Path=/' + (dm ? '; Domain=' + dm : '');
			});
		});
	}
	function load(holder, url, waitMs) {
		return new Promise(function (resolve) {
			var f = d.createElement('iframe');
			f.setAttribute('tabindex', '-1');
			f.style.width = '1280px';
			f.style.height = '900px';
			var done = false;
			var finish = function (res) {
				if (done) { return; }
				done = true;
				try { f.parentNode.removeChild(f); } catch (e) { /* already gone */ }
				resolve(res);
			};
			f.onload = function () {
				setTimeout(function () {
					try {
						var win = f.contentWindow;
						var res = {
							ok: true,
							ours: !!(win.CookiePile && win.CookiePile.config),
							resources: win.performance.getEntriesByType('resource').map(function (e) { return e.name; }),
							cookies: cookieNames(win.document.cookie),
							storage: []
						};
						try { for (var i = 0; i < win.localStorage.length; i++) { res.storage.push(win.localStorage.key(i)); } } catch (e2) { /* storage blocked */ }
						finish(res);
					} catch (e) {
						finish({ ok: false });
					}
				}, waitMs);
			};
			setTimeout(function () { finish({ ok: false }); }, waitMs + 25000);
			f.src = url;
			holder.appendChild(f);
		});
	}

	/* ---------- diagnostics ---------- */
	function finding(level, text) {
		return '<li class="cookiepile-f cookiepile-f-' + esc(level) + '"><span class="cookiepile-badge">' + esc(T[level] || level) + '</span> ' + esc(text) + '</li>';
	}
	function evaluate(state, res, before) {
		var out = [];
		if (!res.ok) { out.push(['warning', T.frameFailed]); return out; }
		var seen = {}, gcsVals = [], trackers = 0;
		res.resources.forEach(function (u) {
			var s = serviceForUrl(u);
			if (!s || s.category === 'necessary') { return; }
			trackers++;
			if (s.signal === 'google') {
				if (isGoogleHit(u)) { gcsVals.push(gcsOf(u)); }
				seen[s.name] = true;
				return;
			}
			if (s.signal === 'microsoft' && A.mode === 'advanced' && state !== 'accept') { return; }
			seen[s.name] = s;
		});
		var newCookies = res.cookies.filter(function (n) {
			if (before.indexOf(n) !== -1) { return false; }
			var s = serviceForCookie(n);
			return s && s.category !== 'necessary';
		});
		if (state === 'none' || state === 'reject') {
			var leaks = Object.keys(seen).filter(function (k) { return seen[k] !== true; });
			leaks.forEach(function (k) { out.push(['critical', fmt(state === 'none' ? T.leakRequest : T.leakRequestRej, k)]); });
			var granted = gcsVals.filter(function (g) { return g && g !== 'G100'; });
			if (granted.length) { out.push(['critical', T.googleGranted]); } else if (gcsVals.length) { out.push(['ok', T.googleDenied]); }
			if (newCookies.length) { out.push(['critical', fmt(T.leakCookie, newCookies.join(', '))]); }
			if (!leaks.length && !granted.length && !newCookies.length) { out.push(['ok', state === 'none' ? T.cleanNone : T.cleanReject]); }
		} else {
			var names = Object.keys(seen);
			if (!trackers) { out.push(['info', T.nothingSeen]); }
			if (names.length) { out.push(['ok', fmt(T.acceptLoaded, names.join(', '))]); }
			if (gcsVals.some(function (g) { return g === 'G111'; })) { out.push(['ok', T.googleAccepted]); } else if (gcsVals.length && gcsVals.every(function (g) { return g === 'G100'; })) { out.push(['critical', T.googleStuck]); }
		}
		return out;
	}

	$(d).on('click', '#cookiepile-diag-run', function () {
		var $btn = $(this);
		var url = $.trim($('#cookiepile-diag-url').val()) || A.home;
		var $out = $('#cookiepile-diag-results').empty();
		var holder = d.getElementById('cookiepile-diag-frames');
		var counts = { critical: 0, warning: 0 };
		var tally = function (level) { if (counts[level] !== undefined) { counts[level]++; } };
		$btn.prop('disabled', true).text(T.running);

		api('diag/static', { url: url }).then(function (r) {
			var html = '<h3>' + esc(T['static']) + '</h3><ul class="cookiepile-findings">';
			(r.findings || []).forEach(function (f) { tally(f.level); html += finding(f.level, f.text); });
			$out.append(html + '</ul>');
		}, function (x) {
			var msg = (x.responseJSON && x.responseJSON.message) || 'Error';
			tally('warning');
			$out.append('<ul class="cookiepile-findings">' + finding('warning', msg) + '</ul>');
		}).always(function () {
			var states = ['none', 'reject', 'accept'];
			var html2 = '<h3>' + esc(T.runtime) + '</h3>';
			var chain = Promise.resolve();
			states.forEach(function (st) {
				chain = chain.then(function () {
					if ($('#cookiepile-diag-clear').is(':checked')) { clearTrackingCookies(); }
					var before = cookieNames(d.cookie);
					return load(holder, frameUrl(url, st), 6000).then(function (res) {
						var list = evaluate(st, res, before);
						html2 += '<h4>' + esc(T[st]) + '</h4><ul class="cookiepile-findings">';
						list.forEach(function (f) { tally(f[0]); html2 += finding(f[0], f[1]); });
						html2 += '</ul>';
					});
				});
			});
			chain.then(function () {
				$out.append(html2);
				$out.prepend('<p class="cookiepile-summary ' + (counts.critical ? 'is-bad' : 'is-good') + '">' + esc(fmt(T.summary, counts.critical, counts.warning)) + '</p>');
				api('diag/save', { url: url, summary: counts });
				$btn.prop('disabled', false).text(T.run);
			});
		});
	});

	/* ---------- scanner ---------- */
	$(d).on('click', '#cookiepile-scan-sitemap', function () {
		var $ta = $('#cookiepile-scan-urls');
		var locs = function (xml) {
			return $(xml).find('loc').map(function () { return $.trim($(this).text()); }).get();
		};
		$.get(A.sitemap).then(function (xml) {
			var list = locs(xml);
			var subs = list.filter(function (u) { return /\.xml(\?|$)/.test(u); });
			if (!subs.length) { $ta.val(list.slice(0, 30).join('\n')); return; }
			return $.when.apply($, subs.slice(0, 3).map(function (s) { return $.get(s); })).then(function () {
				var all = [];
				var args = subs.length === 1 ? [arguments] : Array.prototype.slice.call(arguments);
				args.forEach(function (a) { all = all.concat(locs(a[0])); });
				$ta.val(all.slice(0, 30).join('\n'));
			});
		}).fail(function () { w.alert(T.sitemapFail); });
	});

	$(d).on('click', '#cookiepile-scan-run', function () {
		var $btn = $(this);
		var urls = $('#cookiepile-scan-urls').val().split(/\s+/).map($.trim).filter(Boolean);
		var $out = $('#cookiepile-scan-results').empty();
		var holder = d.getElementById('cookiepile-scan-frames');
		if (!urls.length) { $out.text(T.noUrls); return; }
		$btn.prop('disabled', true);
		var ignore = /(^|\.)((fonts\.googleapis|fonts\.gstatic|s\.w|gravatar|secure\.gravatar|cdnjs\.cloudflare|cdn\.jsdelivr|unpkg|ajax\.googleapis|i[0-9]\.wp|stats\.wp)\.(com|org|net))$/;
		var siteHost = w.location.hostname.replace(/^www\./, '');
		var found = {}, cookies = {}, unknown = {};
		var chain = Promise.resolve();
		urls.forEach(function (u, i) {
			chain = chain.then(function () {
				$out.text(fmt(T.scanRunning, i + 1, urls.length));
				return load(holder, frameUrl(u, 'accept'), 4500).then(function (res) {
					if (!res.ok) { return; }
					res.resources.forEach(function (r) {
						var s = serviceForUrl(r);
						if (s) { found[s.id] = s; return; }
						var h;
						try { h = new URL(r).hostname; } catch (e) { return; }
						if (h.replace(/^www\./, '') !== siteHost && !ignore.test(h)) { unknown[h] = true; }
					});
					res.cookies.forEach(function (n) {
						var s = serviceForCookie(n);
						cookies[n] = { name: n, service: s ? s.id : '' };
						if (s) { found[s.id] = s; }
					});
				});
			});
		});
		chain.then(function () {
			var ids = Object.keys(found);
			var ck = Object.keys(cookies).map(function (k) { return cookies[k]; });
			var un = Object.keys(unknown);
			api('scan/save', { pages: urls.length, services: ids, cookies: ck, unknown: un }).always(function () {
				var html = '<p class="cookiepile-summary is-good">' + esc(T.scanDone) + '</p>';
				html += '<h3>' + esc(T.scanServices) + '</h3><ul>' + ids.map(function (id) { return '<li>' + esc(found[id].name) + ' <em>(' + esc(found[id].category) + ')</em></li>'; }).join('') + '</ul>';
				html += '<h3>' + esc(T.scanCookies) + '</h3><ul>' + ck.map(function (c) { return '<li><code>' + esc(c.name) + '</code> ' + (c.service && found[c.service] ? esc(found[c.service].name) : '<em>' + esc(T.unknownCookie) + '</em>') + '</li>'; }).join('') + '</ul>';
				if (un.length) { html += '<h3>' + esc(T.scanUnknown) + '</h3><ul>' + un.map(function (h) { return '<li><code>' + esc(h) + '</code></li>'; }).join('') + '</ul>'; }
				$out.html(html);
				$btn.prop('disabled', false);
			});
		});
	});
}(jQuery, window, document));
