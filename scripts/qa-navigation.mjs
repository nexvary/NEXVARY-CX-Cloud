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
    const props = { locale, auth: { user: { id: 'fixture', name: 'Long account name for QA' }, systemOwner: owner,
        managePlatformAdministrators: owner, roles: [owner ? 'superadmin' : scope === 'reader' ? 'agent' : 'admin'],
        tenantAssigned: !owner && scope !== 'unassigned', tenantContext: scope !== 'unassigned' },
    pbxStatus: { connected: true, active_calls: 12 }, fusionPbx: scope === 'managed', managedGateways: scope === 'managed', browserRegistration: tenant };
    // Exercise both legacy CX storage and imported Design preferences.
    const stored = width === 390 && tenant ? JSON.stringify({ theme: theme === 'day' ? 'light' : 'dark' }) : theme;
    await page.addInitScript(value => localStorage.setItem('nx-theme', value), stored);
    let estimates = 0;
    const submissions = [];
    await page.route('**/*', async route => {
        const url = new URL(route.request().url());
        if (url.origin !== 'https://qa.test') return route.abort();
        const path = url.pathname;
        if (path === '/sms/preview') {
            estimates++;
            if (estimates === 1) return route.fulfill({ status: 503, json: {} });
            const preview = route.request().postDataJSON();
            if (preview.brand) {
                assert.equal(preview.to, '+442079460121');
                return route.fulfill({ json: { parts: 1, limit: 10, units: 5, encoding: 'Unicode',
                    usd_micros: 7500, permitted: true } });
            }
            assert.equal(preview.to, '+12025550112');
            return route.fulfill({ json: { parts: estimates === 2 ? 11 : 1, limit: 10, units: 5, encoding: 'Unicode',
                usd_micros: estimates === 3 ? null : 5000, permitted: estimates !== 3 } });
        }
        if (path === '/sms/new') {
            submissions.push(route.request().postDataJSON());
            return route.fulfill({ headers: { 'X-Inertia': 'true' }, json: {
                component: 'SMS/Index', url: '/sms', version: 'test',
                props: { ...props, errors: {}, conversations: { data: [], total: 0, current_page: 1, last_page: 1 },
                    telnyx_available: true, brand_available: true, senders: ['+12025550111'] },
            } });
        }
        if (path === '/info/help' || path === '/sms') {
            const sms = path === '/sms';
            const view = sms ? { ...props, conversations: { data: [], total: 0, current_page: 1, last_page: 1 },
                telnyx_available: true, brand_available: true, senders: ['+12025550111'] } : props;
            const data = JSON.stringify({ component: sms ? 'SMS/Index' : 'Info/Help', url: path, props: view, version: 'test' });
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
    const clock = page.locator('.nx-header-clock summary time');
    await clock.waitFor();
    const time = await clock.innerText();
    assert.match(time, /^[0-9٠-٩]{2}:[0-9٠-٩]{2}:[0-9٠-٩]{2}$/);
    assert.equal(await page.locator('.nx-prayer:visible').count(), 1);
    assert(await page.evaluate(async () => (await document.fonts.load('700 14px "CX Kufi"', 'الصلاة')).length > 0));
    if (tenant && width === 1440 && theme === 'day') {
        await page.waitForFunction(old => document.querySelector('.nx-header-time').innerText !== old, time);
        for (const w of [1440, 1366, 1280, 1536, 1024, 768, 390, 360, 320]) {
            await page.setViewportSize({ width: w, height: 960 });
            if (evidence) await page.screenshot({ path: evidence + '/top-' + locale + w + '.png', clip: { x: 0, y: 0, width: w, height: 155 } });
            assert(await page.locator('.nx-app-header').evaluate(el => el.scrollWidth <= el.clientWidth), 'Header overflow ' + w);
            assert(await page.locator('.nx-prayer:visible').evaluate(el => el.scrollWidth <= el.clientWidth && (innerWidth < 1280 || el.offsetHeight <= 56)), 'Verse overflow ' + w);
            await clock.click();
            const box = await page.locator('.nx-clock-options').boundingBox();
            assert(box && box.x >= 0 && box.x + box.width <= w, 'Clock menu outside viewport ' + w);
            await clock.click();
        }
    }
    await page.setViewportSize({ width, height: width < 768 ? 844 : 960 });
    const panel = page.locator('[data-tool-search]:visible,dialog[open]');
    const cards = panel.locator('a[data-tool]');
    const mobile = width < 768;
    if (mobile) await page.locator('button[aria-controls="app-navigation"]').click();
    assert.equal(await page.locator('html').getAttribute('dir'), locale === 'ar' ? 'rtl' : 'ltr');
    assert.equal(await page.locator('html').getAttribute('data-nx-theme'), theme);
    if (tenant) {
        assert.equal(await page.locator('a[data-section]').count(), 15);
        assert.equal(await page.locator('[data-section="pbx"]').getAttribute('href'),'/pbx/sip-center');
        assert.equal(await page.locator('dialog[open]').count(),0);
        await page.keyboard.press('Control+k');
        await panel.waitFor();
        assert.equal(await cards.count(),51);
        assert(await panel.evaluate(el => el.scrollWidth <= el.clientWidth));
        assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        await page.evaluate(() => document.fonts.ready);
        if (evidence) await page.screenshot({ path: evidence + '/' + [locale, theme, width].join('-') + '.jpg', quality: 82 });
        await panel.locator('button[aria-pressed]').first().click();
        await page.keyboard.press('Escape');
        await panel.waitFor({ state: 'hidden' });
        assert.equal(await page.locator('dialog[open]').count(),0);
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
    if (tenant && theme === 'day' && mobile) {
        await page.goto('https://qa.test/sms');
        await page.locator('button[aria-controls="sms-compose"]').click();
        const form = page.locator('#sms-compose');
        await form.locator('input[type=tel]').fill('+12025550112');
        await form.locator('textarea').fill('مرحبا');
        const submit = form.locator('button[type=submit]');
        const confirm = panel.locator('button.nx-btn-primary');
        for (let index = 0; index < 3; index++) {
            await submit.click();
            await panel.locator('[role=alert]').waitFor();
            assert(await confirm.isDisabled());
            await page.keyboard.press('Escape');
        }
        await submit.click();
        await panel.getByText('0.005000', { exact: false }).waitFor();
        assert((await panel.innerText()).includes('0.005000'));
        if (evidence) await page.screenshot({ path: evidence + '/sms-' + locale + '.jpg', quality: 82 });
        await panel.locator('button.nx-btn-secondary').click();
        await form.locator('input[type=tel]').fill('+442079460121');
        await form.getByRole('checkbox').check();
        await submit.click();
        await panel.getByText('0.007500', { exact: false }).waitFor();
        assert((await panel.innerText()).includes(locale === 'ar' ? 'أحادية الاتجاه' : 'one-way'));
        await page.keyboard.press('Escape');
        await form.getByRole('checkbox').uncheck();
        await form.locator('input[type=tel]').fill('+12025550112');
        assert.equal(submissions.length, 0);
        await submit.click();
        await panel.getByText('0.005000', { exact: false }).waitFor();
        const sent = page.waitForRequest('https://qa.test/sms/new');
        await confirm.click();
        await sent;
        await form.waitFor({ state: 'hidden' });
        assert.equal(submissions.length, 1);
        assert.equal(submissions[0].body, 'مرحبا');
        assert.equal(submissions[0].from, '+12025550111');
        assert.equal(submissions[0].confirmed_usd_micros, 5000);
        assert.equal(submissions[0].brand, false);
        assert.match(submissions[0].dispatch_id, /^[0-9a-f-]{36}$/);
        console.log('PASS SMS review', locale, 'unavailable, over limit, cancel, one intercepted submission');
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

// Include the mobile scan conversion in the existing Chromium job.
await import('./qa-mobile-fax.mjs');
