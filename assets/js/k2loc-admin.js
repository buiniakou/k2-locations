/* K2 Locations admin: in-page reordering, adding rows, copy buttons. Works without it too. */
(function () {
	'use strict';
	var t = window.k2locAdmin || {};
	var form = document.querySelector('.k2loc-form');
	if (!form) { return; }
	var list = form.querySelector('[data-k2loc-rows]');
	var live = form.querySelector('[data-k2loc-live]');
	var dirtyNote = form.querySelector('[data-k2loc-dirty]');
	var dirty = false;
	var counter = 0;

	function fmt(str) {
		var args = arguments;
		var next = 1;
		return String(str || '').replace(/%(?:(\d)\$)?[sd]/g, function (m, i) {
			var v = args[i ? +i : next++];
			return v !== undefined ? v : m;
		});
	}
	function announce(msg) {
		live.textContent = '';
		window.setTimeout(function () { live.textContent = msg; }, 50);
	}
	function rows() { return Array.prototype.slice.call(list.querySelectorAll('[data-k2loc-row]')); }
	function nameOf(row) {
		var v = row.querySelector('[data-k2loc-name-input]').value.trim();
		return v || t.untitled;
	}
	function markDirty() {
		dirty = true;
		dirtyNote.hidden = false;
	}

	function refresh() {
		var all = rows();
		var shown = 0;
		all.forEach(function (row, i) {
			var name = nameOf(row);
			var enabled = row.querySelector('[data-k2loc-enabled]').checked;
			var del = row.querySelector('[data-k2loc-delete]').checked;
			var named = row.querySelector('[data-k2loc-name-input]').value.trim() !== '';
			row.querySelector('[data-k2loc-pos]').textContent = fmt(t.position, i + 1, all.length);
			row.querySelector('[data-k2loc-name]').textContent = name;
			row.querySelector('[data-k2loc-status]').textContent = del ? t.deleting : (enabled && named ? fmt(t.shownAs, ++shown) : t.hidden);
			row.classList.toggle('is-deleting', del);
			var up = row.querySelector('[data-k2loc-move="up"]');
			var down = row.querySelector('[data-k2loc-move="down"]');
			up.setAttribute('aria-label', fmt(t.moveUp, name));
			down.setAttribute('aria-label', fmt(t.moveDown, name));
			up.setAttribute('aria-disabled', i === 0 ? 'true' : 'false');
			down.setAttribute('aria-disabled', i === all.length - 1 ? 'true' : 'false');
		});
		var empty = list.querySelector('[data-k2loc-empty]');
		if (empty) { empty.hidden = all.length > 0; }
	}

	list.addEventListener('click', function (e) {
		var btn = e.target.closest('[data-k2loc-move]');
		if (!btn) { return; }
		e.preventDefault();
		var row = btn.closest('[data-k2loc-row]');
		var dir = btn.getAttribute('data-k2loc-move');
		var sib = dir === 'up' ? row.previousElementSibling : row.nextElementSibling;
		while (sib && !sib.hasAttribute('data-k2loc-row')) {
			sib = dir === 'up' ? sib.previousElementSibling : sib.nextElementSibling;
		}
		var name = nameOf(row);
		if (!sib) {
			announce(fmt(dir === 'up' ? t.first : t.last, name));
			return;
		}
		if (dir === 'up') { list.insertBefore(row, sib); } else { list.insertBefore(sib, row); }
		btn.focus();
		markDirty();
		refresh();
		var all = rows();
		announce(fmt(t.moved, name, all.indexOf(row) + 1, all.length));
	});

	form.addEventListener('input', function (e) {
		markDirty();
		if (e.target.matches('[data-k2loc-name-input]')) { refresh(); }
	});
	form.addEventListener('change', function (e) {
		markDirty();
		if (e.target.matches('[data-k2loc-enabled], [data-k2loc-delete]')) { refresh(); }
	});
	form.addEventListener('submit', function () { dirty = false; });
	window.addEventListener('beforeunload', function (e) {
		if (dirty) {
			e.preventDefault();
			e.returnValue = t.unsaved;
		}
	});

	// Replace the no-JS "Add a location" box with an Add button, unless it already holds input.
	var nojs = form.querySelector('[data-k2loc-nojs]');
	var addWrap = form.querySelector('.k2loc-add-js');
	var tpl = document.getElementById('k2loc-row-template');
	if (nojs && tpl && 'content' in tpl) {
		var pending = nojs.querySelector('[data-k2loc-row]');
		var hasInput = pending && Array.prototype.some.call(pending.querySelectorAll('input[type="text"],input[type="tel"],input[type="url"]'), function (i) { return i.value.trim() !== ''; });
		if (!hasInput) { nojs.parentNode.removeChild(nojs); }
		addWrap.hidden = false;
		addWrap.querySelector('[data-k2loc-add]').addEventListener('click', function () {
			var key = 'new' + Date.now().toString(36) + (++counter);
			var html = tpl.innerHTML.replace(/__KEY__/g, key);
			var holder = document.createElement('div');
			holder.innerHTML = html;
			var row = holder.firstElementChild;
			list.appendChild(row);
			markDirty();
			refresh();
			row.querySelector('[data-k2loc-name-input]').focus();
			announce(t.added);
		});
	}

	// Accent colour: sync the native picker with the text field.
	var swatch = form.querySelector('.k2loc-color-swatch');
	var text = form.querySelector('.k2loc-color-text');
	if (swatch && text) {
		swatch.hidden = false;
		swatch.addEventListener('input', function () { text.value = swatch.value.toUpperCase(); markDirty(); });
		text.addEventListener('input', function () {
			if (/^#[0-9a-f]{6}$/i.test(text.value.trim())) { swatch.value = text.value.trim(); }
		});
	}

	// Copy buttons for shortcode examples.
	Array.prototype.forEach.call(document.querySelectorAll('[data-k2loc-copy]'), function (btn) {
		var input = document.getElementById(btn.getAttribute('data-k2loc-copy'));
		if (!input) { return; }
		btn.hidden = false;
		var label = btn.textContent;
		btn.addEventListener('click', function () {
			var done = function () {
				btn.textContent = t.copied;
				window.setTimeout(function () { btn.textContent = label; }, 1500);
			};
			if (navigator.clipboard && window.isSecureContext) {
				navigator.clipboard.writeText(input.value).then(done, function () { input.select(); });
			} else {
				input.select();
				try { document.execCommand('copy'); done(); } catch (e) { /* Selected for manual copy. */ }
			}
		});
	});

	refresh();
	dirty = false;
	dirtyNote.hidden = true;
}());
