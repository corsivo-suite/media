const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { JSDOM } = require('jsdom');

const html = execFileSync('php', [path.join(__dirname, 'media-settings.php'), '--fixture-html'], { encoding: 'utf8' });
const dom = new JSDOM(html, { url: 'https://example.test/wp-admin/upload.php?page=corsivo-media#responsive', runScripts: 'outside-only' });
const { window } = dom;
const { document } = window;
window.eval(fs.readFileSync(path.join(__dirname, '../assets/responsive-settings.js'), 'utf8'));
window.eval(fs.readFileSync(path.join(__dirname, '../assets/admin-workspace.js'), 'utf8'));
const rows = document.querySelector('[data-breakpoint-rows]');
const add = document.querySelector('[data-breakpoint-add]');
const form = document.querySelector('form');
const panel = document.querySelector('[data-corsivo-section="responsive"]');
const option = 'corsivo_focal_point_settings';
const fields = () => Array.from(rows.querySelectorAll('[name]'));
const ids = () => Array.from(rows.querySelectorAll('[data-breakpoint-id]')).map(input => input.value);
const addRow = () => { add.click(); return rows.lastElementChild; };
const fillRow = (row, label, width) => {
	row.querySelector('[data-breakpoint-label]').value = label;
	const input = row.querySelector('[data-breakpoint-width]');
	input.value = String(width);
	input.dispatchEvent(new window.Event('input', { bubbles: true }));
	return input;
};
assert.equal(rows.children.length, 2, 'The real settings renderer must expose the two initial breakpoint rows.');
assert.equal(panel.hidden, false, 'The responsive settings deep link must open its panel.');
assert.deepEqual(ids(), ['mobile', 'tablet'], 'Initial stable IDs changed in the rendered form.');
const firstRow = rows.firstElementChild;
const firstId = ids()[0];
fillRow(firstRow, 'Telefono', 640);
assert.equal(ids()[0], firstId, 'Changing a label or width must preserve the image assignment key.');

const added = addRow();
const addedId = added.querySelector('[data-breakpoint-id]').value;
assert.match(addedId, /^[a-z][a-z0-9_-]{0,63}$/, 'New IDs must satisfy the backend meta key contract.');
assert.equal(new Set(ids()).size, ids().length, 'New rows must have unique stable IDs.');
assert.equal(document.activeElement, added.querySelector('[data-breakpoint-label]'), 'Adding a row must focus its label.');
const duplicate = fillRow(added, 'Laptop', 640);
assert.equal(duplicate.validity.customError, true, 'Duplicated widths must prevent form submission.');
assert.equal(firstRow.querySelector('[data-breakpoint-width]').validity.customError, true, 'Both conflicting widths must identify the error.');
fillRow(added, 'Laptop', 1279);
assert.equal(duplicate.validity.valid, true, 'A corrected width must clear its old custom error.');
assert.equal(firstRow.querySelector('[data-breakpoint-width]').validity.customError, false, 'The other row must also clear its old duplicate error.');

const fieldNames = fields().map(input => input.name);
assert.equal(new Set(fieldNames).size, fieldNames.length, 'Added rows must submit independent field names.');
const submitted = new window.FormData(form);
assert.equal(submitted.get(option + '[responsive_breakpoints][2][id]'), addedId, 'FormData must include the new stable ID.');
assert.equal(submitted.get(option + '[responsive_breakpoints][2][max_width]'), '1279', 'FormData must include the configured width.');
assert.equal(submitted.get(option + '[responsive_breakpoints][2][label]'), 'Laptop', 'FormData must include the configured label.');

const labelNode = added.querySelector('[data-breakpoint-label]');
document.querySelector('[href="#optimization"]').click();
assert.equal(panel.hidden, true);
assert.equal(labelNode.value, 'Laptop', 'Workspace navigation must preserve unsaved breakpoint values.');
assert.equal(new window.FormData(form).get(labelNode.name), 'Laptop', 'Hidden panels must still submit breakpoint values.');
document.querySelector('[href="#responsive"]').click();
assert.equal(added.querySelector('[data-breakpoint-label]'), labelNode, 'Navigation must preserve the row node.');

added.querySelector('[data-breakpoint-remove]').click();
assert.equal(rows.children.length, 2, 'Removing a row must remove its form controls.');
assert.equal(new window.FormData(form).has(option + '[responsive_breakpoints][2][id]'), false, 'Removed rows must not remain in FormData.');
const replacement = addRow();
fillRow(replacement, 'Laptop nuovo', 1279);
assert.notEqual(replacement.querySelector('[data-breakpoint-id]').value, addedId, 'A new row must not accidentally inherit the removed row image.');
assert.match(replacement.querySelector('[data-breakpoint-id]').name, /\[3\]\[id\]$/, 'Removing a row must not cause later input name collisions.');
while (rows.children.length < 12) {
	const index = rows.children.length;
	fillRow(addRow(), 'Fascia ' + index, 1500 + index * 100);
}
assert.equal(add.disabled, true, 'The maximum breakpoint count must disable the add button.');
add.click();
assert.equal(rows.children.length, 12, 'The UI must not create more breakpoints than the backend accepts.');
rows.lastElementChild.querySelector('[data-breakpoint-remove]').click();
assert.equal(add.disabled, false, 'Removing a row must make room for a new breakpoint.');
assert.equal(new Set(ids()).size, ids().length, 'All configured rows must retain unique stable IDs.');
assert.equal(new Set(fields().map(input => input.name)).size, fields().length, 'All configured rows must retain unique input names.');

const dirty = new window.Event('beforeunload', { cancelable: true });
window.dispatchEvent(dirty);
assert.equal(dirty.defaultPrevented, true, 'Unsaved breakpoint changes must activate the workspace leave protection.');
Array.from(rows.querySelectorAll('[data-breakpoint-remove]')).forEach(button => button.click());
assert.equal(rows.children.length, 0);
const empty = new window.FormData(form);
assert.equal(empty.get(option + '[responsive_breakpoints]'), '', 'Removing all rows must submit an explicit empty breakpoint configuration.');
assert.equal(Array.from(empty.keys()).some(name => name.startsWith(option + '[responsive_breakpoints][')), false, 'Removing all rows must remove every nested breakpoint field.');

dom.window.close();
console.log('Responsive breakpoint settings: all assertions passed.');
