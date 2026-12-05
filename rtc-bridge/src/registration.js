'use strict';

const { createHmac, randomBytes, timingSafeEqual } = require('node:crypto');
const { WebSocket, WebSocketServer } = require('ws');
const { createDialing } = require('./dialing');

const cookieName = '__Host-nexvary-rtc';
const maxFrame = 32768;
const maxTickets = 500;
const uuidPattern = /^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/i;
const identityPattern = /^[0-9A-Za-z+][0-9A-Za-z+_.-]{0,19}$/;
const realmPattern = /^[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?(?:\.[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?)*$/;
const parser = import('sip.js/lib/core/messages/parser.js');
const noop = () => {};
const silentLogger = { error: noop, warn: noop, log: noop, debug: noop };

function reject(socket, status, reason) {
    socket.end(`HTTP/1.1 ${status} ${reason}\r\nConnection: close\r\nCache-Control: no-store\r\nContent-Length: 0\r\n\r\n`);
}

function readGrant(header, key, now) {
    const cookies = (header ?? '').split(';').map(part => part.trim()).filter(part => part.startsWith(cookieName + '='));
    if (cookies.length !== 1) return;
    const parts = cookies[0].slice(cookieName.length + 1).split('.');
    if (parts.length !== 2 || !/^[A-Za-z0-9_-]{1,2048}$/.test(parts[0]) || !/^[A-Za-z0-9_-]{43}$/.test(parts[1])) return;
    const [payload, signature] = parts;
    const expected = createHmac('sha256', key).update(payload).digest();
    const actual = Buffer.from(signature, 'base64url');
    if (actual.length !== expected.length || !timingSafeEqual(actual, expected)) return;
    try {
        const grant = JSON.parse(Buffer.from(payload, 'base64url').toString('utf8'));
        if (grant?.aud !== 'nexvary-sip-register' || !Number.isSafeInteger(grant.exp) || grant.exp <= now || grant.exp > now + 120) return;
        if (![grant.sub, grant.tenant, grant.extension, grant.jti].every(id => typeof id === 'string' && uuidPattern.test(id))) return;
        if (typeof grant.user !== 'string' || !identityPattern.test(grant.user)
            || typeof grant.realm !== 'string' || grant.realm.length > 253 || !realmPattern.test(grant.realm)) return;
        return { ...grant, token: payload + '.' + signature };
    } catch {
        return undefined;
    }
}

async function parseMessage(raw) {
    const { Parser } = await parser;
    return Parser.parseMessage(raw, silentLogger);
}

function matchingRegistration(raw, request, grant) {
    if (raw.indexOf('\r\n\r\n') !== raw.length - 4) return false;
    if (request?.method !== 'REGISTER' || request.ruri?.host !== grant.realm || request.ruri?.user) return false;
    const ownership = [request.from?.uri, request.to?.uri].every(uri => uri?.user === grant.user && uri?.host === grant.realm);
    if (!ownership || request.getHeaders('Content-Length').length !== 1 || request.getHeader('Content-Length') !== '0') return false;
    if (request.getHeaders('Contact').length !== 1 || request.getHeaders('Route').length > 0 || request.getHeaders('Record-Route').length > 0) return false;
    const contact = request.parseHeader('Contact')?.uri;
    if (!contact || !contact.host?.endsWith('.invalid') || !['ws', 'wss'].includes(contact.getParam('transport'))
        || contact.hasParam('maddr') || contact.hasParam('ttl') || contact.hasParam('method')) return false;
    return matchingAuthorization(request, grant);
}

function matchingAuthorization(request, grant) {
    const proxyAuthorization = request.getHeaders('Proxy-Authorization');
    if (request.method !== 'INVITE' && proxyAuthorization.length !== 0) return false;
    const authorization = [...request.getHeaders('Authorization'), ...proxyAuthorization];
    if (authorization.length > 1) return false;
    if (authorization.length === 1) {
        const digest = authorization[0];
        const users = [...digest.matchAll(/(?:^|,|\s)username\s*=\s*"([^"\\]+)"/gi)];
        const realms = [...digest.matchAll(/(?:^|,|\s)realm\s*=\s*"([^"\\]+)"/gi)];
        if (!/^Digest\s/i.test(digest) || users.length !== 1 || realms.length !== 1
            || users[0][1] !== grant.user || realms[0][1] !== grant.realm) return false;
    }

    return true;
}

function secureVia(raw, request) {
    const transport = request?.via?.transport?.toUpperCase();
    if (!request || request.getHeaders('Via').length !== 1 || !['WS', 'WSS'].includes(transport)) return false;
    // Sofia uses the Via transport to send replies on the secure upstream flow.
    if (transport === 'WS') {
        const secure = raw.replace(/^((?:Via|v)\s*:\s*SIP\/2\.0\/)WS(?=\s)/im, '$1WSS');
        return secure !== raw ? secure : false;
    }
    return raw;
}

function answerUpstreamRequest(request) {
    if (!request?.method || request.method === 'ACK') return;
    const vias = request.getHeaders('Via');
    const from = request.getHeader('From');
    const to = request.getHeader('To');
    const callId = request.getHeader('Call-ID');
    const cseq = request.getHeader('CSeq');
    if (vias.length === 0 || !from || !to || !callId || !cseq) return;

    const status = {
        OPTIONS: '200 OK',
        NOTIFY: '481 Call/Transaction Does Not Exist',
        INVITE: '480 Temporarily Unavailable',
    }[request.method] ?? '405 Method Not Allowed';
    const recipient = request.to?.hasParam('tag') ? to : to + ';tag=' + randomBytes(8).toString('hex');
    return [
        'SIP/2.0 ' + status, ...vias.map(via => 'Via: ' + via),
        'From: ' + from, 'To: ' + recipient, 'Call-ID: ' + callId, 'CSeq: ' + cseq,
        'Allow: REGISTER, OPTIONS', 'Content-Length: 0', '', '',
    ].join('\r\n');
}

function createRegistration(options) {
    if (!options || Buffer.byteLength(options.key ?? '') < 32) return;
    let origin;
    let upstream;
    try {
        origin = new URL(options.origin);
        upstream = new URL(options.upstream);
    } catch {
        return undefined;
    }
    if (origin.protocol !== 'https:' || origin.origin !== options.origin
        || upstream.protocol !== 'wss:' || upstream.username || upstream.password || upstream.search || upstream.hash) return;
    const sockets = new WebSocketServer({
        noServer: true, maxPayload: maxFrame, perMessageDeflate: false,
        handleProtocols: protocols => protocols.has('sip') ? 'sip' : false,
    });
    const used = new Map();
    const registered = new Map();
    const checkUrl = new URL('/api/rtc/grant', origin);
    async function activeGrant(grant) {
        if (!options.checkGrants) return true;
        try {
            const fetchGrant = options.fetchGrant ?? fetch;
            const response = await fetchGrant(checkUrl, {
                headers: { Authorization: 'Bearer ' + grant.token, Accept: 'application/json' },
                cache: 'no-store', redirect: 'error', signal: AbortSignal.timeout(1500),
            });
            return response.status === 204;
        } catch {
            return false;
        }
    }

    async function upgrade(request, socket, head) {
        if (request.headers.origin !== origin.origin || request.headers['sec-websocket-protocol'] !== 'sip') {
            return reject(socket, 403, 'Forbidden');
        }
        const now = Math.floor(Date.now() / 1000);
        const grant = readGrant(request.headers.cookie, options.key, now);
        if (!grant) return reject(socket, 401, 'Unauthorized');
        const subject = grant.tenant + '/' + grant.extension;
        if (used.has(grant.jti) || registered.has(subject)) return reject(socket, 409, 'Conflict');
        if (used.size >= maxTickets) return reject(socket, 429, 'Too Many Requests');
        used.set(grant.jti, grant.exp);
        registered.set(subject, socket);
        const release = () => {
            if (registered.get(subject) === socket) registered.delete(subject);
        };
        const expiry = setTimeout(() => {
            used.delete(grant.jti);
            socket.destroy();
        }, grant.exp * 1000 - Date.now());
        expiry.unref();
        socket.once('close', release);
        socket.once('error', () => socket.destroy());
        const active = await activeGrant(grant);
        if (socket.destroyed) return;
        if (!active || grant.exp * 1000 <= Date.now()) return reject(socket, 401, 'Unauthorized');
        sockets.handleUpgrade(request, socket, head, client => connect(client, grant));
    }

    function connect(client, grant) {
        const incoming = options.allowIncoming && grant.receives === true ? answerUpstreamRequest : undefined;
        const dialing = options.allowCalls && grant.calls === true ? createDialing(grant, matchingAuthorization, incoming) : null;
        const peer = new WebSocket(upstream, 'sip', {
            ca: options.ca, maxPayload: maxFrame, perMessageDeflate: false, handshakeTimeout: 5000,
            origin: upstream.origin.replace(/^wss:/, 'https:'),
        });
        let count = 0;
        let pending;
        let poll;
        if (options.checkGrants) {
            poll = setInterval(async () => {
                if (!(await activeGrant(grant))) client.terminate();
            }, 5000);
            poll.unref();
        }
        function finishCall() {
            const requests = dialing?.disconnectRequests() ?? [];
            for (const request of requests) {
                if (peer.readyState === WebSocket.OPEN) peer.send(request);
            }
            return requests.length !== 0;
        }
        client.once('close', () => {
            clearInterval(poll);
            if (!finishCall()) return peer.terminate();
            const deadline = setTimeout(() => peer.terminate(), 2000);
            deadline.unref();
            peer.once('close', () => clearTimeout(deadline));
        });
        client.once('error', () => client.terminate());
        peer.once('close', () => client.terminate());
        peer.once('error', () => client.terminate());
        peer.on('message', async (frame, binary) => {
            if (binary || client.bufferedAmount > maxFrame) return client.close(1008);
            const message = frame.toString('utf8');
            if (message.startsWith('SIP/2.0 ')) {
                if (dialing) {
                    try {
                        const parsed = await parseMessage(message);
                        if (!parsed || !dialing.response(parsed)) return client.close(1008);
                    } catch {
                        return client.close(1008);
                    }
                }
                if (client.readyState === WebSocket.OPEN) client.send(message);
                else finishCall();
                return;
            }
            try {
                const request = await parseMessage(message);
                if (request?.method === 'INVITE' && dialing && !(await activeGrant(grant))) {
                    const decline = answerUpstreamRequest(request);
                    if (decline && peer.readyState === WebSocket.OPEN) peer.send(decline);
                    return client.terminate();
                }
                if (request && client.readyState === WebSocket.OPEN && dialing?.upstreamRequest(request)) {
                    client.send(message);
                    return;
                }
                const response = answerUpstreamRequest(request);
                if (response && peer.readyState === WebSocket.OPEN) peer.send(response);
            } catch {
                peer.close(1008);
            }
        });
        peer.on('open', () => {
            if (pending && client.readyState === WebSocket.OPEN) {
                peer.send(pending, { binary: false });
                pending = undefined;
            }
        });
        client.on('message', async (frame, binary) => {
            if (binary || ++count > 30 || client.readyState !== WebSocket.OPEN) return client.close(1008);
            if (frame.toString('utf8') === '\r\n' || frame.toString('utf8') === '\r\n\r\n') return client.send('\r\n');
            try {
                const raw = frame.toString('utf8');
                const request = await parseMessage(raw);
                if (raw.startsWith('SIP/2.0 ') && request && dialing?.clientResponse(request)
                    && peer.readyState === WebSocket.OPEN && peer.bufferedAmount <= maxFrame) {
                    peer.send(raw);
                    return;
                }
                const message = secureVia(raw, request);
                if (!message || peer.bufferedAmount > maxFrame) return client.close(1008);
                if (request.method === 'REGISTER') {
                    if (!matchingRegistration(raw, request, grant)) return client.close(1008);
                    dialing?.register(request);
                } else {
                    if (request.method === 'INVITE' && !(await activeGrant(grant))) return client.terminate();
                    if (client.readyState !== WebSocket.OPEN || !dialing?.clientRequest(request)) return client.close(1008);
                }
                if (peer.readyState === WebSocket.OPEN) peer.send(message);
                else if (peer.readyState === WebSocket.CONNECTING && !pending) pending = message;
                else client.close(1008);
            } catch {
                client.close(1008);
            }
        });
    }

    return { upgrade, close: () => {
        for (const client of sockets.clients) client.terminate();
        sockets.close();
    } };
}

module.exports = { createRegistration };
