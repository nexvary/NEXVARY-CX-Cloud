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
password = os.environ["QA_GATEWAY_PASSWORD"]
directory = Path(os.environ["QA_GATEWAY_TEST_DIR"])
nonce = secrets.token_hex(24)
accepted = 0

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
            ha1 = md5(f"{username}:{realm}:{password}")
            ha2 = md5(f"REGISTER:{uri}")
            expected = md5(f"{ha1}:{nonce}:{ha2}")
            authenticated = (
                fields.get("username") == username and fields.get("realm") == realm
                and fields.get("nonce") == nonce and fields.get("uri") == uri
                and hmac.compare_digest(fields.get("response", ""), expected)
            )
            if authenticated:
                status = "200 OK"
                contact = headers.get("contact", "")
                expiry = headers.get("expires", "3600")
                extra = [f"Contact: {contact}", f"Expires: {expiry}"] if contact else []
                if expiry != "0" and not re.search(r"(?:^|;)expires=0(?:;|$)", contact):
                    accepted += 1
                    (directory / "accepted").write_text(str(accepted))
            else:
                status, extra = "403 Forbidden", []

        destination = headers["to"]
        if ";tag=" not in destination:
            destination += ";tag=registrar-ci"
        response = "\r\n".join([
            f"SIP/2.0 {status}", f"Via: {headers['via']}", f"From: {headers['from']}",
            f"To: {destination}", f"Call-ID: {headers['call-id']}", f"CSeq: {headers['cseq']}",
            *extra, "Content-Length: 0", "", "",
        ])
        registrar.sendto(response.encode("ascii"), address)
