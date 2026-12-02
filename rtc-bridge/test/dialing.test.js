'use strict';

const assert = require('node:assert/strict');
const { test } = require('node:test');
const { createDialing } = require('../src/dialing');

const realm = 'tenant.example.test';
const user = '1101';
const destination = 'sip:1102@' + realm;
const clientContact = 'sip:browser@browser.invalid;transport=ws';
const nativeContact = 'sip:switch@switch.example.test;transport=wss';
const identity = '<sip:' + user + '@' + realm + '>;tag=browser';
const target = '<' + destination + '>';
const dialog = target + ';tag=switch';
const body = [
    'v=0', 'm=audio 18000 UDP/TLS/RTP/SAVPF 0',
    'a=fingerprint:sha-256 ' + Array.from({ length: 32 }, () => 'AB').join(':'),
    'a=setup:actpass', 'a=ice-ufrag:fixture', 'a=ice-pwd:' + 'q'.repeat(24),
    'a=rtcp-mux', '',
].join('\r\n');
const logger = { error() {}, warn() {}, log() {}, debug() {} };

test('only routes a registered identity’s protected call and ends the dialog after lost transport', async () => {
    const { Parser } = await import('sip.js/lib/core/messages/parser.js');
    const dialing = createDialing({ user, realm }, () => true);
    const message = (line, {
        from = identity, to = target, id = 'fixture-call', sequence, contact, sdp = '',
    }) => {
        const headers = [
            line, 'Via: SIP/2.0/WS browser.invalid;branch=z9hG4bK-fixture',
            'From: ' + from, 'To: ' + to, 'Call-ID: ' + id, 'CSeq: ' + sequence,
            ...(contact ? ['Contact: <' + contact + '>'] : []),
            ...(sdp ? ['Content-Type: application/sdp'] : []),
            'Content-Length: ' + Buffer.byteLength(sdp), '', sdp,
        ];
        const parsed = Parser.parseMessage(headers.join('\r\n'), logger);
        assert.ok(parsed, 'The SIP fixture should parse');
        return parsed;
    };
    const invite = (options = {}, uri = destination) => message('INVITE ' + uri + ' SIP/2.0', {
        sequence: '2 INVITE', contact: clientContact, sdp: body, ...options,
    });
    assert.equal(dialing.clientRequest(invite()), false);
    dialing.register(message('REGISTER sip:' + realm + ' SIP/2.0', {
        id: 'registration', to: identity, sequence: '1 REGISTER', contact: clientContact,
    }));
    assert.equal(dialing.response(message('SIP/2.0 200 OK', {
        id: 'registration', to: identity, sequence: '1 REGISTER',
    })), true);
    assert.equal(dialing.clientRequest(invite({}, 'sip:1102@other.example.test')), false);
    assert.equal(dialing.clientRequest(invite({ sdp: body.replace('UDP/TLS/RTP/SAVPF', 'RTP/AVP') })), false);
    assert.equal(dialing.clientRequest(invite()), true);
    assert.equal(dialing.clientRequest(invite({ id: 'second-call' })), false);
    assert.equal(dialing.response(message('SIP/2.0 200 OK', {
        to: dialog, sequence: '2 INVITE', contact: nativeContact, sdp: body,
    })), true);

    assert.deepEqual(dialing.disconnectRequests().map(request => request.split('\r\n')[0]), [
        'ACK ' + nativeContact + ' SIP/2.0', 'BYE ' + nativeContact + ' SIP/2.0',
    ]);
    assert.deepEqual(dialing.disconnectRequests(), []);
    assert.equal(dialing.response(message('SIP/2.0 200 OK', { to: dialog, sequence: '3 BYE' })), true);
    assert.equal(dialing.clientRequest(invite({ id: 'another-call' })), true);
    assert.deepEqual(dialing.disconnectRequests().map(request => request.split('\r\n')[0]), [
        'CANCEL ' + destination + ' SIP/2.0',
    ]);
});
