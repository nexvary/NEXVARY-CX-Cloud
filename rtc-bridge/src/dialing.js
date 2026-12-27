'use strict';

const { randomBytes } = require('node:crypto');

function secureAudio(message, allowLegacyProfile = false) {
    const type = message.getHeader('Content-Type')?.split(';', 1)[0].trim().toLowerCase();
    const body = message.body;
    if (type !== 'application/sdp' || typeof body !== 'string' || body.length > 24576) return false;
    const streams = body.match(/^m=.*$/gm) ?? [];
    const profile = allowLegacyProfile
        ? /^m=audio [0-9]{1,5} (?:UDP\/TLS\/)?RTP\/SAVPF (?:[0-9]+ ?)+\r?$/i
        : /^m=audio [0-9]{1,5} UDP\/TLS\/RTP\/SAVPF (?:[0-9]+ ?)+\r?$/i;
    return streams.length === 1
        && profile.test(streams[0]) && !/^a=crypto:/im.test(body)
        && /^a=fingerprint:sha-256 (?:[0-9a-f]{2}:){31}[0-9a-f]{2}\r?$/im.test(body)
        && /^a=setup:(?:actpass|active|passive)\r?$/im.test(body)
        && /^a=ice-ufrag:[0-9A-Za-z+/]{4,256}\r?$/m.test(body)
        && /^a=ice-pwd:[0-9A-Za-z+/]{22,256}\r?$/m.test(body)
        && /^a=rtcp-mux\r?$/m.test(body);
}

function cseq(message) {
    const match = /^([0-9]+)\s+([A-Z]+)$/.exec(message.getHeader('CSeq') ?? '');
    return match && Number(match[1]) < 2147483647 ? { id: match[1], method: match[2] } : undefined;
}

function contactTarget(message) {
    return message.parseHeader('Contact')?.uri?.toString();
}

function flowContact(uri) {
    if (!uri) return undefined;
    const contact = uri.clone();
    contact.deleteParam('ob');
    return contact.toString();
}

function localTag(message) {
    return message.from?.getParam('tag');
}

function remoteTag(message) {
    return message.to?.getParam('tag');
}

function createDialing(grant, authorize, rejectIncoming) {
    let registration;
    let registered = false;
    let call;

    function browserIdentity(uri) {
        return (uri?.user === grant.user && uri?.host === grant.realm)
            || (registration?.contact && flowContact(uri) === registration.contact);
    }

    function register(message) {
        const sequence = cseq(message);
        if (sequence?.method !== 'REGISTER') return;
        const expires = message.parseHeader('Contact')?.getParam('expires') ?? message.getHeader('Expires');
        registration = {
            id: message.callId, sequence: sequence.id,
            contact: contactTarget(message), unregistering: String(expires) === '0',
            via: message.getHeader('Via').replace(/^SIP\/2\.0\/WS(?=\s)/i, 'SIP/2.0/WSS'),
        };
    }

    function clientRequest(message) {
        if (!registered || !message || (call?.incoming ? !browserIdentity(message.from?.uri)
            : (message.from?.uri?.user !== grant.user || message.from?.uri?.host !== grant.realm))
            || !authorize(message, grant) || message.getHeaders('Route').length || message.getHeaders('Record-Route').length) return false;
        const sequence = cseq(message);
        if (sequence?.method !== message.method) return false;
        if (message.method === 'INVITE' && remoteTag(message)) return newOffer(message, sequence, false);
        if (message.method === 'ACK' && call?.renegotiation?.fromPeer === false) {
            if (finishOffer(message, sequence, false)) return true;
        }
        if (message.method === 'INVITE') {
            if (remoteTag(message) || !localTag(message) || !message.callId || !secureAudio(message)
                || !/^z9hG4bK[-.A-Za-z0-9]+$/.test(message.via?.branch ?? '')
                || !/^(?:[0-9]{1,20}|\+[1-9][0-9]{6,14})$/.test(message.ruri?.user ?? '')
                || message.ruri.toString() !== `sip:${message.ruri.user}@${grant.realm}`
                || message.to?.uri?.user !== message.ruri.user || message.to?.uri?.host !== grant.realm
                || message.getHeaders('Contact').length !== 1
                || flowContact(message.parseHeader('Contact')?.uri) !== registration.contact) return false;
            if (call && (call.incoming || !call.challenged || call.answered || call.id !== message.callId || call.localTag !== localTag(message)
                || call.target !== message.ruri.toString() || Number(sequence.id) <= Number(call.sequence))) return false;
            call = {
                id: message.callId, sequence: sequence.id, localTag: localTag(message),
                target: message.ruri.toString(), clientContact: registration.contact, answered: false,
                from: message.getHeader('From'), to: message.getHeader('To'), localSequence: Number(sequence.id),
                via: message.getHeader('Via').replace(/^SIP\/2\.0\/WS(?=\s)/i, 'SIP/2.0/WSS'),
            };
            return true;
        }
        if (!call || call.id !== message.callId || call.localTag !== localTag(message)) return false;
        if (message.method === 'CANCEL' && !call.incoming && !call.answered) return sequence.id === call.sequence && message.ruri?.toString() === call.target;
        if (message.method === 'ACK' && !call.incoming) {
            const matching = sequence.id === call.sequence && (call.answered
                ? remoteTag(message) === call.remoteTag && message.ruri?.toString() === call.contact
                : message.ruri?.toString() === call.target);
            if (matching && call.failed) call = undefined;
            else if (matching && call.answered) call.acked = true;
            return matching;
        }
        if (message.method === 'BYE' && call.answered && remoteTag(message) === call.remoteTag
            && message.ruri?.toString() === call.contact) {
            if (call.ending || Number(sequence.id) <= (call.localSequence ?? 0)) return false;
            call.ending = sequence.id;
            return true;
        }
        return false;
    }

    function response(message) {
        const sequence = cseq(message);
        const status = message.statusCode;
        if (sequence?.method === 'REGISTER') {
            if (status >= 200 && status < 300 && message.callId === registration?.id && sequence.id === registration.sequence) {
                registered = !registration.unregistering;
            }
            return true;
        }
        if (!call || message.callId !== call.id || localTag(message) !== call.localTag) return false;
        if (matchingOfferResponse(message, sequence, false)) return offerResponse(message);
        if (!call.incoming && sequence?.method === 'INVITE' && sequence.id === call.sequence) {
            if (status < 200 && message.body && !secureAudio(message)) return false;
            if (status >= 200 && status < 300) {
                const contact = contactTarget(message);
                const tag = remoteTag(message);
                if (!contact || !tag) return false;
                call.answered = true;
                call.contact = contact;
                call.remoteTag = tag;
                call.dialogTo = message.getHeader('To');
                if (!secureAudio(message)) return false;
            } else if (status >= 300) {
                if (status === 401 || status === 407) call.challenged = true;
                else call.failed = true;
            }
            return true;
        }
        if (sequence?.method === 'BYE' && sequence.id === call.ending && remoteTag(message) === call.remoteTag) {
            if (status >= 200) call = undefined;
            return true;
        }
        return !call.incoming && sequence?.method === 'CANCEL' && sequence.id === call.sequence;
    }

    function upstreamRequest(message) {
        const sequence = cseq(message);
        if (message.method === 'INVITE' && remoteTag(message)) return newOffer(message, sequence, true);
        if (message.method === 'ACK' && call?.renegotiation?.fromPeer === true) {
            if (finishOffer(message, sequence, true)) return true;
        }
        if (rejectIncoming && registered && message.method === 'INVITE' && sequence?.method === 'INVITE') {
            const target = flowContact(message.ruri);
            const contact = contactTarget(message);
            const tag = localTag(message);
            if (call || !contact || !tag || remoteTag(message) || !message.callId || !secureAudio(message, true)
                || !browserIdentity(message.to?.uri) || target !== registration.contact || message.getHeaders('Record-Route').length) return false;
            call = {
                incoming: message, id: message.callId, sequence: sequence.id,
                remoteTag: tag, contact, clientContact: target, answered: false,
                via: registration.via, dialogTo: message.getHeader('From'), peerSequence: Number(sequence.id),
            };
            return true;
        }
        if (call?.incoming && (message.method === 'ACK' || message.method === 'CANCEL')) {
            if (sequence?.method !== message.method || sequence.id !== call.sequence || message.callId !== call.id
                || localTag(message) !== call.remoteTag || flowContact(message.ruri) !== call.clientContact
                || (message.method === 'ACK' && remoteTag(message) !== call.localTag)) return false;
            if (message.method === 'CANCEL' && call.answered) return false;
            if (message.method === 'ACK' && call.failed) call = undefined;
            else if (message.method === 'ACK' && call.answered) call.acked = true;
            return true;
        }
        if (message.method !== 'BYE' || sequence?.method !== 'BYE' || !call?.answered || call.id !== message.callId
            || message.from?.getParam('tag') !== call.remoteTag || message.to?.getParam('tag') !== call.localTag
            || !browserIdentity(message.to?.uri)
            || flowContact(message.ruri) !== call.clientContact || message.body) return false;
        call.remoteEnding = sequence.id;
        return true;
    }

    function clientResponse(message) {
        const sequence = cseq(message);
        if (matchingOfferResponse(message, sequence, true)) return offerResponse(message);
        if (call?.incoming && ['INVITE', 'CANCEL'].includes(sequence?.method) && sequence.id === call.sequence
            && message.callId === call.id && localTag(message) === call.remoteTag
            && browserIdentity(message.to?.uri)) {
            const status = message.statusCode;
            if (sequence.method === 'CANCEL') return status === 200 && !message.body;
            const tag = remoteTag(message);
            if (call.localTag && call.localTag !== tag) return false;
            if (tag) call.localTag = tag;
            if (status === 200) {
                if (!tag || !secureAudio(message, true) || flowContact(message.parseHeader('Contact')?.uri) !== call.clientContact) return false;
                call.from = message.getHeader('To');
                call.answered = true;
                return true;
            }
            if ([480, 486, 487, 488, 603].includes(status) && tag && !message.body) {
                call.failed = true;
                return true;
            }
            return [100, 180].includes(status) && !message.body;
        }
        if (!call?.remoteEnding || sequence?.method !== 'BYE' || sequence.id !== call.remoteEnding
            || call.id !== message.callId || message.from?.getParam('tag') !== call.remoteTag
            || message.to?.getParam('tag') !== call.localTag || message.body || message.statusCode !== 200) return false;
        call = undefined;
        return true;
    }

    function dialogTags(message, fromPeer) {
        return call?.id === message.callId
            && localTag(message) === (fromPeer ? call.remoteTag : call.localTag)
            && remoteTag(message) === (fromPeer ? call.localTag : call.remoteTag);
    }

    function dialogTarget(message, fromPeer) {
        return fromPeer ? flowContact(message.ruri) === call.clientContact : message.ruri?.toString() === call.contact;
    }

    function newOffer(message, sequence, fromPeer) {
        if (!registered || !call?.answered || !call.acked || call.renegotiation || sequence?.method !== 'INVITE' || !dialogTags(message, fromPeer)
            || !dialogTarget(message, fromPeer) || !secureAudio(message, fromPeer || Boolean(call.incoming))
            || message.getHeaders('Route').length || message.getHeaders('Record-Route').length) return false;
        const sequenceProperty = fromPeer ? 'peerSequence' : 'localSequence';
        if (Number(sequence.id) <= (call[sequenceProperty] ?? 0)) return false;
        call[sequenceProperty] = Number(sequence.id);
        call.renegotiation = { sequence: sequence.id, fromPeer, final: false };
        return true;
    }

    function matchingOfferResponse(message, sequence, fromPeer) {
        return call?.renegotiation?.fromPeer === fromPeer && sequence?.method === 'INVITE'
            && sequence.id === call.renegotiation.sequence && dialogTags(message, fromPeer);
    }

    function offerResponse(message) {
        if (message.body && !secureAudio(message, Boolean(call.incoming) || !call.renegotiation.fromPeer)) return false;
        if (message.statusCode >= 200 && message.statusCode < 300 && !message.body) return false;
        if (message.statusCode >= 200) call.renegotiation.final = true;
        return true;
    }

    function finishOffer(message, sequence, fromPeer) {
        if (!call?.renegotiation?.final || sequence?.method !== 'ACK' || sequence.id !== call.renegotiation.sequence
            || !dialogTags(message, fromPeer) || !dialogTarget(message, fromPeer) || message.body) return false;
        delete call.renegotiation;
        return true;
    }

    function disconnectRequests() {
        if (!call || call.ending || call.remoteEnding || call.failed || call.challenged) return [];
        const request = (method, target, sequence, to, via) => [
            method + ' ' + target + ' SIP/2.0', 'Via: ' + via, 'Max-Forwards: 70',
            'From: ' + call.from, 'To: ' + to, 'Call-ID: ' + call.id, 'CSeq: ' + sequence + ' ' + method,
            'Content-Length: 0', '', '',
        ].join('\r\n');

        if (!call.answered) {
            if (call.cancelling) return [];
            if (call.incoming) return [rejectIncoming(call.incoming)].filter(Boolean);
            call.cancelling = true;
            return [request('CANCEL', call.target, call.sequence, call.to, call.via)];
        }

        const freshVia = () => call.via.replace(/;branch=[^;\s]+/i, ';branch=z9hG4bK' + randomBytes(12).toString('hex'));
        const closing = [];
        if (!call.incoming && !call.acked) {
            closing.push(request('ACK', call.contact, call.sequence, call.dialogTo, freshVia()));
            call.acked = true;
        }
        call.ending = String((call.localSequence ?? 0) + 1);
        closing.push(request('BYE', call.contact, call.ending, call.dialogTo, freshVia()));
        return closing;
    }

    return { register, clientRequest, response, upstreamRequest, clientResponse, disconnectRequests };
}

module.exports = { createDialing };
