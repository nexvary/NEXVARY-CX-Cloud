"""Strict MIME filter for the local authenticated MTA pipe. No network or files."""
from email import policy
from email.parser import BytesParser
import base64
import json
import re
import sys


def parse(raw):
    if not 0 < len(raw) <= 8_000_000:
        raise ValueError()
    message = BytesParser(policy=policy.strict).parsebytes(raw)
    if any(len(message.get_all(k, [])) != 1 for k in ('From', 'To', 'Message-ID')):
        raise ValueError()
    if any(k in message for k in ('Sender', 'Cc', 'Bcc', 'Resent-From', 'Resent-To')):
        raise ValueError()
    sender, target = message['From'], message['To']
    identity = str(message['Message-ID'])
    if len(sender.addresses) != 1 or len(target.addresses) != 1 or not re.fullmatch(
            r'<[a-zA-Z0-9._+-]{1,128}@[a-zA-Z0-9.-]{1,128}>', identity):
        raise ValueError()
    if message.get_content_type() != 'multipart/mixed':
        raise ValueError()
    parts = list(message.iter_parts())
    if len(parts) != 2 or parts[0].get_content_type() != 'text/plain' or parts[0].get_filename():
        raise ValueError()
    pdf = parts[1]
    if (pdf.get_content_type() != 'application/pdf' or pdf.get_content_disposition() != 'attachment'
            or pdf['Content-Transfer-Encoding'] != 'base64' or any(x.defects for x in message.walk())):
        raise ValueError()
    data = pdf.get_payload(decode=True)
    if not data.startswith(b'%PDF-') or len(data) > 5_000_000:
        raise ValueError()
    return dict(sender=sender.addresses[0].addr_spec, target=target.addresses[0].addr_spec,
                identity=identity, document=base64.b64encode(data).decode('ascii'))


if __name__ == '__main__':
    try:
        print(json.dumps(parse(sys.stdin.buffer.read(8_000_001))))
    except Exception:
        sys.exit(65)
