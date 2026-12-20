import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { chromium } from 'playwright-core';

// Render synthetic Laravel responses in the built application. No external requests.
const samples = JSON.parse(readFileSync(0, 'utf8'));
const entry = JSON.parse(readFileSync('public/build/manifest.json', 'utf8'))['resources/js/app.tsx'];
const browser = await chromium.launch({ executablePath: process.env.QA_CHROMIUM_PATH });
try {
    for (const locale of ['ar', 'en']) {
        const page = await browser.newPage({ viewport: { width: locale === 'ar' ? 390 : 1366, height: 900 } });
        page.setDefaultTimeout(6000);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        const labels = JSON.parse(readFileSync(`lang/${locale}/messages.json`, 'utf8')).statement;
        await page.route('**/*', async route => {
            const url = new URL(route.request().url());
            if (url.origin !== 'https://lab.test') return route.abort();
            if (/^\/build\/assets\/[\w.-]+$/.test(url.pathname)) return route.fulfill({ path: 'public' + url.pathname });
            if (url.pathname !== '/billing/accounts/statement') return route.fulfill({ json: {} });
            const props = { ...samples[url.searchParams.get('sample')], locale };
            const initial = JSON.stringify({ component: 'Billing/Accounts/Statement', url: url.pathname, props, version: 'lab' })
                .replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll("'", '&#39;');
            return route.fulfill({ contentType: 'text/html', body: `<!doctype html><html><head>
                ${entry.css.map(file => `<link rel="stylesheet" href="/build/${file}">`).join('')}
                <script type="module" src="/build/${entry.file}"></script></head>
                <body><div id="app" data-page='${initial}'></div></body></html>` });
        });
        for (const sample of ['day', 'unknown']) {
            await page.goto('https://lab.test/billing/accounts/statement?sample=' + sample);
            await page.getByRole('heading', { name: new RegExp(labels.title) }).first().waitFor();
            assert.equal(await page.locator('html').getAttribute('dir'), locale === 'ar' ? 'rtl' : 'ltr');
            const content = await page.locator('body').innerText();
            assert.ok(content.includes(labels.basis) && content.includes('America/New_York'));
            if (sample === 'day') {
                for (const money of ['10.000000 GBP', '-1.200000 GBP', '-0.500000 GBP', '9.800000 GBP', '3.000000 GBP', '6.800000 GBP']) {
                    const cell = page.getByText(money, { exact: true }).first();
                    await cell.waitFor();
                    assert.equal(await cell.evaluate(element => getComputedStyle(element).direction), 'ltr');
                }
                assert.equal(await page.locator('tbody tr').count(), 6);
                assert.ok(content.includes(labels.release) && content.includes(labels.reversal));
            } else {
                assert.ok(content.includes(labels.missing_ledger));
                assert.ok(!content.includes('9.800000 GBP'));
            }
            assert.deepEqual(errors, []);
            console.log(locale, sample, 'passed');
        }
        await page.close();
    }
} finally {
    await browser.close();
}
