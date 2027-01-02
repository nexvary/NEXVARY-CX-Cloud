"""Single-use SMTP envelope and PDF verifier. Local socket only, no relay or file output."""
from email import policy
from email.parser import BytesParser
import socket
import sys

status, number = sys.argv[1:]
if status not in ('250', '451', '550') or not number.startswith('INV-'):
    raise ValueError('Unexpected fixture')
with socket.socket() as server:
    server.bind(('127.0.0.1', 0))
    server.listen(1)
    server.settimeout(15)
    print(server.getsockname()[1], flush=True)
    conn, _ = server.accept()
    with conn, conn.makefile('rb') as source:
        conn.settimeout(8)
        conn.sendall(b'220 localhost ESMTP\r\n')
        recipients = 0
        while True:
            line = source.readline(2048)
            if line.upper().startswith((b'EHLO ', b'HELO ', b'MAIL FROM:')):
                conn.sendall(b'250 localhost\r\n')
            elif line.strip() == b'RCPT TO:<invoice-owner@example.test>':
                recipients += 1
                conn.sendall(status.encode()+b' Synthetic reply\r\n')
                if status != '250':
                    # A rejected RCPT must never send a body. Keep the connection
                    # alive through RSET so the advertised reply remains observable.
                    while True:
                        follow = source.readline(2048)
                        if not follow or  follow.upper() == b'QUIT\r\n':
                            break
                        if follow.upper() != b'RSET\r\n':
                            raise ValueError('Unexpected activity after refusal')
                        conn.sendall(b'250 reset\r\n')
                    break
            elif line.upper() == b'DATA\r\n' and recipients == 1:
                conn.sendall(b'354 Send message\r\n')
                body = bytearray()
                while len(body) < 1024 * 1024:
                    part = source.readline(2048)
                    if part == b'.\r\n':
                        break
                    if not part:
                        raise EOFError()
                    body.extend(part[1:] if part.startswith(b'..') else part)
                else:
                    raise ValueError('Oversized mail')
                message = BytesParser(policy=policy.default).parsebytes(bytes(body))
                attachment, = message.iter_attachments()
                if attachment.get_content_type() != 'application/pdf' or attachment.get_filename() != 'invoice.pdf':
                    raise ValueError('Unexpected MIME')
                pdf = attachment.get_payload(decode=True)
                if not pdf.startswith(b'%PDF-') or not pdf.rstrip().endswith(b'%%EOF') or number.encode() not in pdf or b'0.36' not in pdf:
                    raise ValueError('Document does not match the issued invoice')
                if b'DejaVuSans' not in pdf or b'/ToUnicode' not in pdf:
                    raise ValueError('Missing embedded Arabic font or Unicode map')
                print('verified-invoice', flush=True)
                conn.sendall(b'250 Accepted\r\n')
                break
            else:
                raise ValueError('Unexpected command or recipient')
