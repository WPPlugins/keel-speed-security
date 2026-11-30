/* Keel email log viewer: HTML / Raw tabs. */
document.querySelectorAll('[data-tab]').forEach(function (b) {
	b.addEventListener('click', function () {
		document.querySelectorAll('[data-tab]').forEach(function (x) { x.setAttribute('aria-selected', x === b ? 'true' : 'false'); });
		document.querySelectorAll('[data-panel]').forEach(function (p) { p.hidden = p.getAttribute('data-panel') !== b.getAttribute('data-tab'); });
	});
});
