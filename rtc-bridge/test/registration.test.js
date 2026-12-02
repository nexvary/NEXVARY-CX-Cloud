'use strict';

const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { createHmac, randomBytes, randomUUID } = require('node:crypto');
const { once } = require('node:events');
const fs = require('node:fs');
const https = require('node:https');
const os = require('node:os');
const path = require('node:path');
const { test } = require('node:test');
const { WebSocket, WebSocketServer } = require('ws');
const { createBridgeServer } = require('../src/index.js');
const { createRegistration } = require('../src/registration.js');

function grant(key, fields = {}) {
    const payload = Buffer.from(JSON.stringify({
        aud: 'nexvary-sip-register', sub: randomUUID(), tenant: randomUUID(), extension: randomUUID(),
        jti: randomUUID(), user: '1101', realm: 'tenant.example.test',
        exp: Math.floor(Date.now() / 1000) + 30, ...fields,
    })).toString('base64url');
    return '__Host-nexvary-rtc=' + payload + '.' + createHmac('sha256', key).update(payload).digest('base64url');
}

function rejected(url, headers, expected) {
    return new Promise((resolve, reject) => {
        const client = new WebSocket(url, 'sip', { headers });
        client.once('unexpected-response', (_request, response) => {
            response.resume();
            try {
                assert.equal(response.statusCode, expected);
                resolve();
            } catch (error) {
                reject(error);
            }
        });
        client.once('error', reject);
        client.once('open', () => {
            client.terminate();
            reject(new Error('Unexpectedly accepted connection'));
        });
    });
}

function register(user = '1101', authorization = '') {
    return [
        'REGISTER sip:tenant.example.test SIP/2.0',
        'Via: SIP/2.0/WS client.invalid;branch=z9hG4bK-fixture',
        'Max-Forwards: 70', 'From: <sip:' + user + '@tenant.example.test>;tag=fixture',
        'To: <sip:' + user + '@tenant.example.test>', 'Call-ID: fixture-registration', 'CSeq: 1 REGISTER',
        'Contact: <sip:client@client.invalid;transport=ws>', authorization, 'Content-Length: 0', '', '',
    ].filter((item, index) => item !== '' || index >= 10).join('\r\n');
}

test('scopes an authorized WSS registration and denies mismatched origins, expired grants and replay', async (t) => {
    const fixture = fs.mkdtempSync(path.join(os.tmpdir(), 'nx-wss-test-'));
    execFileSync('openssl', ['req', '-x509', '-nodes', '-newkey', 'rsa:2048', '-days', '1', '-subj', '/CN=127.0.0.1',
        '-addext', 'subjectAltName=IP:127.0.0.1', '-keyout', path.join(fixture, 'private.pem'),
        '-out', path.join(fixture, 'trust.pem')], { stdio: 'ignore' });
    const ca = fs.readFileSync(path.join(fixture, 'trust.pem'));
    const upstream = https.createServer({ key: fs.readFileSync(path.join(fixture, 'private.pem')), cert: ca });
    const observed = [];
    const peers = new WebSocketServer({ server: upstream, handleProtocols: () => 'sip' });
    peers.on('connection', peer => peer.on('message', frame => {
        observed.push(frame.toString());
        if (frame.toString().startsWith('REGISTER ')) peer.send('SIP/2.0 200 OK\r\nContent-Length: 0\r\n\r\n');
    }));
    upstream.listen(0, '127.0.0.1');
    await once(upstream, 'listening');

    const key = randomBytes(32);
    const origin = 'https://console.example.test';
    let active = true;
    let checks = 0;
    const registration = createRegistration({
        key, origin, upstream: 'wss://127.0.0.1:' + upstream.address().port, ca, checkGrants: true,
        fetchGrant: async (url, options) => {
            assert.equal(url.toString(), origin + '/api/rtc/grant');
            assert.match(options.headers.Authorization, /^Bearer [A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/);
            checks++;
            return { status: active ? 204 : 403 };
        },
    });
    const bridge = createBridgeServer(undefined, registration);
    t.after(() => {
        registration.close();
        for (const peer of peers.clients) peer.terminate();
        peers.close();
        upstream.close();
        bridge.close();
        fs.rmSync(fixture, { recursive: true, force: true });
    });
    bridge.listen(0, '127.0.0.1');
    await once(bridge, 'listening');
    const url = 'ws://127.0.0.1:' + bridge.address().port + '/register';

    await rejected(url, { Origin: origin }, 401);
    await rejected(url, { Origin: origin, Cookie: grant(randomBytes(32)) }, 401);
    await rejected(url, { Origin: 'https://different.example.test', Cookie: grant(key) }, 403);
    await rejected(url, { Origin: origin, Cookie: grant(key, { exp: Math.floor(Date.now() / 1000) - 1 }) }, 401);

    const cookie = grant(key);
    const browser = new WebSocket(url, 'sip', { headers: { Origin: origin, Cookie: cookie } });
    await once(browser, 'open');
    await rejected(url, { Origin: origin, Cookie: cookie }, 409);
    const positive = once(browser, 'message');
    browser.send(register());
    assert.match((await positive)[0].toString(), /^SIP\/2\.0 200/);
    const [native] = peers.clients;
    const notificationReply = once(native, 'message');
    native.send([
        'NOTIFY sip:client@client.invalid SIP/2.0',
        'Via: SIP/2.0/WSS switch.example.test;branch=z9hG4bK-fixture-notify',
        'From: <sip:notify@tenant.example.test>;tag=fixture', 'To: <sip:1101@tenant.example.test>',
        'Call-ID: fixture-notification', 'CSeq: 1 NOTIFY', 'Content-Length: 0', '', '',
    ].join('\r\n'));
    assert.match((await notificationReply)[0].toString(), /^SIP\/2\.0 481/);
    const closure = once(browser, 'close');
    browser.send(register('1102'));
    assert.equal((await closure)[0], 1008);
    assert.equal(observed.length, 2);
    assert.match(observed[0], /Via: SIP\/2\.0\/WSS client\.invalid/);

    const shortLived = new WebSocket(url, 'sip', { headers: {
        Origin: origin, Cookie: grant(key, { exp: Math.floor(Date.now() / 1000) + 2 }),
    } });
    await once(shortLived, 'open');
    await once(shortLived, 'close');
    assert.equal(observed.length, 2);

    const currentGrant = new WebSocket(url, 'sip', { headers: { Origin: origin, Cookie: grant(key) } });
    await once(currentGrant, 'open');
    const checkedAtConnect = checks;
    active = false;
    await rejected(url, { Origin: origin, Cookie: grant(key) }, 401);
    await once(currentGrant, 'close');
    assert.ok(checks >= checkedAtConnect + 2);
});
