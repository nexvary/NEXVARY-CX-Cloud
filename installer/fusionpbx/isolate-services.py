#!/usr/bin/env python3
"""Separate FreeSWITCH and the FusionPBX broker from the www-data process."""
import argparse
import os
from pathlib import Path
import pwd
import re
import subprocess
import tempfile

FS_USER = "nexvary-freeswitch"
FS_GROUP = "nexvary-freeswitch"
SECRET_GROUP = "nexvary-cx-fs-secrets"
BROKER_USER = "nexvary-cx-fusionpbx"
BROKER_GROUP = "nexvary-cx-fusionpbx"
DROPIN = Path("/etc/systemd/system/freeswitch.service.d/90-nexvary-identity.conf")
PBX = Path("/var/www/fusionpbx")
FS_CONFIG = Path("/etc/freeswitch")
POLICY = Path("/etc/nexvary")


def command(args, *, check=True):
    return subprocess.run(args, check=check, text=True, stdout=subprocess.PIPE,
                          stderr=subprocess.DEVNULL, timeout=60).stdout.strip()


def require_distinct_identities():
    names = ("www-data", FS_USER, BROKER_USER, "nexvary-cx-managed")
    users = [pwd.getpwnam(name) for name in names]
    if len({user.pw_uid for user in users}) != len(users):
        raise RuntimeError("Telephony service identities are not isolated.")
    if command(["id", "-Gn", FS_USER]).split() and "www-data" in command(["id", "-Gn", FS_USER]).split():
        raise RuntimeError("FreeSWITCH must not join the FusionPBX application group.")
    if SECRET_GROUP not in command(["id", "-Gn", FS_USER]).split():
        raise RuntimeError("The FreeSWITCH secret group is not assigned.")
    if SECRET_GROUP in command(["id", "-Gn", BROKER_USER]).split():
        raise RuntimeError("The FusionPBX broker must not access FreeSWITCH secrets.")


def freeswitch(command_text):
    script = ('require "/var/www/fusionpbx/resources/require.php"; '
              'event_socket::create(); echo event_socket::api($argv[1]);')
    return command(["runuser", "-u", "www-data", "--", "/usr/bin/php8.3",
                    "-d", "display_errors=0", "-r", script, "--", command_text])


def active_calls_zero():
    result = freeswitch("show calls count")
    if not re.fullmatch(r"0(?:\\s+total\\.)?", result):
        raise RuntimeError("FreeSWITCH has active calls; refusing the identity transition.")


def service_uid():
    pid = command(["systemctl", "show", "--property=MainPID", "--value", "freeswitch.service"])
    if not pid.isdigit() or int(pid) == 0:
        return None
    return os.stat(f"/proc/{pid}").st_uid


def write_atomic(path, content, mode=0o644):
    path.parent.mkdir(mode=0o755, parents=True, exist_ok=True)
    fd, temporary = tempfile.mkstemp(prefix=".nexvary-", dir=path.parent)
    try:
        os.fchmod(fd, mode)
        os.fchown(fd, 0, 0)
        with os.fdopen(fd, "wb", closefd=True) as stream:
            stream.write(content)
            stream.flush()
            os.fsync(stream.fileno())
        os.replace(temporary, path)
    except Exception:
        try:
            os.unlink(temporary)
        except FileNotFoundError:
            pass
        raise


def save_acls(paths):
    return {path: command(["getfacl", "--absolute-names", "--recursive", str(path)])
            for path in paths if path.exists()}


def restore_acls(saved):
    for index, (path, content) in enumerate(saved.items()):
        fd, temporary = tempfile.mkstemp(prefix=f"nexvary-acl-{index}-", dir="/run")
        try:
            os.fchmod(fd, 0o600)
            with os.fdopen(fd, "w", encoding="utf-8") as stream:
                stream.write(content)
            command(["setfacl", f"--restore={temporary}"])
        finally:
            try:
                os.unlink(temporary)
            except FileNotFoundError:
                pass


def apply_acl_tree(path, users):
    if not path.exists():
        return
    changes = ",".join(f"u:{user}:r-X" for user in users)
    defaults = ",".join(f"d:u:{user}:r-x" for user in users)
    command(["setfacl", "-R", "-m", changes, str(path)])
    command(["find", str(path), "-xdev", "-type", "d", "-exec",
             "setfacl", "-m", defaults, "{}", "+"])


def protect_policy_files():
    command(["setfacl", "-m", f"u:{BROKER_USER}:--x", str(POLICY)])
    for name in ("fusionpbx-domains.json", "fusionpbx-sofia.pub"):
        path = POLICY / name
        if path.is_file() and not path.is_symlink():
            command(["setfacl", "-m", f"u:{BROKER_USER}:r--", str(path)])


def apply(maintenance_approved):
    require_distinct_identities()
    active = command(["systemctl", "is-active", "freeswitch.service"], check=False) == "active"
    current_uid = service_uid()
    target_uid = pwd.getpwnam(FS_USER).pw_uid
    needs_restart = active and current_uid != target_uid
    if needs_restart and not maintenance_approved:
        raise RuntimeError("A maintenance-window approval is required for the FreeSWITCH identity change.")
    if needs_restart:
        active_calls_zero()
    original_exec = command(["systemctl", "show", "--property=ExecStart", "--value", "freeswitch.service"])
    if "/usr/bin/freeswitch" not in original_exec or "-ncwait" not in original_exec or "-nonat" not in original_exec:
        raise RuntimeError("The installed FreeSWITCH start command is outside the qualified service profile.")

    saved_acls = save_acls((FS_CONFIG, PBX))
    prior_dropin = DROPIN.read_bytes() if DROPIN.exists() and not DROPIN.is_symlink() else None
    prior_dropin_mode = DROPIN.stat().st_mode & 0o777 if prior_dropin is not None else None
    prior_key = Path("/etc/nexvary/fusionpbx-sofia.key")
    prior_key_stat = prior_key.stat(follow_symlinks=False)
    prior_key_group = prior_key_stat.st_gid
    prior_key_mode = prior_key_stat.st_mode & 0o777
    prior_outbound = Path("/etc/nexvary/fusionpbx-outbound.conf")
    outbound_metadata = None
    if prior_outbound.exists() and not prior_outbound.is_symlink():
        status = prior_outbound.stat(follow_symlinks=False)
        outbound_metadata = (status.st_gid, status.st_mode & 0o777)

    try:
        apply_acl_tree(FS_CONFIG, (FS_USER, BROKER_USER))
        apply_acl_tree(PBX, (BROKER_USER,))
        for cache in (Path("/var/cache/fusionpbx"), Path("/var/lib/fusionpbx/cache")):
            if cache.is_dir() and not cache.is_symlink():
                command(["setfacl", "-R", "-m", f"u:{BROKER_USER}:rwX", str(cache)])
                command(["find", str(cache), "-xdev", "-type", "d", "-exec",
                         "setfacl", "-m", f"d:u:{BROKER_USER}:rwx", "{}", "+"])
        protect_policy_files()
        secret_gid = __import__("grp").getgrnam(SECRET_GROUP).gr_gid
        os.chown(prior_key, 0, secret_gid)
        os.chmod(prior_key, 0o640)
        if prior_outbound.exists() and not prior_outbound.is_symlink():
            os.chown(prior_outbound, 0, secret_gid)
            os.chmod(prior_outbound, 0o640)

        override = (
            "[Service]\\n"
            f"User={FS_USER}\\n"
            f"Group={FS_GROUP}\\n"
            f"SupplementaryGroups={SECRET_GROUP}\\n"
            "ExecStart=\\n"
            "ExecStart=/usr/bin/freeswitch -ncwait -nonat\\n"
            "WorkingDirectory=/var/lib/freeswitch\\n"
            "RuntimeDirectory=freeswitch\\n"
            "RuntimeDirectoryMode=0750\\n"
            "StateDirectory=freeswitch\\n"
            "LogsDirectory=freeswitch\\n"
            "CacheDirectory=freeswitch\\n"
        ).encode()
        if current_uid != target_uid:
            write_atomic(DROPIN, override)
            command(["systemctl", "daemon-reload"])
            if active:
                command(["systemctl", "restart", "freeswitch.service"])
            else:
                command(["systemctl", "start", "freeswitch.service"])
        if service_uid() != target_uid:
            raise RuntimeError("FreeSWITCH did not start under its dedicated identity.")
        if pwd.getpwnam(FS_USER).pw_uid == pwd.getpwnam("www-data").pw_uid:
            raise RuntimeError("FreeSWITCH and FusionPBX still share an identity.")
    except Exception:
        try:
            if prior_dropin is None:
                DROPIN.unlink(missing_ok=True)
            else:
                write_atomic(DROPIN, prior_dropin, prior_dropin_mode or 0o644)
            command(["systemctl", "daemon-reload"], check=False)
            os.chown(prior_key, prior_key_stat.st_uid, prior_key_group)
            os.chmod(prior_key, prior_key_mode)
            if outbound_metadata and prior_outbound.exists():
                os.chown(prior_outbound, 0, outbound_metadata[0])
                os.chmod(prior_outbound, outbound_metadata[1])
            restore_acls(saved_acls)
            if active:
                command(["systemctl", "restart", "freeswitch.service"], check=False)
        except Exception:
            raise RuntimeError("Service isolation failed and automatic metadata restoration was incomplete.")
        raise


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--apply", action="store_true")
    parser.add_argument("--maintenance-window-approved", action="store_true")
    args = parser.parse_args()
    if os.geteuid() != 0:
        raise SystemExit(64)
    try:
        require_distinct_identities()
        if args.apply:
            apply(args.maintenance_window_approved)
        print("PASS: service identities and read-only ACL boundaries are valid.")
    except (OSError, KeyError, RuntimeError, subprocess.SubprocessError):
        raise SystemExit("Managed service isolation failed.")


if __name__ == "__main__":
    main()
