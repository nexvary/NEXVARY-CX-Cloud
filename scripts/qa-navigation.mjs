import assert from 'node:assert/strict';
import { mkdirSync, readFileSync } from 'node:fs';
import { chromium } from 'playwright-core';

// Render the real production bundle with synthetic Inertia data and no upstream requests.
const manifest = JSON.parse(readFileSync('public/build/manifest.json', 'utf8'));
const script = manifest['resources/js/app.tsx'];
const css = manifest['resources/css/nexvary.css'].file;
const browser = await chromium.launch({ executablePath: process.env.QA_CHROMIUM_PATH });
const evidence = process.env.QA_SCREENSHOTS;
if (evidence) mkdirSync(evidence, { recursive: true });
const errors = [];
async function exercise(locale, theme, width, scope = 'tenant-admin') {
    const page = await browser.newPage({ viewport: { width, height: width < 768 ? 844 : 960 } });
    page.setDefaultTimeout(5500);
    page.on('pageerror', err => errors.push(err.message));
    const owner = scope === 'owner';
    const tenant = scope === 'tenant-admin';
    const props = { locale, auth: { user: { id: 'fixture', name: 'QA' }, systemOwner: owner,
        managePlatformAdministrators: owner, roles: [owner ? 'superadmin' : scope === 'reader' ? 'agent' : 'admin'],
        tenantAssigned: !owner && scope !== 'unassigned', tenantContext: scope !== 'unassigned' },
    fusionPbx: scope === 'managed', managedGateways: scope === 'managed', browserRegistration: tenant };
    await page.addInitScript(value => localStorage.setItem('nx-theme', value), theme);
    await page.route('**/*', async route => {
        const url = new URL(route.request().url());
        if (url.origin !== 'https://qa.test') return route.abort();
        const path = url.pathname;
        if (path === '/info/help') {
            const data = JSON.stringify({ component: 'Info/Help', url: path, props, version: 'test' });
            return route.fulfill({ contentType: 'text/html', body: `<!doctype html><html><head>
                <meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/build/${css}">
                <script type="module" src="/build/${script.file}"></script></head>
                <body><div id="app" data-page='${data}'></div></body></html>` });
        }
        if (path === '/settings/clock') return route.fulfill({ json: { timestampMs: Date.now(), timeZone: 'UTC' } });
        if (/^\/(build\/assets|images\/design)\/[a-zA-Z0-9_.-]+$/.test(path)) return route.fulfill({ path: 'public' + path });
        return route.abort();
    });
    await page.goto('https://qa.test/info/help');
    await page.locator('#app-main').waitFor();
    const panel = page.locator('dialog[open]');
    const cards = panel.locator('a[data-tool]');
    const mobile = width < 768;
    if (mobile) await page.locator('button[aria-controls="app-navigation"]').click();
    assert.equal(await page.locator('html').getAttribute('dir'), locale === 'ar' ? 'rtl' : 'ltr');
    assert.equal(await page.locator('html').getAttribute('data-nx-theme'), theme);
    if (tenant) {
        assert.equal(await page.locator('button[data-section]').count(), 14);
        await page.locator('[data-section="pbx"]').click();
        await panel.waitFor();
        assert.equal(await cards.count(), 14);
        assert(await panel.evaluate(el => el.scrollWidth <= el.clientWidth));
        assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        await page.evaluate(() => document.fonts.ready);
        if (evidence) await page.screenshot({ path: evidence + '/' + [locale, theme, width].join('-') + '.jpg', quality: 82 });
        await panel.locator('button[aria-pressed]').first().click();
        await page.keyboard.press('Escape');
        await panel.waitFor({ state: 'hidden' });
        assert.equal(await page.evaluate(() => document.activeElement.dataset.section), 'pbx');
        if (mobile) await page.locator('button[aria-controls="app-navigation"]').click();
    }
    await page.keyboard.press('Control+k');
    await panel.waitFor();
    const links = await cards.evaluateAll(nodes => nodes.map(node => node.getAttribute('href')));
    assert.equal(links.length, new Set(links).size);
    assert.equal(links.includes('/settings/operations'), owner);
    if (tenant) {
        assert.equal(links.length, 51);
        assert.equal(await panel.locator('button[aria-pressed="true"]').count(), 1);
        assert.equal(await panel.locator('a:not([data-tool])').count(), 2);
        await panel.locator('input').fill('zz-nothing');
        assert.equal(await cards.count(), 0);
        await panel.locator('input').fill('SIP');
        assert(await cards.count() > 0);
    } else {
        assert(!links.includes('/pbx/agents') && !links.includes('/pbx/fax/outbox'));
        if (owner) assert(links.includes('/settings/super-administrators') && !links.includes('/sms'));
        if (scope === 'reader') assert(!links.includes('/email'));
        if (scope === 'managed') assert(links.includes('/pbx/trunks') && !links.includes('/pbx/outbound-routes'));
        if (scope === 'unassigned') assert(!links.includes('/sms'));
    }
    await page.close();
    console.log('PASS', locale, theme, width, scope, links.length);
}
try {
    for (const locale of ['ar', 'en']) for (const theme of ['night', 'day']) {
        for (const width of [1440, 390]) await exercise(locale, theme, width);
    }
    for (const scope of ['owner', 'reader', 'managed', 'unassigned']) await exercise('en', 'day', 1440, scope);
    assert.deepEqual(errors, []);
} finally {
    await browser.close();
}
