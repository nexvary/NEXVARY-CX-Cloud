import assert from 'node:assert/strict';
import { randomUUID } from 'node:crypto';
import { chromium } from 'playwright-core';

// The installation QA runner seeds v1-en and v1-ar as separate tenant admins.
const base = new URL(process.env.QA_V1_URL ?? 'http://127.0.0.1:18944');
assert.ok(['127.0.0.1', 'localhost'].includes(base.hostname), 'Use a disposable loopback instance.');
const loginPassword = process.env.QA_V1_PASSWORD;
assert.ok(loginPassword, 'Provide the synthetic login password through the environment.');
const sipPassword = process.env.QA_GATEWAY_SIP_VALUE ?? randomUUID();
const name = `QA SignalWire ${randomUUID().slice(0, 8)}`;
const listPath = '/pbx/trunks';
const createPath = `${listPath}/create`;
const tenantA = process.env.QA_GATEWAY_TENANT_A_EMAIL ?? 'v1-en@example.test';
const tenantB = process.env.QA_GATEWAY_TENANT_B_EMAIL ?? 'v1-ar@example.test';

const browser = await chromium.launch({ executablePath: process.env.QA_CHROMIUM_PATH, args: ['--no-sandbox'] });
const pageErrors = [];

async function login(email) {
    const context = await browser.newContext({ baseURL: base.origin, locale: 'en-US' });
    const page = await context.newPage();
    page.setDefaultTimeout(15000);
    page.on('pageerror', error => pageErrors.push(error.name));
    await page.goto('/login');
    await page.locator('input[name=email]').fill(email);
    await page.locator('input[name=password]').fill(loginPassword);
    await page.locator('form button[type=submit]').click();
    await page.waitForURL('**/dashboard');
    return page;
}

function assertNoCredential(body) {
    assert.ok(!body.includes(sipPassword), 'The SIP password must never appear in page responses.');
    assert.ok(!body.includes('"sip_secret"'), 'The stored secret field must not be serialized.');
}

async function submit(page, method, path, destination, button) {
    const posted = page.waitForResponse(response => new URL(response.url()).pathname === path
        && response.request().method() === method);
    const redirected = page.waitForResponse(response => new URL(response.url()).pathname === destination
        && response.request().method() === 'GET' && response.headers()['x-inertia']);
    await page.getByRole('button', { name: button, exact: true }).click();
    const response = await posted;
    assert.ok([302, 303].includes(response.status()), `Unexpected ${method} status ${response.status()}.`);
    assert.ok(await response.request().headerValue('x-xsrf-token'), 'The browser must send its CSRF header.');
    const body = await (await redirected).text();
    assertNoCredential(body);
    await page.waitForURL(`${base.origin}${destination}`);
    return { payload: response.request().postDataJSON(), props: JSON.parse(body).props };
}

try {
    const page = await login(tenantA);
    assert.equal((await page.goto(createPath)).status(), 200);
    await page.getByLabel('Choose a provider', { exact: true }).selectOption('signalwire');
    await page.getByLabel('Gateway name', { exact: true }).fill(name);
    await page.getByLabel('SIP username', { exact: true }).fill('qa-sip-user');
    const passwordField = page.locator('main input[type=password]');
    await passwordField.fill(sipPassword);

    const missing = await submit(page, 'POST', listPath, createPath, 'Create gateway');
    assert.ok(missing.props.errors.sip_host);
    assert.equal(missing.props.flash.success, null);
    assert.equal(missing.payload.sip_host, '');
    const space = page.getByLabel('SignalWire space name', { exact: true });
    const spaceError = page.locator('#signalwire-space-error[role=alert]');
    await spaceError.filter({ hasText: 'Enter your SignalWire space name.' }).waitFor();

    await space.fill('invalid.space');
    const invalid = await submit(page, 'POST', listPath, createPath, 'Create gateway');
    assert.ok(invalid.props.errors.space_name);
    assert.equal(invalid.props.flash.success, null);
    await spaceError.filter({ hasText: invalid.props.errors.space_name }).waitFor();

    await space.fill('qa-space');
    await passwordField.fill(sipPassword);
    const created = await submit(page, 'POST', listPath, listPath, 'Create gateway');
    assert.deepEqual(created.props.errors, {});
    assert.equal(created.payload.space_name, 'qa-space');
    assert.equal(created.payload.sip_host, 'qa-space.sip.signalwire.com');
    assert.equal(created.payload.username, 'qa-sip-user');
    assert.ok(created.payload.sip_password === sipPassword, 'The create form must send the entered credential.');
    await page.getByRole('status').filter({ hasText: 'SIP gateway created. The gateway is disabled until you enable it.' }).waitFor();
    const row = page.getByRole('row').filter({ has: page.getByRole('link', { name, exact: true }) });
    await row.getByText('Disabled', { exact: true }).waitFor();
    const edit = row.locator('a[href$="/edit"]');
    const editPath = await edit.getAttribute('href');
    await edit.click();
    await page.waitForURL(`${base.origin}${editPath}`);
    await space.waitFor();
    assert.equal(await space.inputValue(), 'qa-space');
    assert.ok(await page.locator('#signalwire-host').getByText('qa-space.sip.signalwire.com').isVisible());
    assert.equal(await passwordField.inputValue(), '');

    const editedName = `${name} edited`;
    await page.getByLabel('Gateway name', { exact: true }).fill(editedName);
    await space.fill('qa-renamed-space');
    const trunkPath = editPath.slice(0, -'/edit'.length);
    const updated = await submit(page, 'PATCH', trunkPath, listPath, 'Save');
    assert.deepEqual(updated.props.errors, {});
    assert.equal(updated.payload.sip_password, '');
    assert.equal(updated.payload.sip_host, 'qa-renamed-space.sip.signalwire.com');
    await page.getByRole('status').filter({ hasText: 'SIP gateway updated.' }).waitFor();

    const reloaded = await page.reload();
    assertNoCredential(await reloaded.text());
    const editedRow = page.getByRole('row').filter({ has: page.getByRole('link', { name: editedName, exact: true }) });
    await editedRow.getByText('qa-renamed-space.sip.signalwire.com:5060', { exact: true }).waitFor();
    await editedRow.getByText('Disabled', { exact: true }).waitFor();
    const reopened = await page.goto(editPath);
    assertNoCredential(await reopened.text());
    assert.equal(await space.inputValue(), 'qa-renamed-space');
    assert.equal(await passwordField.inputValue(), '');

    const otherTenant = await login(tenantB);
    const otherList = await otherTenant.goto(listPath);
    assert.equal(otherList.status(), 200);
    await otherTenant.getByRole('heading', { level: 1 }).waitFor();
    assert.equal(await otherTenant.getByRole('link', { name: editedName, exact: true }).count(), 0);
    assert.equal((await otherTenant.goto(trunkPath)).status(), 404);
    assert.equal((await otherTenant.goto(editPath)).status(), 404);
    const csrf = (await otherTenant.context().cookies()).find(cookie => cookie.name === 'XSRF-TOKEN');
    assert.ok(csrf, 'The second test tenant must have its own CSRF cookie.');
    const denied = await otherTenant.evaluate(async ({ path, payload, csrfToken }) => {
        const response = await fetch(path, {
            method: 'PATCH',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': csrfToken },
            body: JSON.stringify(payload),
        });
        return { status: response.status, body: await response.text() };
    }, {
        path: trunkPath,
        payload: { ...updated.payload, name: 'Foreign update must be denied' },
        csrfToken: decodeURIComponent(csrf.value),
    });
    assert.equal(denied.status, 404);
    assertNoCredential(denied.body);
    await page.reload();
    assert.equal(await page.getByLabel('Gateway name', { exact: true }).inputValue(), editedName);
    assert.deepEqual(pageErrors, [], 'The client must not throw while saving or reopening the gateway.');
    console.log(`PASS gateway ${trunkPath.split('/').at(-1)}: validation, disabled create, edit, reload, credential redaction and tenant isolation.`);
} finally {
    await browser.close();
}
