(function () {
	'use strict';
	document.querySelectorAll('[data-corsivo-breakpoints]').forEach(function (container) {
		const rows = container.querySelector('[data-breakpoint-rows]');
		const template = container.querySelector('[data-breakpoint-template]');
		const add = container.querySelector('[data-breakpoint-add]');
		const limit = Number(container.dataset.breakpointLimit) || 12;
		let nextIndex = rows.children.length;
		const validate = function () {
			const widths = Array.from(rows.querySelectorAll('[data-breakpoint-width]'));
			widths.forEach(function (input) {
				const duplicate = input.value !== '' && widths.some(function (other) {
					return other !== input && Number(other.value) === Number(input.value);
				});
				input.setCustomValidity(duplicate ? container.dataset.duplicateMessage : '');
			});
			add.disabled = rows.children.length >= limit;
		};
		add.addEventListener('click', function () {
			if (rows.children.length >= limit) return;
			const fragment = template.content.cloneNode(true);
			fragment.querySelectorAll('[name], [id], [for]').forEach(function (element) {
				['name', 'id', 'for'].forEach(function (attribute) {
					if (element.hasAttribute(attribute)) element.setAttribute(attribute, element.getAttribute(attribute).replaceAll('__index__', String(nextIndex)));
				});
			});
			fragment.querySelector('[data-breakpoint-id]').value = 'bp-' + (window.crypto.randomUUID ? window.crypto.randomUUID() : Date.now().toString(36) + '-' + Math.random().toString(36).slice(2));
			const label = fragment.querySelector('[data-breakpoint-label]');
			rows.appendChild(fragment);
			nextIndex++;
			validate();
			label.focus();
		});
		rows.addEventListener('click', function (event) {
			const remove = event.target.closest('[data-breakpoint-remove]');
			if (!remove) return;
			remove.closest('[data-corsivo-breakpoint]').remove();
			validate();
			add.focus();
		});
		rows.addEventListener('input', validate);
		validate();
	});
})();
