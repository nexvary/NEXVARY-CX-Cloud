"""Receive one synthetic voicemail on an ephemeral loopback port. Never relay or save mail."""
import hashlib
import socket
from email import policy
from email.parser import BytesParser

with socket.socket() as listener:
    listener.bind(("127.0.0.1", 0))
    listener.listen(1)
    listener.settimeout(10)
    print(listener.getsockname()[1], flush=True)
    connection, _ = listener.accept()
    with connection, connection.makefile("rb") as source:
        connection.settimeout(5)
        connection.sendall(b"220 localhost ESMTP\r\n")
        recipients = []
        while True:
            line = source.readline(1024)
            if line.startswith(b"RCPT TO:"):
                recipients.append(line.strip())
            elif line == b"DATA\r\n":
                if recipients != [b"RCPT TO:<mailbox-owner@example.test>"]:
                    raise ValueError("Unexpected envelope")
                connection.sendall(b"354 Send data\r\n")
                message = bytearray()
                # 120 s at 8 kHz mono PCM16 plus base64 line breaks and MIME headers.
                while len(message) < 3 * 1024 * 1024:
                    part = source.readline(1024)
                    if part == b".\r\n":
                        break
                    if not part:
                        raise EOFError()
                    message.extend(part[1:] if part.startswith(b"..") else part)
                else:
                    raise ValueError("Oversized mail")
                mail = BytesParser(policy=policy.default).parsebytes(bytes(message))
                attachment, = mail.iter_attachments()
                if attachment.get_filename() != "voicemail.wav" or attachment.get_content_type() != "audio/wav":
                    raise ValueError("Unexpected MIME attachment")
                print(hashlib.sha256(attachment.get_payload(decode=True)).hexdigest(), flush=True)
                connection.sendall(b"250 Accepted\r\n")
                break
            elif not line.startswith((b"EHLO ", b"HELO ", b"MAIL FROM:")):
                raise ValueError("Unexpected command")
            connection.sendall(b"250 localhost\r\n")
