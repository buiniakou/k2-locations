/*!
 * K2 Locations map enhancement. Cards and contact details are rendered by the server;
 * this only adds the Leaflet map. Every instance is independent (no global IDs).
 */
(function () {
	'use strict';

	var reduceMotion = !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);

	function fmt(str) {
		var args = arguments;
		var next = 1;
		return String(str).replace(/%(?:(\d)\$)?[sd]/g, function (m, i) {
			var v = args[i ? +i : next++];
			return v !== undefined ? v : m;
		});
	}

	function el(tag, cls, text) {
		var node = document.createElement(tag);
		if (cls) { node.className = cls; }
		if (text !== undefined && text !== null) { node.textContent = String(text); }
		return node;
	}

	// Returns the URL only if its protocol is in the allow list.
	function safeHref(url, protocols) {
		if (!url) { return ''; }
		try {
			var u = new URL(url, window.location.href);
			return protocols.indexOf(u.protocol) > -1 ? u.href : '';
		} catch (e) {
			return '';
		}
	}

	function popupContent(loc, i18n) {
		var box = el('div', 'k2loc-popup');
		box.appendChild(el('strong', 'k2loc-popup__name', loc.name));
		if (loc.street) { box.appendChild(el('span', 'k2loc-popup__line', loc.street)); }
		if (loc.city) { box.appendChild(el('span', 'k2loc-popup__line', loc.city)); }
		var links = el('span', 'k2loc-popup__links');
		var tel = safeHref(loc.tel, ['tel:']);
		if (tel && loc.phone) {
			var t = el('a', 'k2loc-popup__tel', loc.phone);
			t.href = tel;
			links.appendChild(t);
		}
		var profile = safeHref(loc.profile, ['https:', 'http:']);
		if (profile) {
			var a = el('a', 'k2loc-popup__gmaps', i18n.gmaps + ' ');
			a.href = profile;
			a.target = '_blank';
			a.rel = 'noopener';
			var arrow = el('span', null, '↗');
			arrow.setAttribute('aria-hidden', 'true');
			a.appendChild(arrow);
			a.appendChild(el('span', 'k2loc-sr', ' ' + i18n.newTab));
			links.appendChild(a);
		}
		if (links.childNodes.length) { box.appendChild(links); }
		return box;
	}

	function pinIcon(L, n, dx) {
		var span = el('span');
		span.appendChild(el('b', null, n));
		return L.divIcon({
			className: 'k2loc-pin',
			html: span,
			iconSize: [36, 36],
			iconAnchor: [18 - dx, 43],
			popupAnchor: [dx, -39]
		});
	}

	function Instance(root) {
		this.root = root;
		this.mapEl = root.querySelector('.k2loc__map');
		this.map = null;
		this.markers = {};
		this.cards = {};
		this.order = [];
		this.near = false;
		this.interacted = false;
		this.fitting = false;
		this.active = 0;
	}

	Instance.prototype.setup = function () {
		var self = this;
		var cfgEl = this.root.querySelector('.k2loc__config');
		if (!window.L || !cfgEl || !this.mapEl) { return false; }
		try {
			this.cfg = JSON.parse(cfgEl.textContent);
		} catch (e) {
			return false;
		}
		this.locs = {};
		(this.cfg.locations || []).forEach(function (loc) {
			self.locs[loc.n] = loc;
			if (typeof loc.lat === 'number' && typeof loc.lng === 'number') { self.order.push(loc.n); }
		});
		if (!this.order.length) { return false; }

		this.root.classList.remove('k2loc--static');
		this.root.classList.add('k2loc--live');

		// Upgrade the decorative numbers into buttons that show the pin.
		Array.prototype.forEach.call(this.root.querySelectorAll('.k2loc-card'), function (card) {
			var n = parseInt(card.getAttribute('data-k2loc-n'), 10);
			self.cards[n] = card;
			var loc = self.locs[n];
			var num = card.querySelector('.k2loc-card__num');
			if (!loc || self.order.indexOf(n) < 0 || !num || num.tagName === 'BUTTON') { return; }
			var btn = el('button', 'k2loc-card__num', n);
			btn.type = 'button';
			btn.setAttribute('aria-label', fmt(self.cfg.i18n.show, n, loc.name));
			btn.addEventListener('click', function () { self.showPin(n); });
			num.parentNode.replaceChild(btn, num);
		});

		if ('ResizeObserver' in window) {
			new ResizeObserver(function () { self.onResize(); }).observe(this.mapEl);
		}
		if ('IntersectionObserver' in window) {
			var io = new IntersectionObserver(function (entries) {
				self.near = entries[entries.length - 1].isIntersecting;
				if (self.near) { self.init(); }
				if (self.map) { io.disconnect(); }
			}, { rootMargin: '300px 0px' });
			io.observe(this.mapEl);
		} else {
			this.near = true;
			this.init();
		}
		return true;
	};

	Instance.prototype.visible = function () {
		return this.mapEl.offsetWidth > 0 && this.mapEl.offsetHeight > 0;
	};

	Instance.prototype.init = function () {
		if (this.map || !this.visible()) { return; }
		var self = this;
		var L = window.L;
		var tiles = this.cfg.tiles || {};
		var map = L.map(this.mapEl, {
			scrollWheelZoom: false,
			zoomControl: false,
			zoomSnap: 0.25,
			minZoom: 3,
			zoomAnimation: !reduceMotion,
			fadeAnimation: !reduceMotion,
			markerZoomAnimation: !reduceMotion
		});
		this.map = map;
		map.attributionControl.setPrefix('<a href="https://leafletjs.com">Leaflet</a>');
		L.control.zoom({ position: 'bottomright' }).addTo(map);
		var opts = {};
		Object.keys(tiles.options || {}).forEach(function (k) { opts[k] = tiles.options[k]; });
		opts.attribution = tiles.attribution || '';
		L.tileLayer(tiles.url, opts).addTo(map);

		this.order.forEach(function (n) {
			var loc = self.locs[n];
			var marker = L.marker([loc.lat, loc.lng], {
				icon: pinIcon(L, n, 0),
				title: loc.name,
				riseOnHover: true,
				keyboard: true
			}).addTo(map);
			marker._k2dx = 0;
			marker.bindPopup(popupContent(loc, self.cfg.i18n), { maxWidth: 240, autoPanPadding: [24, 24] });
			marker.on('click popupopen', function () { self.activate(n); });
			marker.on('popupclose', function () { if (self.active === n) { self.activate(0); } });
			self.markers[n] = marker;
		});

		// Once the visitor pans, zooms or opens a popup we stop refitting on resize.
		map.on('dragstart popupopen', function () { self.interacted = true; });
		map.on('zoomstart', function () { if (!self.fitting) { self.interacted = true; } });
		map.on('zoomend', function () { self.spread(); });

		this.fit();

		// Markers exist in the DOM only once the map has a view.
		this.order.forEach(function (n) {
			var node = self.markers[n].getElement();
			if (node) { node.setAttribute('aria-label', fmt(self.cfg.i18n.pin, n, self.locs[n].name)); }
		});

		// Escape closes the open popup from a focused pin or popup link, returning focus to the pin.
		this.mapEl.addEventListener('keydown', function (e) {
			if ((e.key === 'Escape' || e.key === 'Esc') && self.active && self.markers[self.active] && self.markers[self.active].isPopupOpen()) {
				var marker = self.markers[self.active];
				marker.closePopup();
				var node = marker.getElement();
				if (node) { node.focus({ preventScroll: true }); }
				e.preventDefault();
			}
		});
	};

	Instance.prototype.fit = function () {
		var self = this;
		var pts = this.order.map(function (n) { return [self.locs[n].lat, self.locs[n].lng]; });
		this.fitting = true;
		if (pts.length === 1) {
			this.map.setView(pts[0], 14, { animate: false });
		} else {
			this.map.fitBounds(pts, { paddingTopLeft: [40, 60], paddingBottomRight: [48, 28], maxZoom: 15, animate: false });
		}
		this.fitting = false;
		this.spread();
	};

	// Nudge pins sideways when they would overlap at the current zoom (small widths, shared addresses).
	Instance.prototype.spread = function () {
		var self = this;
		var placed = [];
		this.order.forEach(function (n) {
			var m = self.markers[n];
			var p = self.map.latLngToLayerPoint(m.getLatLng());
			var dx = 0;
			for (var i = 0; i < 8; i++) {
				var clash = placed.some(function (q) {
					return Math.abs(q.x - (p.x + dx)) < 32 && Math.abs(q.y - p.y) < 36;
				});
				if (!clash) { break; }
				dx = (i % 2 === 0 ? 1 : -1) * 34 * (Math.floor(i / 2) + 1);
			}
			placed.push({ x: p.x + dx, y: p.y });
			if (m._k2dx !== dx) {
				m._k2dx = dx;
				m.setIcon(pinIcon(window.L, n, dx)); // DivIcon reuses the element, so focus and aria-label survive.
			}
		});
	};

	Instance.prototype.onResize = function () {
		if (!this.map) {
			if (this.near) { this.init(); }
			return;
		}
		if (!this.visible()) { return; }
		this.map.invalidateSize({ pan: false });
		if (!this.interacted) { this.fit(); }
	};

	Instance.prototype.activate = function (n) {
		this.active = n;
		var self = this;
		Object.keys(this.cards).forEach(function (k) {
			self.cards[k].classList.toggle('is-active', +k === n);
		});
		Object.keys(this.markers).forEach(function (k) {
			var node = self.markers[k].getElement();
			if (node) { node.classList.toggle('is-active', +k === n); }
		});
	};

	Instance.prototype.showPin = function (n) {
		var rect = this.mapEl.getBoundingClientRect();
		var offscreen = rect.bottom < 0 || rect.top > (window.innerHeight || document.documentElement.clientHeight);
		if (offscreen) {
			this.mapEl.scrollIntoView({ block: 'center', behavior: reduceMotion ? 'auto' : 'smooth' });
		}
		this.near = true;
		this.init();
		var marker = this.markers[n];
		if (!marker) { return; }
		var ll = marker.getLatLng();
		if (!this.map.getBounds().pad(-0.15).contains(ll)) {
			this.map.panTo(ll, { animate: !reduceMotion }); // Keeps the current zoom.
		}
		marker.openPopup();
		var node = marker.getElement();
		if (node) {
			try { node.focus({ preventScroll: true }); } catch (e) { node.focus(); }
		}
	};

	function scan(scope) {
		if (!window.L) { return; }
		var roots = (scope || document).querySelectorAll('[data-k2loc-map]');
		Array.prototype.forEach.call(roots, function (root) {
			if (root.k2loc) { return; }
			root.k2loc = new Instance(root);
			root.k2loc.setup();
		});
	}

	function start() {
		scan();
		// Builders (e.g. UX Builder previews) may insert shortcode output later.
		if ('MutationObserver' in window && document.body) {
			var queued = false;
			new MutationObserver(function () {
				if (queued) { return; }
				queued = true;
				window.requestAnimationFrame(function () {
					queued = false;
					if (document.querySelector('[data-k2loc-map].k2loc--static')) { scan(); }
				});
			}).observe(document.body, { childList: true, subtree: true });
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
}());
