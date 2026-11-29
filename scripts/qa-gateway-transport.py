"""Receive one synthetic SIP INVITE and report its transport and From user."""

import socket
import sys

mode, port, caller = sys.argv[1], int(sys.argv[2]), sys.argv[3]
with socket.socket(socket.AF_INET, socket.SOCK_STREAM if mode == 'TCP' else socket.SOCK_DGRAM) as listener:
    listener.settimeout(9)
    listener.bind(('127.0.0.1', port))
    if mode == 'TCP':
        listener.listen(1)
    print('ready', flush=True)
    if mode == 'TCP':
        channel, address = listener.accept()
        channel.settimeout(4)
        data = channel.recv(8192)
        while b'\r\n\r\n' not in data:
            chunk = channel.recv(8192)
            if not chunk:
                raise RuntimeError('The SIP message closed before the headers.')
            data += chunk
    else:
        channel = listener
        data, address = listener.recvfrom(8192)
    text = data.decode('ascii', errors='replace')
    lines = text.split('\r\n\r\n', 1)[0].split('\r\n')
    headers = {line.split(':', 1)[0].lower(): line.split(':', 1)[1].strip() for line in lines[1:] if ':' in line}
    if not lines[0].startswith('INVITE ') or not headers['via'].startswith(f'SIP/2.0/{mode} '):
        raise RuntimeError('The gateway did not send an INVITE over the expected transport.')
    if f'sip:{caller}@' not in headers['from']:
        raise RuntimeError('The gateway did not use the expected From user.')
    response = ('SIP/2.0 486 Busy Here\r\n' + ''.join(
        f'{header}: {headers[header.lower()]}' + (';tag=synthetic-lab' if header == 'To' else '') + '\r\n'
        for header in ('Via', 'From', 'To', 'Call-ID', 'CSeq')) + 'Content-Length: 0\r\n\r\n').encode('ascii')
    if mode == 'TCP':
        channel.sendall(response)
        channel.close()
    else:
        listener.sendto(response, address)
    print(f'{mode} proxy port {port}: received expected SIP caller identity and returned 486.')
