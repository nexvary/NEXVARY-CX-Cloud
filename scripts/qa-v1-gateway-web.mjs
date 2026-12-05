import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { chromium } from 'playwright-core';

const base = new URL(process.env.QA_V1_URL ?? 'http://127.0.0.1:18884');
assert.ok(['127.0.0.1', 'localhost'].includes(base.hostname), 'Use a disposable loopback instance.');
const password = process.env.QA_V1_PASSWORD;
assert.ok(password, 'Provide the synthetic fixture password through the environment.');

const labels = {
    en: { direction: 'ltr', delete: 'Delete trunk', cancel: 'Cancel', retry: 'Retry deletion', available: 'Unavailable' },
    ar: { direction: 'rtl', delete: 'حذف خط SIP', cancel: 'إلغاء', retry: 'إعادة محاولة الحذف', available: 'غير متاح' },
};

const browser = await chromium.launch({ executablePath: process.env.QA_CHROMIUM_PATH ?? process.env.QA_CHROMIUM, args: ['--no-sandbox'] });

async function login(page, user) {
    await page.goto('/login');
    await page.locator('input[name=email]').fill(`${user}@example.test`);
    await page.locator('input[name=password]').fill(password);
    const posted = page.waitForResponse(response =>
        new URL(response.url()).pathname === '/login' && response.request().method() === 'POST');
    await page.locator('form button[type=submit]').click();
    assert.equal((await posted).status(), 302, 'Synthetic login should redirect after authentication.');
    await page.waitForURL('**/dashboard');
}

async function checkViewport(page) {
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 1);
    if (overflow) {
        const elements = await page.evaluate(() => [...document.querySelectorAll('body *')]
            .filter(element => element.getBoundingClientRect().right > innerWidth + 1)
            .slice(0, 12).map(element => [element.tagName, String(element.className).slice(0, 78), Math.round(element.getBoundingClientRect().right)]));
        assert.fail(`The document must fit ${page.viewportSize().width}px: ${JSON.stringify(elements)}`);
    }
}

try {
    for (const [locale, copy] of Object.entries(labels)) {
        const context = await browser.newContext({ baseURL: base.origin });
        const page = await context.newPage();

        await login(page, `v1-${locale}`);
        await page.getByTestId('dashboard-modules').waitFor();
        await page.waitForFunction(direction => document.documentElement.dir === direction, copy.direction);
        assert.ok(await page.getByText(copy.available, { exact: true }).first().isVisible());

        const strings = JSON.parse(readFileSync(new URL(`../lang/${locale}/messages.json`, import.meta.url), 'utf8'));
        await page.setViewportSize({ width: 1440, height: 900 });
        await page.getByRole('searchbox', { name: strings.common.search_navigation }).fill(strings.nav.trunks);
        await page.locator('nav').getByRole('link', { name: strings.nav.trunks, exact: true }).click();
        await page.waitForURL('**/pbx/trunks');
        assert.equal(await page.locator('nav a[href="/pbx/trunks"]').getAttribute('aria-current'), 'page');
        const details = page.getByRole('link', { name: 'Synthetic gateway', exact: true });
        await details.click();
        await page.getByRole('heading', { name: strings.trunk_list.statistics }).waitFor();
        await page.getByText(strings.trunk_list.no_charges, { exact: true }).waitFor();
        await page.getByText(strings.trunk_list.no_quality, { exact: true }).waitFor();
        for (const width of [390, 1440]) {
            await page.setViewportSize({ width, height: 900 });
            await checkViewport(page);
        }
        await page.getByRole('link', { name: strings.trunk_list.back }).click();
        await page.waitForURL('**/pbx/trunks');
        const trigger = page.getByRole('button', { name: copy.delete, exact: true });
        await trigger.waitFor();
        for (const width of [390, 1440]) {
            await page.setViewportSize({ width, height: 900 });
            await checkViewport(page);
        }

        await trigger.focus();
        await page.keyboard.press('Enter');
        const dialog = page.getByRole('dialog');
        await dialog.waitFor();
        assert.ok(await dialog.evaluate(el => el.contains(document.activeElement)));
        await page.keyboard.press('Escape');
        await dialog.waitFor({ state: 'hidden' });
        assert.ok(await trigger.evaluate(el => el === document.activeElement), 'Closing the dialog must restore focus.');

        await page.route(/\/pbx\/trunks\/[^/]+$/, async (route) => {
            if (route.request().method() === 'DELETE') {
                await route.fulfill({ status: 503, json: { message: 'Synthetic request failure' } });
            } else {
                await route.continue();
            }
        }, { times: 1 });

        await trigger.click();
        await dialog.getByRole('button', { name: copy.delete, exact: true }).click();
        await dialog.getByRole('alert').waitFor();
        assert.ok(await trigger.isVisible());
        await dialog.getByRole('button', { name: copy.retry, exact: true }).click();
        await dialog.waitFor({ state: 'hidden' });
        await trigger.waitFor({ state: 'detached' });
        await page.getByRole('status').filter({ hasText: locale === 'en' ? 'SIP gateway removed' : 'حذف' }).waitFor();
        for (const path of ['/dashboard', '/pbx/extensions', '/pbx/queues', '/call-center/live', '/billing/accounts']) {
            for (const width of [390, 1440]) {
                await page.setViewportSize({ width, height: 900 });
                assert.equal((await page.goto(path))?.status(), 200, path);
                await page.locator('main h1').first().waitFor();
                await checkViewport(page);
            }
        }
        console.log(`PASS ${locale}: ${copy.direction}, seven web routes at 390/1440 px, navigation search, keyboard cancel, synthetic 503 and successful retry.`);
        await context.close();
    }
    const restricted = await browser.newPage({ baseURL: base.origin, viewport: { width: 1440, height: 900 } });
    await login(restricted, 'v1-operator');
    await restricted.getByRole('searchbox', { name: 'Search navigation' }).fill(JSON.parse(readFileSync(new URL('../lang/en/messages.json', import.meta.url), 'utf8')).nav.trunks);
    await restricted.getByText('No matching pages.').waitFor();
    assert.equal(await restricted.locator('nav a[href="/pbx/trunks"]').count(), 0);
    assert.equal((await restricted.goto('/pbx/trunks'))?.status(), 403);
    console.log('PASS restricted operator: administrative page hidden in navigation and denied by the server.');
} finally {
    await browser.close();
}
