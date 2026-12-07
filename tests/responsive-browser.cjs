'use strict';

const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('playwright');

(async function () {
	const fixtures = JSON.parse(execFileSync(process.env.PHP_BINARY || 'php', [path.join(__dirname, 'responsive-images.php'), '--fixture-json'], { encoding: 'utf8' }));
	const launchOptions = { headless: true };
	if (process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE) launchOptions.executablePath = process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE;
	else if (!fs.existsSync(chromium.executablePath())) launchOptions.channel = 'chrome';
	const browser = await chromium.launch(launchOptions);
	let assertions = 0;
	try {
		const page = await browser.newPage({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 1 });
		await page.route('https://example.test/**', route => route.fulfill({
			status: 200,
			contentType: 'image/svg+xml',
			body: '<svg xmlns="http://www.w3.org/2000/svg" width="800" height="600"><rect width="800" height="600" fill="tomato"/></svg>',
		}));
		const expectId = function (name, width) {
			if (name === 'both' || name === 'no-native') return width <= 767 ? 11 : width <= 1023 ? 22 : name === 'no-native' ? 22 : 33;
			if (name === 'tablet-only') return width <= 1023 ? 22 : 33;
			if (name === 'mobile-only') return width <= 767 ? 11 : 33;
			return 33;
		};
		for (const [name, html] of Object.entries(fixtures)) {
			await page.setContent('<!doctype html><html><head><meta name="viewport" content="width=device-width, initial-scale=1"><style>img{max-width:100%;height:auto}</style></head><body>' + html + '</body></html>');
			for (const width of [1440, 1024, 1023, 768, 767, 390, 820, 1440, 390]) {
				await page.setViewportSize({ width, height: 900 });
				const id = expectId(name, width);
				await page.waitForFunction(expected => {
					const image = document.querySelector('img');
					return image.complete && image.naturalWidth > 0 && new RegExp('/' + expected + '(?:-400)?\\.jpg$').test(image.currentSrc);
				}, id);
				const current = await page.locator('img').evaluate(image => image.currentSrc);
				assert.match(current, new RegExp('/' + id + '(?:-400)?\\.jpg$'), name + ' at viewport ' + width);
				assertions++;
			}
		}
		console.log('Responsive browser viewport and fallback: ' + assertions + ' assertions passed.');
	} finally {
		await browser.close();
	}
})().catch(error => { console.error(error); process.exitCode = 1; });
