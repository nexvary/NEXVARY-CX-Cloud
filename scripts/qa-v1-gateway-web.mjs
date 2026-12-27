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

const routes = [
    '/dashboard', '/admin', '/admin/call-freeze',
    '/pbx/extensions', '/pbx/queues', '/pbx/dids', '/pbx/inbound-routes', '/pbx/outbound-routes',
    '/pbx/ivr', '/pbx/ring-groups', '/pbx/agents', '/pbx/voicemail', '/pbx/sip-profiles',
    '/pbx/dialplan-rules', '/pbx/flows', '/pbx/business-hours', '/pbx/moh', '/pbx/blacklist', '/pbx/blacklist/create',
    '/call-center/live', '/call-center/records', '/call-center/recordings',
    '/billing/accounts', '/billing/rates', '/billing/reports',
    '/settings/organization', '/settings/users', '/settings/security', '/settings/integrations',
    '/crm/contacts', '/crm/tickets', '/sms', '/info/help',
];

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

async function checkButtonContrast(button) {
    const ratio = await button.evaluate(element => {
        const style = getComputedStyle(element);
        const luminance = color => {
            const components = color.match(/\d+/g).map(channel => {
                const normalized = Number(channel) / 255;
                return normalized <= 0.04045 ? normalized / 12.92 : ((normalized + 0.055) / 1.055) ** 2.4;
            });
            return components[0] * 0.2126 + components[1] * 0.7152 + components[2] * 0.0722;
        };
        const samples = [luminance(style.color), luminance(style.backgroundColor)];
        return (Math.max(...samples) + 0.05) / (Math.min(...samples) + 0.05);
    });
    assert.ok(ratio >= 4.5, `Dialog button contrast ${ratio.toFixed(2)} must be at least 4.5:1.`);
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
        const observed = locale === 'en' ? 1 : 0;
        for (const [label, value] of [
            [`● ${strings.dashboard.active_calls}`, copy.available],
            [strings.dashboard.today_calls, observed],
            [`● ${strings.dashboard.unread_sms}`, observed],
            [`● ${strings.dashboard.open_tickets}`, observed],
        ]) {
            await page.getByText(`${label} ${value}`, { exact: true }).waitFor();
        }
        const live = strings.live_calls;
        const syntheticCalls = Array.from({ length: 14 }, (_, index) => ({
            uuid: `00000000-0000-4000-8000-${String(index + 1).padStart(12, '0')}`,
            cid_num: String(4100 + index),
            dest: String(4200 + index),
            caller_id_name: locale === 'ar' ? 'خدمةالمؤسسةالتجريبية'.repeat(3) : 'SyntheticTenantOperator'.repeat(3),
            b_uuid: `00000000-0000-4000-8001-${String(index + 1).padStart(12, '0')}`,
        }));
        let snapshotStatus = 503;
        let visibleCalls = syntheticCalls;
        await page.route('**/call-center/live/snapshot', async route => {
            await new Promise(resolve => setTimeout(resolve, 250));
            await route.fulfill({ status: snapshotStatus, json: { active_calls: visibleCalls } });
        });
        const switchRead = () => page.waitForResponse(response =>
            new URL(response.url()).pathname === '/call-center/live/snapshot');
        await page.goto('/call-center/live');
        const unavailable = page.getByRole('alert').filter({ hasText: live.read_failed });
        const refresh = page.locator('.nx-page-header button').filter({
            hasText: new RegExp(`^${[live.refresh, live.retry, live.refreshing].join('|')}$`),
        });
        async function refreshAs(status) {
            snapshotStatus = status;
            await page.waitForFunction(loading => !document.querySelector('.nx-page-header button')?.textContent?.includes(loading), live.refreshing);
            const response = switchRead();
            await refresh.click();
            await response;
        }
        await refreshAs(503);
        await unavailable.waitFor();
        assert.equal(await page.getByText(live.empty, { exact: true }).count(), 0);
        await refreshAs(200);
        await unavailable.waitFor({ state: 'hidden' });
        const triggers = page.getByRole('button', { name: strings.live_call_hangup, exact: true });
        await triggers.nth(13).waitFor();
        const first = triggers.first();
        for (const width of [320, 390, 1440]) {
            await page.setViewportSize({ width, height: 900 });
            await checkViewport(page);
        }
        await first.focus();
        await page.keyboard.press('Enter');
        const liveDialog = page.getByRole('dialog', { name: strings.live_call_hangup_confirm });
        await liveDialog.waitFor();
        const cancel = liveDialog.getByRole('button', { name: strings.common.cancel, exact: true });
        const confirmEnd = liveDialog.getByRole('button', { name: strings.live_call_hangup, exact: true });
        assert.match(await liveDialog.ariaSnapshot(), /dialog/);
        await page.waitForFunction(name => document.activeElement?.textContent?.trim() === name, strings.common.cancel);
        await checkButtonContrast(cancel);
        await checkButtonContrast(confirmEnd);
        await page.keyboard.press('Tab');
        await page.waitForFunction(name => document.activeElement?.textContent?.trim() === name, strings.live_call_hangup);
        await page.keyboard.press('Escape');
        await liveDialog.waitFor({ state: 'hidden' });
        await page.waitForFunction(name => document.activeElement?.getAttribute('title') === name, strings.live_call_hangup);
        const currentTheme = await page.locator('html').getAttribute('data-nx-theme');
        const nextTheme = currentTheme === 'day' ? 'night' : 'day';
        await page.getByRole('button', { name: strings.common[`switch_to_${nextTheme}`], exact: true }).click();
        await page.waitForFunction(theme => document.documentElement.dataset.nxTheme === theme, nextTheme);
        await first.click();
        await checkButtonContrast(cancel);
        await checkButtonContrast(confirmEnd);
        let attempt = 0;
        await page.route('**/call-center/live/00000000-0000-4000-8000-000000000001', async route => {
            assert.equal(route.request().method(), 'DELETE');
            if (++attempt === 1) await route.fulfill({ status: 503, json: { ok: false } });
            else {
                visibleCalls = syntheticCalls.slice(1);
                await route.fulfill({ status: 200, json: { ok: true } });
            }
        });
        assert.ok(await cancel.isVisible());
        await liveDialog.getByRole('button', { name: strings.live_call_hangup, exact: true }).click();
        await liveDialog.getByRole('alert').waitFor();
        await liveDialog.getByRole('button', { name: live.retry_end, exact: true }).click();
        await liveDialog.waitFor({ state: 'hidden' });
        assert.equal(attempt, 2);
        await page.getByText('4100', { exact: true }).waitFor({ state: 'detached' });
        visibleCalls = [];
        await refreshAs(200);
        await page.getByText(live.empty, { exact: true }).waitFor();

        await page.setViewportSize({ width: 1440, height: 900 });
        await page.keyboard.press('Control+k');
        await page.getByRole('searchbox', { name: strings.common.search_navigation }).fill(strings.nav.trunks);
        await page.locator('[data-tool-search] a[data-tool="/pbx/trunks"]').click();
        await page.waitForURL('**/pbx/trunks');
        assert.equal(await page.locator('nav [data-section="pbx"]').getAttribute('aria-current'), 'page');
        await page.keyboard.press('Control+k');
        assert.equal(await page.locator('[data-tool-search] a[data-tool="/pbx/trunks"]').getAttribute('aria-current'), 'page');
        await page.keyboard.press('Escape');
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
        for (const width of [390, 1440]) {
            await page.setViewportSize({ width, height: 900 });
            for (const path of routes) {
                assert.equal((await page.goto(path))?.status(), 200, path);
                assert.equal(new URL(page.url()).pathname, path);
                await page.getByRole('main').waitFor();
                await page.waitForFunction(direction => document.documentElement.dir === direction, copy.direction);
                await checkViewport(page);
            }
        }
        await page.setViewportSize({ width: 390, height: 900 });
        await page.goto('/pbx/agents');
        await page.getByRole('heading', { name: strings.agents_page.title }).waitFor();
        await checkViewport(page);
        await page.getByRole('link', { name: strings.agents_page.add }).click();
        await page.getByRole('heading', { name: strings.agents_page.new_title }).waitFor();
        await checkViewport(page);
        await page.getByLabel(strings.agents_page.name, { exact: true }).fill('Synthetic agent');
        await page.getByRole('button', { name: strings.agents_page.save }).click();
        await page.waitForURL('**/pbx/agents');
        const agentStatus = page.getByRole('combobox', {
            name: strings.agents_page.agent_status.replace('{{name}}', 'Synthetic agent'),
        });
        assert.equal(await agentStatus.inputValue(), 'available');
        await page.route('**/pbx/agents/*/set-status', route => route.fulfill({ status: 503 }), { times: 1 });
        await agentStatus.selectOption('on_break');
        await page.getByRole('alert').filter({ hasText: strings.agents_page.status_failed }).waitFor();
        assert.equal(await agentStatus.inputValue(), 'available', 'A failed change must keep the observed status.');
        const statusUpdated = page.waitForResponse(response => response.url().endsWith('/set-status') && response.ok());
        await agentStatus.selectOption('on_break');
        await statusUpdated;
        await page.reload();
        assert.equal(await agentStatus.inputValue(), 'on_break');
        await page.setViewportSize({ width: 1440, height: 900 });
        await checkViewport(page);
        const agentDeleteTrigger = page.getByRole('button', {
            name: strings.agents_page.delete_prompt.replace('{{name}}', 'Synthetic agent'),
        });
        const agentDialog = page.getByRole('dialog', { name: strings.agents_page.delete_title });
        let deleteRequests = 0;
        await page.route('**/pbx/agents/*', async route => {
            if (route.request().method() !== 'DELETE') return route.continue();
            deleteRequests++;
            if (deleteRequests === 1) return route.fulfill({ status: 503, json: { message: 'Synthetic delete failure' } });
            return route.continue();
        });
        for (const width of [390, 1440]) {
            await page.setViewportSize({ width, height: 900 });
            await agentDeleteTrigger.focus();
            await page.keyboard.press('Enter');
            await agentDialog.waitFor();
            await checkViewport(page);
            await page.keyboard.press('Escape');
            await agentDialog.waitFor({ state: 'hidden' });
            assert.ok(await agentDeleteTrigger.evaluate(el => el === document.activeElement));
        }
        assert.equal(deleteRequests, 0, 'Cancel must not submit a deletion.');
        await agentDeleteTrigger.click();
        await agentDialog.getByRole('button', { name: strings.agents_page.delete, exact: true }).click();
        await agentDialog.getByRole('alert').filter({ hasText: strings.agents_page.delete_failed }).waitFor();
        assert.equal(await agentStatus.inputValue(), 'on_break', 'A rejected deletion must preserve the agent.');
        const deletedAgent = page.waitForResponse(response => response.request().method() === 'DELETE' &&
            new URL(response.url()).pathname.startsWith('/pbx/agents/') && response.ok());
        await agentDialog.getByRole('button', { name: strings.agents_page.delete_retry }).click();
        await deletedAgent;
        await agentDialog.waitFor({ state: 'hidden' });
        await page.getByText(strings.agents_page.empty, { exact: true }).waitFor();
        await page.reload();
        await page.getByText(strings.agents_page.empty, { exact: true }).waitFor();
        assert.equal(deleteRequests, 2, 'A retry must make exactly one new request.');
        await page.goto('/pbx/device-provisions');
        const deviceCopy = strings.device_provision_list;
        for (const action of ['rotate', 'delete']) {
            const title = deviceCopy[action + '_title'];
            const opener = page.getByRole('button', { name: title, exact: true });
            const dialog = page.getByRole('dialog', { name: title });
            const method = action === 'rotate' ? 'POST' : 'DELETE';
            const actionRoute = action === 'rotate'
                ? '**/pbx/device-provisions/*/regenerate-token' : '**/pbx/device-provisions/*';
            let requests = 0;
            const routeAction = async route => {
                if (route.request().method() !== method) return route.continue();
                requests++;
                if (requests === 1) return route.fulfill({ status: 503, json: { message: 'Synthetic provisioning failure' } });
                return route.continue();
            };
            await page.route(actionRoute, routeAction);
            for (const width of [390, 1440]) {
                await page.setViewportSize({ width, height: 900 });
                await opener.focus();
                await page.keyboard.press('Enter');
                await dialog.waitFor();
                await checkViewport(page);
                await page.keyboard.press('Escape');
                await dialog.waitFor({ state: 'hidden' });
                assert.ok(await opener.evaluate(el => el === document.activeElement), 'Cancel must restore focus.');
            }
            assert.equal(requests, 0);
            await opener.click();
            await dialog.getByRole('button', { name: action === 'rotate' ? title : strings.common.delete, exact: true }).click();
            await dialog.getByRole('alert').filter({ hasText: deviceCopy.failed }).waitFor();
            const retried = page.waitForResponse(response => response.request().method() === method &&
                new URL(response.url()).pathname.startsWith('/pbx/device-provisions/') && response.ok());
            await dialog.getByRole('button', { name: deviceCopy.retry }).click();
            await retried;
            await dialog.waitFor({ state: 'hidden' });
            assert.equal(requests, 2);
            await page.unroute(actionRoute, routeAction);
            if (action === 'rotate') {
                await page.getByText(deviceCopy.one_time_url, { exact: true }).waitFor();
            } else {
                await page.getByText(deviceCopy.empty, { exact: true }).waitFor();
                await page.getByText(deviceCopy.one_time_url, { exact: true }).waitFor({ state: 'hidden' });
                await page.reload();
                await page.getByText(deviceCopy.empty, { exact: true }).waitFor();
            }
        }
        await page.goto('/call-center/recordings');
        const recording = strings.recordings;
        const deleteRecording = page.getByRole('button', { name: recording.delete, exact: true });
        const recordingDialog = page.getByRole('dialog', { name: recording.delete });
        let recordingRequests = 0;
        await page.route('**/call-center/recordings/*', async route => {
            if (route.request().method() !== 'DELETE') return route.continue();
            recordingRequests++;
            if (recordingRequests === 1) return route.fulfill({ status: 503, json: { message: 'Synthetic recording failure' } });
            return route.continue();
        });
        for (const width of [390, 1440]) {
            await page.setViewportSize({ width, height: 900 });
            await deleteRecording.focus();
            await page.keyboard.press('Enter');
            await recordingDialog.waitFor();
            await checkViewport(page);
            await page.keyboard.press('Escape');
            await recordingDialog.waitFor({ state: 'hidden' });
            assert.ok(await deleteRecording.evaluate(element => element === document.activeElement));
        }
        assert.equal(recordingRequests, 0);
        await deleteRecording.click();
        await recordingDialog.getByRole('button', { name: recording.delete, exact: true }).click();
        await recordingDialog.getByRole('alert').filter({ hasText: recording.delete_failed }).waitFor();
        assert.ok(await deleteRecording.isVisible());
        const queued = page.waitForResponse(response => response.request().method() === 'DELETE' &&
            new URL(response.url()).pathname.startsWith('/call-center/recordings/') && response.status() === 202);
        await recordingDialog.getByRole('button', { name: recording.retry_delete }).click();
        await queued;
        await recordingDialog.waitFor({ state: 'hidden' });
        await page.getByText(recording.empty, { exact: true }).waitFor();
        await page.getByRole('status').filter({ hasText: recording.pending.replace('{{count}}', '1') }).waitFor();
        assert.equal(recordingRequests, 2);

        console.log(`PASS ${locale}: ${copy.direction}, ${routes.length + 2} web routes at 390/1440 px, dashboard, gateway, agent, provisioning, recording and live-call workflows, navigation search, keyboard focus, modal contrast and synthetic failure recovery.`);
        await context.close();
    }
    const restricted = await browser.newPage({ baseURL: base.origin, viewport: { width: 1440, height: 900 } });
    await login(restricted, 'v1-operator');
    await restricted.keyboard.press("Control+k");
    await restricted.getByRole('searchbox', { name: 'Search navigation' }).fill(JSON.parse(readFileSync(new URL('../lang/en/messages.json', import.meta.url), 'utf8')).nav.trunks);
    await restricted.getByText('No matching pages.').waitFor();
    assert.equal(await restricted.locator('nav a[href="/pbx/trunks"], [data-tool-search] a[href="/pbx/trunks"]').count(), 0);
    assert.equal((await restricted.goto('/pbx/trunks'))?.status(), 403);
    console.log('PASS restricted operator: administrative page hidden in navigation and denied by the server.');
} finally {
    await browser.close();
}
