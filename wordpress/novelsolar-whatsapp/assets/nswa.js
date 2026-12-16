/**
 * Picks one WhatsApp agent for this visitor and points every WhatsApp link on
 * the page at them.
 *
 * The choice happens here, in the browser, rather than in PHP, because the site
 * is full-page cached — see the note at the top of class-nswa-frontend.php. The
 * HTML is the same for everybody; only this script differs per visitor.
 */
(function () {
	'use strict';

	var cfg = window.NSWA;
	if (!cfg || !cfg.agents || !cfg.agents.length) {
		return;
	}

	var STORE = 'nswa_agent';
	var SELECTOR = 'a[href*="wa.me"], a[href*="whatsapp"]';
	var IS_WA = /(?:wa\.me|whatsapp\.com\/send|api\.whatsapp\.com|web\.whatsapp\.com|whatsapp:)/i;

	var chosen = null;

	function weightOf(a) {
		return a.weight > 0 ? a.weight : 1;
	}

	function weightedPick(list) {
		var total = 0;
		var i;
		for (i = 0; i < list.length; i++) {
			total += weightOf(list[i]);
		}
		var r = Math.random() * total;
		for (i = 0; i < list.length; i++) {
			r -= weightOf(list[i]);
			if (r < 0) {
				return list[i];
			}
		}
		return list[list.length - 1];
	}

	function byId(id) {
		for (var i = 0; i < cfg.agents.length; i++) {
			if (cfg.agents[i].id === id) {
				return cfg.agents[i];
			}
		}
		return null;
	}

	function remembered() {
		if (!(cfg.stickyDays > 0)) {
			return null;
		}
		try {
			var raw = window.localStorage.getItem(STORE);
			if (!raw) {
				return null;
			}
			var saved = JSON.parse(raw);
			if (!saved || !saved.id || !(saved.exp > Date.now())) {
				return null;
			}
			// byId returns null when that agent has since been switched off or
			// removed, which correctly sends the visitor back into the rotation
			// rather than to a number nobody is watching.
			return byId(saved.id);
		} catch (e) {
			return null;
		}
	}

	function remember(agent) {
		if (!(cfg.stickyDays > 0)) {
			return;
		}
		try {
			window.localStorage.setItem(STORE, JSON.stringify({
				id: agent.id,
				exp: Date.now() + cfg.stickyDays * 86400000
			}));
		} catch (e) {
			// Private browsing, or storage full. Not worth failing a chat over.
		}
	}

	function agent() {
		if (chosen) {
			return chosen;
		}
		chosen = remembered();
		if (!chosen) {
			chosen = weightedPick(cfg.agents);
			remember(chosen);
		}
		return chosen;
	}

	/** The ?text= already on a link, so an existing prefilled message survives. */
	function existingText(href) {
		var m = /[?&]text=([^&]*)/.exec(href || '');
		if (!m) {
			return '';
		}
		try {
			return decodeURIComponent(m[1].replace(/\+/g, ' '));
		} catch (e) {
			return '';
		}
	}

	function message(fallback) {
		var text = cfg.message || '';
		if (!text) {
			return fallback || '';
		}
		return text
			.replace(/\{page_title\}/g, document.title || '')
			.replace(/\{page_url\}/g, window.location.href)
			.replace(/\{site_name\}/g, cfg.siteName || '');
	}

	function buildUrl(a, originalHref) {
		var text = message(existingText(originalHref));
		var url = 'https://wa.me/' + a.number;
		if (text) {
			url += '?text=' + encodeURIComponent(text);
		}
		return url;
	}

	function apply(link) {
		if (!link || link.getAttribute('data-nswa') === '1') {
			return;
		}
		var href = link.getAttribute('href') || '';
		if (!IS_WA.test(href)) {
			return;
		}
		link.setAttribute('data-nswa', '1');
		link.setAttribute('data-nswa-orig', href);
		link.setAttribute('href', buildUrl(agent(), href));
	}

	function track(a) {
		if (!cfg.track || !cfg.endpoint || !a) {
			return;
		}
		var body = JSON.stringify({ id: a.id, page: window.location.pathname });
		try {
			if (navigator.sendBeacon) {
				navigator.sendBeacon(cfg.endpoint, new Blob([body], { type: 'application/json' }));
				return;
			}
			if (window.fetch) {
				window.fetch(cfg.endpoint, {
					method: 'POST',
					headers: { 'Content-Type': 'application/json' },
					body: body,
					keepalive: true
				});
			}
		} catch (e) {
			// A failed count must never get in the way of the chat opening.
		}
	}

	function mine(link) {
		return cfg.takeover || (link.classList && link.classList.contains('nswa-float'));
	}

	// Capture phase, so the href is already swapped by the time any other
	// plugin's own click handler reads it.
	document.addEventListener('click', function (e) {
		var target = e.target;
		var link = (target && target.closest) ? target.closest('a[href]') : null;
		if (!link || !mine(link)) {
			return;
		}
		if (!IS_WA.test(link.getAttribute('href') || '')) {
			return;
		}
		apply(link);
		track(agent());
	}, true);

	function init() {
		var links = cfg.takeover
			? document.querySelectorAll(SELECTOR)
			: document.querySelectorAll('.nswa-float');

		for (var i = 0; i < links.length; i++) {
			apply(links[i]);
		}
	}

	// Anything rendered after this point is caught by the click handler above.
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}

	// For checking what a given browser was given, from the console.
	cfg.current = agent;
})();
