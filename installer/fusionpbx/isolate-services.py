#!/usr/bin/env python3
"""Separate FreeSWITCH and the FusionPBX broker from the www-data process."""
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
SOFIA_KEY = POLICY / "fusionpbx-sofia.key"
OUTBOUND = POLICY / "fusionpbx-outbound.conf"


def command(args, *, check=True):
    return subprocess.run(args, check=check, text=True, stdout=subprocess.PIPE,
                          stderr=subprocess.DEVNULL, timeout=60).stdout.strip()


def require_distinct_identities():
    names = ("www-data", FS_USER, BROKER_USER, "nexvary-cx-managed")
    users = [pwd.getpwnam(name) for name in names]
    if len({user.pw_uid for user in users}) != len(users):
        raise RuntimeError("Telephony service identities are not isolated.")
    fs_groups = command(["id", "-Gn", FS_USER]).split()
    broker_groups = command(["id", "-Gn", BROKER_USER]).split()
    if "www-data" in fs_groups:
        raise RuntimeError("FreeSWITCH must not join the FusionPBX application group.")
    if SECRET_GROUP not in fs_groups:
        raise RuntimeError("The FreeSWITCH secret group is not assigned.")
    if SECRET_GROUP in broker_groups:
        raise RuntimeError("The FusionPBX broker must not access FreeSWITCH secrets.")


def service_uid():
    pid = command(["systemctl", "show", "--property=MainPID", "--value", "freeswitch.service"])
    if not pid.isdigit() or int(pid) == 0:
        return None
    return os.stat(f"/proc/{pid}").st_uid


def save_acls(paths):
    return {path: command(["getfacl", "--absolute-names", "--recursive", str(path)])
            for path in paths if path.exists()}


def restore_acls(saved):
    for index, content in enumerate(saved.values()):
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
    command(["setfacl", "-m", f"u:{FS_USER}:--x,u:{BROKER_USER}:--x", str(POLICY)])
    for name in ("fusionpbx-domains.json", "fusionpbx-sofia.pub"):
        path = POLICY / name
        if path.is_file() and not path.is_symlink():
            command(["setfacl", "-m", f"u:{BROKER_USER}:r--", str(path)])


def write_atomic(path, content, mode=0o644):
    path.parent.mkdir(mode=0o755, parents=True, exist_ok=True)
    fd, temporary = tempfile.mkstemp(prefix=".nexvary-", dir=path.parent)
    try:
        os.fchown(fd, 0, 0)
        os.fchmod(fd, mode)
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


def apply(maintenance_approved):
    require_distinct_identities()
    active = command(["systemctl", "is-active", "freeswitch.service"], check=False) == "active"
    current_uid = service_uid()
    target_uid = pwd.getpwnam(FS_USER).pw_uid
    needs_identity_change = current_uid != target_uid
    if needs_identity_change and not maintenance_approved:
        raise RuntimeError("A maintenance-window approval is required for the FreeSWITCH identity change.")
    if needs_identity_change and active:
        result = command(["runuser", "-u", "www-data", "--", "/usr/bin/php8.3",
                          "-d", "display_errors=0", "-r",
                          'require "/var/www/fusionpbx/resources/require.php"; event_socket::create(); echo event_socket::api("show calls count");'])
        if not re.fullmatch(r"0(?:\s+total\.)?", result):
            raise RuntimeError("FreeSWITCH has active calls; refusing the identity transition.")
    original_exec = command(["systemctl", "show", "--property=ExecStart", "--value", "freeswitch.service"])
    if "/usr/bin/freeswitch" not in original_exec or "-ncwait" not in original_exec or "-nonat" not in original_exec:
        raise RuntimeError("The installed FreeSWITCH start command is outside the qualified service profile.")

    acl_paths = (FS_CONFIG, PBX, POLICY, SOFIA_KEY, OUTBOUND)
    saved_acls = save_acls(acl_paths)
    if DROPIN.exists() and DROPIN.is_symlink():
        raise RuntimeError("The FreeSWITCH identity drop-in must not be a symbolic link.")
    prior_dropin = DROPIN.read_bytes() if DROPIN.exists() else None
    prior_dropin_stat = DROPIN.stat(follow_symlinks=False) if prior_dropin is not None else None
    if prior_dropin_stat is not None and not __import__("stat").S_ISREG(prior_dropin_stat.st_mode):
        raise RuntimeError("The FreeSWITCH identity drop-in must be a regular file.")
    prior_dropin_mode = prior_dropin_stat.st_mode & 0o777 if prior_dropin_stat is not None else None
    key_stat = SOFIA_KEY.stat(follow_symlinks=False)
    if not __import__("stat").S_ISREG(key_stat.st_mode):
        raise RuntimeError("The Sofia key must be a regular file.")
    key_metadata = (key_stat.st_uid, key_stat.st_gid, key_stat.st_mode & 0o777)
    outbound_stat = OUTBOUND.stat(follow_symlinks=False) if OUTBOUND.exists() else None
    if outbound_stat is not None and not __import__("stat").S_ISREG(outbound_stat.st_mode):
        raise RuntimeError("The outbound admission file must be a regular file.")
    outbound_metadata = ((outbound_stat.st_uid, outbound_stat.st_gid, outbound_stat.st_mode & 0o777)
                         if outbound_stat else None)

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
        command(["setfacl", "-b", str(SOFIA_KEY)])
        os.chown(SOFIA_KEY, 0, secret_gid)
        os.chmod(SOFIA_KEY, 0o640)
        if OUTBOUND.exists() and not OUTBOUND.is_symlink():
            command(["setfacl", "-b", str(OUTBOUND)])
            os.chown(OUTBOUND, 0, secret_gid)
            os.chmod(OUTBOUND, 0o640)

        if needs_identity_change:
            override = (
                "[Service]\n"
                f"User={FS_USER}\n"
                f"Group={FS_GROUP}\n"
                f"SupplementaryGroups={SECRET_GROUP}\n"
                "ExecStart=\n"
                "ExecStart=/usr/bin/freeswitch -ncwait -nonat\n"
                "WorkingDirectory=/var/lib/freeswitch\n"
                "RuntimeDirectory=freeswitch\n"
                "RuntimeDirectoryMode=0750\n"
                "StateDirectory=freeswitch\n"
                "LogsDirectory=freeswitch\n"
                "CacheDirectory=freeswitch\n"
            ).encode()
            write_atomic(DROPIN, override)
            command(["systemctl", "daemon-reload"])
            command(["systemctl", "restart" if active else "start", "freeswitch.service"])
        if service_uid() != target_uid:
            raise RuntimeError("FreeSWITCH did not start under its dedicated identity.")
    except Exception:
        try:
            if prior_dropin is None:
                DROPIN.unlink(missing_ok=True)
            else:
                write_atomic(DROPIN, prior_dropin, prior_dropin_mode or 0o644)
            command(["systemctl", "daemon-reload"], check=False)
            os.chown(SOFIA_KEY, *key_metadata[:2])
            os.chmod(SOFIA_KEY, key_metadata[2])
            if outbound_metadata and OUTBOUND.exists():
                os.chown(OUTBOUND, *outbound_metadata[:2])
                os.chmod(OUTBOUND, outbound_metadata[2])
            restore_acls(saved_acls)
            if active:
                command(["systemctl", "restart", "freeswitch.service"], check=False)
        except Exception:
            raise RuntimeError("Service isolation failed and automatic metadata restoration was incomplete.")
        raise


def main():
    import argparse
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
