#!/usr/bin/env python3
"""Provision CX telephony without placing secrets in FusionPBX-writable files."""
import grp
import hashlib
import hmac
import os
from pathlib import Path
import pwd
import re
import secrets
import stat
import subprocess
import sys
import tempfile
from urllib.parse import urlsplit
import xml.etree.ElementTree as ET

POLICY = Path("/etc/nexvary")
APP_ENV = Path("/srv/nexvary-cx-managed/.env")
APP_USER = "nexvary-cx-managed"
CONFIG = Path("/etc/freeswitch/autoload_configs")
SPOOL = Path("/var/spool/nexvary-cx-cdr")
PBX = Path("/var/www/fusionpbx")
FS_USER = "nexvary-freeswitch"
FS_GROUP = "nexvary-freeswitch"
SECRET_GROUP = "nexvary-cx-fs-secrets"
BROKER_USER = "nexvary-cx-fusionpbx"
DROPIN = Path("/etc/systemd/system/freeswitch.service.d/90-nexvary-identity.conf")
CDR_INCLUDE = POLICY / "fusionpbx-cdr.xml"
CDR_TEMPLATE = Path("/usr/share/examples/fusionpbx/resources/templates/conf/autoload_configs/xml_cdr.conf.xml")
CDR_SOURCE_TEMPLATE = PBX / "app/switch/resources/conf/autoload_configs/xml_cdr.conf.xml"
CDR_MARKER = '<X-PRE-PROCESS cmd="include" data="/etc/nexvary/fusionpbx-cdr.xml"/>'
PRELOAD = CONFIG / "pre_load_modules.conf.xml"


def trusted(path, directory=False):
    status = path.lstat()
    kind = stat.S_ISDIR(status.st_mode) if directory else stat.S_ISREG(status.st_mode)
    if status.st_uid != 0 or status.st_mode & 0o022 or not kind:
        raise RuntimeError("Unsafe telephony policy path.")
    return status


def read_regular(path):
    status = path.lstat()
    if not stat.S_ISREG(status.st_mode):
        raise RuntimeError("Unsafe telephony configuration file.")
    with path.open("rb") as stream:
        return stream.read()


def write(path, content, mode, gid, uid=0):
    fd, temporary = tempfile.mkstemp(prefix=".nexvary-", dir=path.parent)
    try:
        os.fchown(fd, uid, gid)
        os.fchmod(fd, mode)
        with os.fdopen(fd, "wb", closefd=True) as stream:
            stream.write(content)
            stream.flush()
            os.fsync(stream.fileno())
        os.replace(temporary, path)
        directory = os.open(path.parent, os.O_RDONLY | getattr(os, "O_DIRECTORY", 0))
        try:
            os.fsync(directory)
        finally:
            os.close(directory)
    except Exception:
        try:
            os.unlink(temporary)
        except FileNotFoundError:
            pass
        raise


def capture(path):
    try:
        status = path.lstat()
    except FileNotFoundError:
        return None
    if stat.S_ISLNK(status.st_mode) or not (stat.S_ISREG(status.st_mode) or stat.S_ISDIR(status.st_mode)):
        raise RuntimeError("Unsafe path in telephony transaction.")
    xattrs = {}
    for name in os.listxattr(path, follow_symlinks=False):
        xattrs[name] = os.getxattr(path, name, follow_symlinks=False)
    return {
        "mode": stat.S_IMODE(status.st_mode), "uid": status.st_uid, "gid": status.st_gid,
        "directory": stat.S_ISDIR(status.st_mode),
        "content": None if stat.S_ISDIR(status.st_mode) else read_regular(path),
        "xattrs": xattrs,
    }


def restore(path, before):
    if before is None:
        if path.is_dir() and not path.is_symlink():
            path.rmdir()
        else:
            path.unlink(missing_ok=True)
        return
    if before["directory"]:
        path.mkdir(mode=before["mode"], parents=True, exist_ok=True)
    else:
        write(path, before["content"], before["mode"], before["gid"], before["uid"])
    os.chown(path, before["uid"], before["gid"], follow_symlinks=False)
    os.chmod(path, before["mode"], follow_symlinks=False)
    current = set(os.listxattr(path, follow_symlinks=False))
    for name in current - set(before["xattrs"]):
        os.removexattr(path, name, follow_symlinks=False)
    for name, value in before["xattrs"].items():
        os.setxattr(path, name, value, follow_symlinks=False)


def app_configuration(original):
    keys = ("APP_URL", "NEXVARY_CDR_SECRET", "NEXVARY_OUTBOUND_ADMISSION_SECRET", "NEXVARY_OUTBOUND_ADMISSION_URL")
    values = {}
    for key in keys:
        lines = re.findall(r"^" + key + r"=(.*)$", original, re.M)
        if len(lines) > 1:
            raise RuntimeError("Duplicated telephony setting.")
        if lines:
            values[key] = lines[0].strip().strip('"\'')
    url = values.get("APP_URL", "").rstrip("/")
    host = urlsplit(url).netloc
    if not re.fullmatch(r"https://[A-Za-z0-9.-]+", url) or "." not in host:
        raise RuntimeError("Managed telephony requires a verified HTTPS application URL.")
    for key in keys[1:3]:
        if key not in values:
            values[key] = secrets.token_hex(32)
            original += f"\n{key}={values[key]}\n"
        if not re.fullmatch(r"[A-Za-z0-9._~-]{32,128}", values[key]):
            raise RuntimeError("Unsupported telephony credential format.")
    if keys[3] not in values:
        original += f"\n{keys[3]}={url}\n"
    elif values[keys[3]].rstrip("/") != url:
        raise RuntimeError("Outbound admission URL differs from the installed service.")
    return original, url, values[keys[1]], values[keys[2]]


def validate_existing_cdr(previous, endpoint):
    if b"<!DOCTYPE" in previous.upper() or b"<!ENTITY" in previous.upper():
        raise RuntimeError("Unsupported CDR configuration.")
    tree = ET.fromstring(previous)
    settings = tree.find("settings")
    if tree.get("name") != "xml_cdr.conf" or settings is None:
        raise RuntimeError("Unsupported CDR configuration.")
    params = {}
    for item in settings.findall("param"):
        key = item.get("name", "").lower()
        if key in params:
            raise RuntimeError("Duplicate FreeSWITCH CDR settings.")
        params[key] = item
    if ("url" in params and params["url"].get("value") not in ("", endpoint)
            or "log-dir" not in params
            or any(params[name].get("value", "").lower() not in ("false", "no", "0", "")
                   for name in ("rotate", "log-b-leg") if name in params)):
        raise RuntimeError("The existing FusionPBX CDR transport requires separate migration.")


def cdr_fragment(url, secret):
    settings = ET.Element("settings")
    endpoint = url + "/webhooks/freeswitch/cdr"
    entries = {
        "url": endpoint, "cred": "nexvary-managed-cdr:" + secret, "auth-scheme": "basic",
        "enable-cacert-check": "true", "enable-ssl-verifyhost": "true",
        "log-http-and-disk": "true", "err-log-dir": str(SPOOL), "retries": "2",
        "delay": "1", "timeout": "3",
    }
    for key, value in entries.items():
        ET.SubElement(settings, "param", {"name": key, "value": value})
    return b"\n".join(ET.tostring(node, encoding="utf-8") for node in list(settings)) + b"\n"


def cdr_template(original):
    if b"<!DOCTYPE" in original.upper() or b"<!ENTITY" in original.upper():
        raise RuntimeError("Unsafe FusionPBX CDR template.")
    try:
        root = ET.fromstring(original)
    except ET.ParseError as error:
        raise RuntimeError("Invalid FusionPBX CDR template.") from error
    if root.get("name") != "xml_cdr.conf" or root.find("settings") is None:
        raise RuntimeError("Unsupported FusionPBX CDR template.")
    if len(re.findall(re.escape(CDR_MARKER), original.decode(), re.I)) > 1:
        raise RuntimeError("Duplicate CX CDR include in FusionPBX template.")
    # The FusionPBX 5.6.8 writer reads this protected template each time it
    # recreates the active file. It writes no CX credential into that file.
    text = original.decode()
    uncommented = re.sub(r"<!--.*?-->", "", text, flags=re.S)
    if re.search(r"<param\s+name=[\x22\x27](?:url|cred)[\x22\x27]", uncommented, re.I):
        raise RuntimeError("The FusionPBX CDR template already owns an HTTP credential.")
    if CDR_MARKER not in text:
        text, count = re.subn(r"(<settings\b[^>]*>)", r"\1\n    " + CDR_MARKER, text, count=1, flags=re.I)
        if count != 1:
            raise RuntimeError("Could not add the protected CX CDR include.")
    ET.fromstring(text)
    return text.encode()


def fusionpbx_generator_source(original):
    """Add the missing 5.6.8 global import without replacing its native writer."""
    start = original.find(b"if (!function_exists('xml_cdr_conf_xml')) {")
    end = original.find(b"if (!function_exists('save_sip_profile_xml')) {", start + 1)
    if start < 0 or end < 0:
        raise RuntimeError("Unsupported FusionPBX XML CDR generator source.")
    function = original[start:end]
    signature = b"function xml_cdr_conf_xml() {"
    if signature not in function or b'fopen($switch_configuration_dir . "/autoload_configs/xml_cdr.conf.xml","w")' not in function:
        raise RuntimeError("Unsupported FusionPBX XML CDR generator source.")
    if re.search(rb"function xml_cdr_conf_xml\(\) \{\s*global \$settings;", function):
        return original
    patched_function = function.replace(signature, signature + b"\n\t\tglobal $settings;", 1)
    return original[:start] + patched_function + original[end:]


def preload_config(previous):
    if previous is None:
        root = ET.Element("configuration", {
            "name": "pre_load_modules.conf",
            "description": "NEXVARY managed modules",
        })
        modules = ET.SubElement(root, "modules")
        ET.SubElement(modules, "load", {"module": "mod_xml_cdr"})
        return ET.tostring(root, encoding="utf-8") + b"\n"
    if b"<!DOCTYPE" in previous.upper() or b"<!ENTITY" in previous.upper():
        raise RuntimeError("Unsafe FreeSWITCH pre-load configuration.")
    root = ET.fromstring(previous)
    if root.get("name") != "pre_load_modules.conf":
        raise RuntimeError("Unsupported FreeSWITCH pre-load configuration.")
    modules = root.find("modules")
    if modules is None:
        modules = ET.SubElement(root, "modules")
    found = [node for node in modules.findall("load") if node.get("module") == "mod_xml_cdr"]
    if len(found) > 1:
        raise RuntimeError("Duplicate mod_xml_cdr pre-load entries.")
    if not found:
        ET.SubElement(modules, "load", {"module": "mod_xml_cdr"})
    return ET.tostring(root, encoding="utf-8") + b"\n"


def freeswitch(command_text):
    script = ('require "/var/www/fusionpbx/resources/require.php"; '
              'event_socket::create(); echo event_socket::api($argv[1]);')
    return subprocess.check_output(["runuser", "-u", "www-data", "--", "/usr/bin/php8.3",
                                    "-d", "display_errors=0", "-r", script, "--", command_text],
                                   cwd=PBX, timeout=12, stderr=subprocess.DEVNULL).decode().strip()


def active_calls_zero():
    result = freeswitch("show calls count")
    if not re.fullmatch(r"0(?:\s+total\.)?", result):
        raise RuntimeError("FreeSWITCH has active calls; refusing the identity transition.")


def service_user():
    pid = subprocess.check_output(["systemctl", "show", "--property=MainPID", "--value", "freeswitch.service"],
                                  text=True, stderr=subprocess.DEVNULL, timeout=8).strip()
    if not pid.isdigit() or int(pid) == 0:
        return None
    return os.stat(f"/proc/{pid}").st_uid


def activate_identity(approved):
    user = pwd.getpwnam(FS_USER)
    broker = pwd.getpwnam(BROKER_USER)
    web = pwd.getpwnam("www-data")
    app = pwd.getpwnam(APP_USER)
    if len({user.pw_uid, broker.pw_uid, web.pw_uid, app.pw_uid}) != 4:
        raise RuntimeError("Telephony service identities are not isolated.")
    if "www-data" in subprocess.check_output(["id", "-Gn", FS_USER], text=True).split():
        raise RuntimeError("FreeSWITCH must not join the FusionPBX application group.")
    if SECRET_GROUP not in subprocess.check_output(["id", "-Gn", FS_USER], text=True).split():
        raise RuntimeError("The FreeSWITCH secret group is not assigned.")
    if SECRET_GROUP in subprocess.check_output(["id", "-Gn", BROKER_USER], text=True).split():
        raise RuntimeError("The FusionPBX broker must not access FreeSWITCH secrets.")
    running_uid = service_user()
    if running_uid == user.pw_uid:
        return False
    if not approved:
        raise RuntimeError("A maintenance-window approval is required for the FreeSWITCH identity change.")
    if running_uid is not None:
        active_calls_zero()
    exec_start = subprocess.check_output(["systemctl", "show", "--property=ExecStart", "--value", "freeswitch.service"],
                                         text=True, stderr=subprocess.DEVNULL, timeout=8)
    if "/usr/bin/freeswitch" not in exec_start or "-ncwait" not in exec_start or "-nonat" not in exec_start:
        raise RuntimeError("The installed FreeSWITCH start command is outside the qualified service profile.")
    override = ("[Service]\n"
                f"User={FS_USER}\nGroup={FS_GROUP}\nSupplementaryGroups={SECRET_GROUP}\n"
                "ExecStart=\nExecStart=/usr/bin/freeswitch -ncwait -nonat\n"
                "WorkingDirectory=/var/lib/freeswitch\nRuntimeDirectory=freeswitch\n"
                "RuntimeDirectoryMode=0750\nStateDirectory=freeswitch\nLogsDirectory=freeswitch\n"
                "CacheDirectory=freeswitch\n").encode()
    DROPIN.parent.mkdir(mode=0o755, parents=True, exist_ok=True)
    write(DROPIN, override, 0o644, 0)
    subprocess.run(["systemctl", "daemon-reload"], check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, timeout=20)
    try:
        subprocess.run(["systemctl", "restart", "freeswitch.service"], check=True,
                       stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, timeout=180)
        if service_user() != user.pw_uid:
            raise RuntimeError("FreeSWITCH did not start under its dedicated identity.")
        return True
    except Exception:
        DROPIN.unlink(missing_ok=True)
        subprocess.run(["systemctl", "daemon-reload"], check=False, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, timeout=20)
        subprocess.run(["systemctl", "restart", "freeswitch.service"], check=False,
                       stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, timeout=180)
        raise


def provision(group, maintenance_approved=False):
    grp.getgrnam(group)  # Keep the existing command-line group compatibility check.
    switch_group = grp.getgrnam(FS_GROUP)
    secret_group = grp.getgrnam(SECRET_GROUP)
    reader = pwd.getpwnam(APP_USER)
    trusted(POLICY, True)
    trusted(APP_ENV)
    config_status = CONFIG.lstat()
    if not stat.S_ISDIR(config_status.st_mode) or config_status.st_uid != pwd.getpwnam("www-data").pw_uid \
            or config_status.st_mode & 0o002 or config_status.st_mode & 0o770 != 0o770:
        raise RuntimeError("FusionPBX configuration directory does not match the verified writable group profile.")
    pbx_status = PBX.lstat()
    if not stat.S_ISDIR(pbx_status.st_mode):
        raise RuntimeError("FusionPBX source directory is unsafe.")
    previous_env = read_regular(APP_ENV)
    env, url, cdr_secret, admission_secret = app_configuration(previous_env.decode())
    active_cdr = CONFIG / "xml_cdr.conf.xml"
    active_status = active_cdr.lstat()
    if not stat.S_ISREG(active_status.st_mode) or active_status.st_uid != pwd.getpwnam("www-data").pw_uid:
        raise RuntimeError("FusionPBX CDR configuration is not owned by the expected writer.")
    active_before = capture(active_cdr)
    old_cdr = active_before["content"]
    validate_existing_cdr(old_cdr, url + "/webhooks/freeswitch/cdr")
    loaded = freeswitch("module_exists mod_xml_cdr")
    if loaded not in ("true", "false") or not os.access("/usr/bin/curl", os.X_OK):
        raise RuntimeError("Required FreeSWITCH modules are unavailable.")

    generator_source = PBX / "resources/switch.php"
    generator_source_before = capture(generator_source)
    compatible_generator_source = fusionpbx_generator_source(generator_source_before["content"])
    template_dirs = []
    cursor = CDR_TEMPLATE.parent
    missing = []
    while not cursor.exists():
        missing.append(cursor)
        cursor = cursor.parent
    trusted(cursor, True)
    template_before = capture(CDR_TEMPLATE) if CDR_TEMPLATE.exists() else None
    template_source = read_regular(CDR_TEMPLATE) if template_before else read_regular(CDR_SOURCE_TEMPLATE)
    template = cdr_template(template_source)
    sidecar_before = capture(CDR_INCLUDE)
    preload_before = capture(PRELOAD) if PRELOAD.exists() else None
    preload_source = read_regular(PRELOAD) if preload_before else None
    spool_before = {path: capture(path) for path in (SPOOL, SPOOL / "rejected")}
    env_before = capture(APP_ENV)
    outbound = POLICY / "fusionpbx-outbound.conf"
    outbound_before = capture(outbound)
    marker = POLICY / "fusionpbx-outbound.ready"
    marker_before = capture(marker) if marker.exists() else None
    key = POLICY / "fusionpbx-sofia.key"
    key_before = capture(key)
    changes = False
    transitioned = False
    try:
        for directory in reversed(missing):
            directory.mkdir(mode=0o755)
            os.chown(directory, 0, 0)
            os.chmod(directory, 0o755)
            template_dirs.append((directory, None))
        transitioned = activate_identity(maintenance_approved)
        if compatible_generator_source != generator_source_before["content"]:
            write(generator_source, compatible_generator_source, generator_source_before["mode"],
                  generator_source_before["gid"], generator_source_before["uid"])
        # FusionPBX continues to own its active generated XML. The immutable
        # root template preserves a reference to this private CX-only include.
        write(CDR_TEMPLATE, template, 0o644, 0)
        write(CDR_INCLUDE, cdr_fragment(url, cdr_secret), 0o640, secret_group.gr_gid)
        write(PRELOAD, preload_config(preload_source), 0o644, switch_group.gr_gid)

        for path in (SPOOL, SPOOL / "rejected"):
            if not path.exists():
                path.mkdir(mode=0o2770, parents=True, exist_ok=True)
                os.chown(path, 0, switch_group.gr_gid)
            status = path.lstat()
            if not stat.S_ISDIR(status.st_mode) or stat.S_ISLNK(status.st_mode) or status.st_uid != 0:
                raise RuntimeError("Unsafe CDR spool.")
            os.chown(path, 0, switch_group.gr_gid)
            os.chmod(path, 0o2770)
            subprocess.run(["setfacl", "-m", f"u:{reader.pw_uid}:rwx,d:u:{reader.pw_uid}:rwx", str(path)],
                           check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)

        sofia_key_status = key.lstat()
        if not stat.S_ISREG(sofia_key_status.st_mode) or sofia_key_status.st_uid != 0:
            raise RuntimeError("The Sofia private key is not root-owned.")
        os.chown(key, 0, secret_group.gr_gid)
        os.chmod(key, 0o640)
        token = hmac.new(admission_secret.encode(), b"fusionpbx-outbound-dispatch", hashlib.sha256).hexdigest()
        outbound_content = (f'url = "{url}/webhooks/freeswitch/outbound-admission"\n'
                            f'user = "nexvary-outbound:{token}"\n').encode()
        write(outbound, outbound_content, 0o640, secret_group.gr_gid)
        write(APP_ENV, env.encode(), 0o640, reader.pw_gid, reader.pw_uid)
        # Invoke FusionPBX 5.6.8's own generator, which reads the protected
        # template and recreates xml_cdr.conf.xml as www-data.
        generator = ('require "/var/www/fusionpbx/resources/require.php"; '
                     'xml_cdr_conf_xml();')
        subprocess.run(["runuser", "-u", "www-data", "--", "/usr/bin/php8.3",
                        "-d", "display_errors=0", "-r", generator],
                       cwd=PBX, check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, timeout=30)
        rendered = read_regular(active_cdr)
        if CDR_MARKER.encode() not in rendered or cdr_secret.encode() in rendered:
            raise RuntimeError("FusionPBX regenerated an unsafe CX CDR configuration.")
        ET.fromstring(rendered)
        if not freeswitch("reloadxml").startswith("+OK"):
            raise RuntimeError("Could not reload the regenerated FusionPBX XML.")
        if loaded == "false":
            result = freeswitch("load mod_xml_cdr")
            if not result.startswith("+OK"):
                raise RuntimeError("Could not load the native CDR sender.")
        if freeswitch("module_exists mod_xml_cdr") != "true":
            raise RuntimeError("The native CDR sender is not available.")
        write(marker, b"", 0o644, 0)
        changes = True
    except Exception:
        # Restore exact file contents, ownership, mode, ACL and xattrs for all
        # transaction-owned files and directories. Active FusionPBX XML is
        # restored with the same metadata after a failed native regeneration.
        for path, before in (
            (marker, marker_before), (outbound, outbound_before), (APP_ENV, env_before),
            (key, key_before), (PRELOAD, preload_before), (CDR_INCLUDE, sidecar_before),
            (CDR_TEMPLATE, template_before), (generator_source, generator_source_before),
        ):
            try:
                restore(path, before)
            except FileNotFoundError:
                pass
        try:
            restore(active_cdr, active_before)
        except Exception:
            pass
        for path, before in reversed(list(spool_before.items())):
            try:
                restore(path, before)
            except FileNotFoundError:
                pass
        for path, before in reversed(template_dirs):
            try:
                restore(path, before)
            except (FileNotFoundError, OSError):
                pass
        try:
            freeswitch("reloadxml")
            if loaded == "true":
                freeswitch("reload mod_xml_cdr")
            elif freeswitch("module_exists mod_xml_cdr") == "true":
                freeswitch("unload mod_xml_cdr")
        except subprocess.SubprocessError:
            pass
        if transitioned:
            try:
                DROPIN.unlink(missing_ok=True)
                subprocess.run(["systemctl", "daemon-reload"], check=False,
                               stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, timeout=20)
                subprocess.run(["systemctl", "restart", "freeswitch.service"], check=False,
                               stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, timeout=180)
            except (OSError, subprocess.SubprocessError):
                pass
        raise


if __name__ == "__main__":
    os.umask(0o077)
    if os.geteuid() != 0 or len(sys.argv) not in (2, 3):
        raise SystemExit(64)
    approved = len(sys.argv) == 3 and sys.argv[2] == "--maintenance-window-approved"
    try:
        provision(sys.argv[1], approved)
    except (OSError, RuntimeError, ValueError, subprocess.SubprocessError, ET.ParseError):
        # Native output and credential-bearing files are never logged.
        raise SystemExit("Managed telephony provisioning failed.")
