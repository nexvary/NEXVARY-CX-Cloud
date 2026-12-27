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

function messages(Parser) {
    return (line, {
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
}

test('only routes a registered identity’s protected call and ends the dialog after lost transport', async () => {
    const { Parser } = await import('sip.js/lib/core/messages/parser.js');
    const dialing = createDialing({ user, realm }, () => true);
    const message = messages(Parser);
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
    for (const invalid of ['+0123456789', '+123', '+1234567890123456']) {
        const uri = 'sip:' + invalid + '@' + realm;
        assert.equal(dialing.clientRequest(invite({ to: '<' + uri + '>' }, uri)), false);
    }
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

test('accepts only a protected incoming call for the registered browser and preserves its dialog', async () => {
    const { Parser } = await import('sip.js/lib/core/messages/parser.js');
    const message = messages(Parser);
    const dialing = createDialing({ user, realm }, () => true, () => 'SIP/2.0 480 Temporarily Unavailable');
    const fromSwitch = '<sip:1102@' + realm + '>;tag=switch';
    const toBrowser = '<sip:' + user + '@' + realm + '>';
    const fields = {
        from: fromSwitch, to: toBrowser, sequence: '4 INVITE',
        contact: nativeContact, sdp: body.replace('UDP/TLS/RTP/SAVPF', 'RTP/SAVPF'),
    };
    const incoming = 'INVITE ' + clientContact + ' SIP/2.0';
    assert.equal(dialing.upstreamRequest(message(incoming, fields)), false);
    dialing.register(message('REGISTER sip:' + realm + ' SIP/2.0', {
        id: 'registration', to: identity, sequence: '1 REGISTER', contact: clientContact,
    }));
    dialing.response(message('SIP/2.0 200 OK', { id: 'registration', to: identity, sequence: '1 REGISTER' }));
    assert.equal(dialing.upstreamRequest(message(incoming, { ...fields, to: target })), false);
    assert.equal(dialing.upstreamRequest(message(incoming, {
        ...fields, sdp: fields.sdp.replace(/^a=fingerprint:.*\r?\n/m, ''),
    })), false);
    assert.equal(dialing.upstreamRequest(message(incoming, fields)), true);
    assert.equal(dialing.upstreamRequest(message(incoming, { ...fields, id: 'second-call' })), false);
    assert.equal(dialing.clientResponse(message('SIP/2.0 180 Ringing', {
        ...fields, to: toBrowser + ';tag=browser', sdp: '',
    })), true);
    assert.equal(dialing.clientResponse(message('SIP/2.0 200 OK', {
        ...fields, to: toBrowser + ';tag=browser', contact: clientContact,
    })), true);
    assert.equal(dialing.upstreamRequest(message('ACK ' + clientContact + ' SIP/2.0', {
        ...fields, sequence: '4 ACK', to: toBrowser + ';tag=browser', sdp: '',
    })), true);
    const update = 'INVITE ' + nativeContact + ' SIP/2.0';
    const updateFields = {
        from: toBrowser + ';tag=browser', to: fromSwitch, sequence: '1 INVITE',
        sdp: fields.sdp + 'a=sendonly\r\n',
    };
    assert.equal(dialing.clientRequest(message(update, updateFields)), true);
    assert.equal(dialing.clientRequest(message(update, { ...updateFields, sequence: '2 INVITE' })), false);
    assert.equal(dialing.response(message('SIP/2.0 200 OK', updateFields)), true);
    assert.equal(dialing.clientRequest(message('ACK ' + nativeContact + ' SIP/2.0', {
        ...updateFields, sequence: '1 ACK', sdp: '',
    })), true);
    const bye = dialing.disconnectRequests()[0];
    assert.match(bye, /^BYE sip:switch@switch.example.test/);
    assert.match(bye, /^CSeq: 2 BYE/m);
});
