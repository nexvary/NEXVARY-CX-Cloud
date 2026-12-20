"""Synthetic two-page SIP renegotiation. No external route or customer media."""
import os
import re
import secrets
import subprocess
import sys
import tempfile
import time
from pathlib import Path

sys.path.insert(0, "scripts/qa-phase12")
from fax12 import Image, ImageSequence, fingerprint, pages

IMAGE = "ghcr.io/nexvary/nexvary-cx-freeswitch@sha256:68ea332636d6c6f5131cc23fb3db4408ff16ea5a92bfcb64feb1a1ea92b7dac8"


def docker(*args, data=None):
    return subprocess.check_output(["docker", *args], input=data, timeout=90).decode().strip()


def check(condition, message):
    if not condition:
        raise RuntimeError(message)


def run(accept, directory):
    mode = "true" if accept else "false"
    original = pages()[::1 if accept else -1]
    source = directory / "tx.tif"
    pdf = directory / "source.pdf"
    original[0].save(pdf, save_all=True, append_images=original[1:], resolution=204)
    subprocess.run(["php", str(Path(__file__).with_name("convert.php")), str(pdf), str(source)],
                   env={**os.environ, "APP_ENV": "testing"}, check=True, timeout=60)
    with Image.open(source) as rendered:
        original = [page.copy() for page in ImageSequence.Iterator(rendered)]
    check(len(original) == 2 and fingerprint(original[0]) != fingerprint(original[1]), "Invalid render")
    script = Path("scripts/queue-lab/switch.sh").read_text().replace("mod_xml_cdr", "mod_spandsp")
    script = script.replace('<action application="sleep" data="30000"/>', """<action application="set" data="fax_enable_t38=true"/>
<action application="set" data="fax_enable_t38_request=true"/>
<action application="set" data="fax_enable_t38_insist=false"/>
<action application="playback" data="silence_stream://1200"/>
<action application="rxfax" data="/tmp/rx.tif"/>""")
    cid = docker("run", "--network", "none", "-d", "-e", "CX_MANAGED_WEB_LAB=ephemeral",
                 "--entrypoint", "sh", IMAGE, "-c",
                 "while ! test -f /tmp/start; do sleep 1; done; exec sh /tmp/switch.sh")

    def fs(command):
        return docker("exec", cid, "sh", "-c", 'fs_cli -p "$(cat /tmp/esl)" -x "$1"', "sh", command)

    try:
        docker("cp", str(source), cid + ":/tmp/tx.tif")
        docker("exec", "-i", cid, "sh", "-c", "umask 077; cat >/tmp/esl", data=secrets.token_hex(32).encode())
        docker("exec", "-i", cid, "sh", "-c", "cat >/tmp/switch.sh; touch /tmp/start", data=script.encode())
        for _ in range(50):
            time.sleep(1)
            try:
                if fs("sofia status").count("RUNNING") >= 2:
                    break
            except subprocess.CalledProcessError:
                continue
        else:
            raise RuntimeError("SIP profiles unavailable")
        check(fs("module_exists mod_spandsp") == "true", "SpanDSP unavailable")
        fs("console loglevel debug")
        fs("sofia global siptrace on")
        job = fs("bgapi originate {send_silence_when_idle=-1,rtp_timer_name=soft,fax_enable_t38="
                 + mode + ",fax_enable_t38_insist=false,absolute_codec_string=PCMU}"
                 "sofia/external/8001@127.0.0.1:5081 &txfax(/tmp/tx.tif)")
        check(job.startswith("+OK Job-UUID:"), "Origination failed")
        time.sleep(4)
        for _ in range(70):
            if fs("show channels count").startswith("0 total"):
                break
            time.sleep(1)
        else:
            raise RuntimeError("Channels remain open")
        result = subprocess.run(["docker", "logs", cid], capture_output=True, check=True, timeout=20)
        trace = (result.stdout + result.stderr).decode(errors="replace")
        ports = set(re.findall(r"m=image ([1-9][0-9]*) udptl t38", trace))
        check("PCMU/8000" in trace, "No PCMU offer")
        check(len(ports) == (2 if accept else 1), "Unexpected image negotiation")
        check(("SIP/2.0 488" in trace) != accept, "Unexpected rejection")
        check("Fax successfully received." in trace and "Fax successfully sent." in trace
              and trace.count("Pages transferred: 2") == 2, "Incomplete transfer")
        docker("cp", cid + ":/tmp/rx.tif", str(directory))
        with Image.open(directory / "rx.tif") as received:
            check(received.n_frames == 2, "Wrong page count")
            for before, after in zip(original, ImageSequence.Iterator(received)):
                check(before.size == after.size, "Page dimensions changed")
                # SpanDSP inserts a station banner at the top and drops blank trailing rows.
                # Require every nonblank source pixel and preserve the order of both pages.
                w, h = before.size
                offset = 32
                check(before.crop((0, h-offset, w, h)).convert("L").getextrema() == (255, 255),
                      "Banner would truncate content")
                check(after.crop((0, 0, w, offset)).convert("L").getextrema() == (0, 255),
                      "Missing station banner")
                check(fingerprint(before.crop((0, 0, w, h-offset))) ==
                      fingerprint(after.crop((0, offset, w, h))), "Page content mismatch")
        print(job.split()[-1], "T.38" if accept else "488 / PCMU fallback", "PASS 2 pages, exact content below banner")
    finally:
        docker("rm", "-f", cid)


if __name__ == "__main__":
    for accepted in (True, False):
        with tempfile.TemporaryDirectory() as path:
            run(accepted, Path(path))
