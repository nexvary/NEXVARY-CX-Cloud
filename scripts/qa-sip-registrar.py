"""Isolated Digest REGISTER fixture for the FreeSWITCH gateway test."""

import hashlib
import hmac
import os
from pathlib import Path
import re
import secrets
import socket


def md5(value: str) -> str:
    return hashlib.md5(value.encode(), usedforsecurity=False).hexdigest()


realm = "nexvary-ci"
username = "nexvary-gateway"
original_password = os.environ["QA_GATEWAY_PASSWORD"]
rotated_password = os.environ["QA_GATEWAY_ROTATED_PASSWORD"]
directory = Path(os.environ["QA_GATEWAY_TEST_DIR"])
nonce = secrets.token_hex(24)
registrations = set()
rejected = 0

with socket.socket(socket.AF_INET, socket.SOCK_DGRAM) as registrar:
    registrar.bind(("127.0.0.1", 5097))
    (directory / "ready").touch()
    while True:
        message, address = registrar.recvfrom(16384)
        text = message.decode("ascii", errors="replace")
        request, _, content = text.partition("\r\n")
        if not request.startswith("REGISTER "):
            continue
        headers = {}
        for line in content.split("\r\n"):
            if not line:
                break
            key, sep, value = line.partition(":")
            if sep:
                headers[key.lower()] = value.strip()
        needed = ("via", "from", "to", "call-id", "cseq")
        if not all(key in headers for key in needed):
            continue

        status = "401 Unauthorized"
        extra = [f'WWW-Authenticate: Digest realm="{realm}", nonce="{nonce}", algorithm=MD5']
        if "authorization" in headers:
            fields = {
                key.lower(): quoted or plain
                for key, quoted, plain in re.findall(r'(\w+)=(?:"([^"]*)"|([^,\s]+))', headers["authorization"])
            }
            uri = request.split()[1]
            transaction = (headers["call-id"], headers["cseq"])
            contact = headers.get("contact", "")
            expiry = headers.get("expires", "3600")
            unregistering = expiry == "0" or re.search(r"(?:^|;)expires=0(?:;|$)", contact) is not None
            # Rotate after the second distinct successful registration, which tests reuse.
            current = rotated_password if len(registrations) >= 2 else original_password
            allowed_passwords = (current,)
            if unregistering or transaction in registrations:
                allowed_passwords = (original_password, rotated_password)

            ha2 = md5(f"REGISTER:{uri}")
            expected_responses = [
                md5(f"{md5(f'{username}:{realm}:{password}')}:{nonce}:{ha2}")
                for password in allowed_passwords
            ]
            authenticated = (
                fields.get("username") == username and fields.get("realm") == realm
                and fields.get("nonce") == nonce and fields.get("uri") == uri
                and any(hmac.compare_digest(fields.get("response", ""), expected)
                        for expected in expected_responses)
            )
            if authenticated:
                status = "200 OK"
                extra = [f"Contact: {contact}", f"Expires: {expiry}"] if contact else []
                if not unregistering:
                    registrations.add(transaction)
                    (directory / "accepted").write_text(str(len(registrations)))
            else:
                status, extra = "403 Forbidden", []
                rejected += 1
                (directory / "rejected").write_text(str(rejected))

        destination = headers["to"]
        if ";tag=" not in destination:
            destination += ";tag=registrar-ci"
        response = "\r\n".join([
            f"SIP/2.0 {status}", f"Via: {headers['via']}", f"From: {headers['from']}",
            f"To: {destination}", f"Call-ID: {headers['call-id']}", f"CSeq: {headers['cseq']}",
            *extra, "Content-Length: 0", "", "",
        ])
        registrar.sendto(response.encode("ascii"), address)
