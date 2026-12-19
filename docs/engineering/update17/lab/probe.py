"""One loopback OPTIONS before an INVITE, without a public route or credentials."""
import secrets
import socket

with socket.socket(socket.AF_INET, socket.SOCK_DGRAM) as sock:
    sock.bind(('127.0.0.1', 0))
    sock.settimeout(2)
    local = f'127.0.0.1:{sock.getsockname()[1]}'
    key = secrets.token_hex(8)
    request = (f'OPTIONS sip:lab@127.0.0.1 SIP/2.0\r\n'
               f'Via: SIP/2.0/UDP {local};branch=z9hG4bK-{key}\r\n'
               f'From: <sip:test@lab.invalid>;tag={key}\r\nTo: <sip:lab@lab.invalid>\r\n'
               f'Contact: <sip:test@{local}>\r\nCall-ID: {key}@lab.invalid\r\n'
               'CSeq: 1 OPTIONS\r\nContent-Length: 0\r\n\r\n')
    sock.sendto(request.encode(), ('127.0.0.1', 5610))
    reply, sender = sock.recvfrom(4096)
    if (sender != ('127.0.0.1', 5610) or not reply.startswith(b'SIP/2.0 200 OK\r\n')
            or f'Call-ID: {key}@lab.invalid\r\n'.encode() not in reply or b'CSeq: 1 OPTIONS\r\n' not in reply):
        raise RuntimeError('Gateway probe did not receive a matching 200')
