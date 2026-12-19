#!/usr/bin/env python3
"""Separate FreeSWITCH and the FusionPBX broker from the www-data process."""
import os
from pathlib import Path
import pwd
import re
import stat
import subprocess
import tempfile
import fcntl
import time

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
FUSIONPBX_CONFIG = Path("/etc/fusionpbx/config.conf")
FUSIONPBX_CACHES = (Path("/var/cache/fusionpbx"), Path("/var/lib/fusionpbx/cache"))
LOCK_PATH = Path("/run/nexvary/telephony.lock")


def command(args, *, check=True):
    try:
        result = subprocess.run(args, check=False, text=True, stdout=subprocess.PIPE,
                                stderr=subprocess.DEVNULL, timeout=60)
    except subprocess.TimeoutExpired as error:
        raise RuntimeError(f"{Path(args[0]).name} timed out.") from error
    if check and result.returncode:
        raise RuntimeError(f"{Path(args[0]).name} failed with exit {result.returncode}.")
    return result.stdout.strip()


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


def wait_for_service_identity(expected_uid, timeout=10):
    """Wait until systemd has finished activation and the service has its final UID."""
    deadline = time.monotonic() + timeout
    observed_uid = None
    state = "unknown"
    while time.monotonic() < deadline:
        state = command(["systemctl", "is-active", "freeswitch.service"], check=False)
        observed_uid = service_uid()
        if state == "active" and observed_uid == expected_uid:
            return
        if state in ("inactive", "failed"):
            break
        time.sleep(0.1)
    raise RuntimeError(
        f"FreeSWITCH identity verification failed (uid={observed_uid}, expected={expected_uid}, "
        f"state={state or 'unknown'})."
    )


def save_acls(paths):
    saved = {}
    for path, recursive in paths:
        if path.exists():
            args = ["getfacl", "--absolute-names"]
            if recursive:
                args.append("--recursive")
            saved[path] = command([*args, str(path)])
    return saved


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


def deny_broker_tree(path):
    """Override world-readable fallback access, including files created later."""
    broker = pwd.getpwnam(BROKER_USER).pw_name
    command(["find", str(path), "-xdev", "(", "-type", "d", "-o", "-type", "f", ")",
             "-exec", "setfacl", "-m", f"u:{broker}:---", "{}", "+"])
    command(["find", str(path), "-xdev", "-type", "d", "-exec",
             "setfacl", "-m", f"d:u:{broker}:---", "{}", "+"])


def require_single_device_tree(path):
    """Keep recursive ACL snapshots and changes inside the approved filesystem."""
    device = path.lstat().st_dev
    for root, directories, files in os.walk(path, followlinks=False):
        for name in directories + files:
            child = Path(root) / name
            status = child.lstat()
            if not stat.S_ISLNK(status.st_mode) and status.st_dev != device:
                raise RuntimeError("A privileged telephony tree crosses a mounted filesystem.")


def require_readonly_code_tree(path):
    """Reject web-writable code before granting the broker permission to load it."""
    status = path.lstat()
    if not stat.S_ISDIR(status.st_mode) or status.st_uid != 0 or status.st_mode & 0o022:
        raise RuntimeError("FusionPBX runtime code must be root-owned and not group/world writable.")
    device = status.st_dev
    for root, directories, files in os.walk(path, followlinks=False):
        current = Path(root)
        current_status = current.lstat()
        if not stat.S_ISDIR(current_status.st_mode) or current_status.st_uid != 0 \
                or current_status.st_dev != device or current_status.st_mode & 0o022:
            raise RuntimeError("FusionPBX runtime code crosses an untrusted directory boundary.")
        for name in directories + files:
            child = current / name
            item = child.lstat()
            if stat.S_ISLNK(item.st_mode) or item.st_uid != 0 or item.st_dev != device \
                    or item.st_mode & 0o022 or not (stat.S_ISDIR(item.st_mode) or stat.S_ISREG(item.st_mode)):
                raise RuntimeError("FusionPBX runtime code contains an unsafe path.")


def grant_broker_runtime_access():
    """Expose only FusionPBX PHP runtime code, its DB config, and its cache to the broker."""
    broker = pwd.getpwnam(BROKER_USER).pw_name
    # Named-user deny entries prevent the broker inheriting access through
    # the usual 0755/0644 permissions. Regrant only its runtime code below.
    deny_broker_tree(PBX)
    deny_broker_tree(FS_CONFIG)
    parent_dirs = [PBX, PBX / "app", PBX / "core", PBX / "core/authentication"]
    app_roots = sorted(PBX.glob("app/*")) if (PBX / "app").is_dir() else []
    resource_trees = [PBX / "resources", *sorted(PBX.glob("app/*/resources")),
                      PBX / "core/authentication/resources"]
    resource_trees = [path for path in resource_trees if path.exists()]
    if PBX / "resources" not in resource_trees:
        raise RuntimeError("FusionPBX base runtime code is missing.")
    for path in parent_dirs + app_roots:
        if path.is_symlink() or not path.is_dir() or path.stat().st_uid != 0 \
                or path.stat().st_mode & 0o022:
            raise RuntimeError("FusionPBX runtime path is unsafe.")
        command(["setfacl", "-m", f"u:{broker}:--x", str(path)])
    for tree in resource_trees:
        require_readonly_code_tree(tree)
        for root, directories, files in os.walk(tree, followlinks=False):
            command(["setfacl", "-m", f"u:{broker}:r-x", root])
            for name in directories:
                path = Path(root) / name
                if path.is_symlink():
                    raise RuntimeError("FusionPBX runtime code contains a symbolic link.")
            for name in files:
                path = Path(root) / name
                if path.suffix == ".php":
                    command(["setfacl", "-m", f"u:{broker}:r--", str(path)])

    for module in ("gateways", "dialplans", "destinations", "extensions"):
        module_dir = PBX / "app" / module
        app_config = module_dir / "app_config.php"
        if not module_dir.is_dir() or module_dir.is_symlink() or not app_config.is_file() \
                or app_config.is_symlink():
            raise RuntimeError("A required FusionPBX application schema is missing.")
        app_status = app_config.stat()
        if app_status.st_uid != 0 or app_status.st_mode & 0o022:
            raise RuntimeError("A required FusionPBX application schema is web-writable.")
        command(["setfacl", "-m", f"u:{broker}:r--", str(app_config)])

    config_status = FUSIONPBX_CONFIG.lstat()
    if not stat.S_ISREG(config_status.st_mode) or config_status.st_uid != 0 \
            or config_status.st_mode & 0o022:
        raise RuntimeError("FusionPBX runtime configuration is unsafe for broker access.")
    config_directory = FUSIONPBX_CONFIG.parent
    if config_directory.is_symlink() or config_directory.stat().st_uid != 0 \
            or config_directory.stat().st_mode & 0o022:
        raise RuntimeError("FusionPBX configuration directory is unsafe.")
    command(["setfacl", "-m", f"u:{broker}:--x", str(config_directory)])
    command(["setfacl", "-m", f"u:{broker}:r--", str(FUSIONPBX_CONFIG)])

    for cache in FUSIONPBX_CACHES:
        if cache.exists():
            if cache.is_symlink() or not cache.is_dir() or cache.stat().st_uid != 0:
                raise RuntimeError("FusionPBX cache path is unsafe.")
            parent = cache.parent
            parent_status = parent.lstat()
            if parent.is_symlink() or not stat.S_ISDIR(parent_status.st_mode) \
                    or parent_status.st_uid != 0:
                raise RuntimeError("FusionPBX cache parent is unsafe.")
            # /var/cache is intentionally sticky and searchable by all users;
            # do not alter its ACL. Add a traverse-only entry only where the
            # broker otherwise has no search permission.
            if not parent_status.st_mode & 0o001:
                if parent_status.st_mode & 0o022:
                    raise RuntimeError("FusionPBX cache parent is writable by untrusted users.")
                command(["setfacl", "-m", f"u:{broker}:--x", str(parent)])
            command(["setfacl", "-R", "-m", f"u:{broker}:rwX", str(cache)])
            command(["find", str(cache), "-xdev", "-type", "d", "-exec",
                     "setfacl", "-m", f"d:u:{broker}:rwx", "{}", "+"])


def protect_policy_files():
    command(["setfacl", "-m", f"u:{FS_USER}:--x,u:{BROKER_USER}:--x", str(POLICY)])
    for name in ("fusionpbx-domains.json", "fusionpbx-sofia.pub"):
        path = POLICY / name
        if path.is_file() and not path.is_symlink():
            command(["setfacl", "-m", f"u:{BROKER_USER}:r--", str(path)])


def write_atomic(path, content, mode=0o644, uid=0, gid=0):
    path.parent.mkdir(mode=0o755, parents=True, exist_ok=True)
    fd, temporary = tempfile.mkstemp(prefix=".nexvary-", dir=path.parent)
    try:
        os.fchown(fd, uid, gid)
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


def acquire_operation_lock():
    lock_directory = LOCK_PATH.parent
    try:
        lock_directory.mkdir(mode=0o750)
    except FileExistsError:
        pass
    directory_status = lock_directory.lstat()
    if not stat.S_ISDIR(directory_status.st_mode) or directory_status.st_uid != 0 \
            or directory_status.st_mode & 0o022:
        raise RuntimeError("The telephony lock directory is unsafe.")

    def validate_lock(fd):
        opened = os.fstat(fd)
        expected = LOCK_PATH.lstat()
        if not stat.S_ISREG(opened.st_mode) or opened.st_uid != 0 or opened.st_mode & 0o077 \
                or stat.S_ISLNK(expected.st_mode) or (opened.st_dev, opened.st_ino) != (expected.st_dev, expected.st_ino):
            raise RuntimeError("The telephony lock file is unsafe.")

    if os.environ.get("NEXVARY_CX_TELEPHONY_LOCK_HELD") == "1":
        validate_lock(9)
        fcntl.flock(9, fcntl.LOCK_EX | fcntl.LOCK_NB)
        return 9, False
    fd = os.open(LOCK_PATH, os.O_CREAT | os.O_RDWR | os.O_NOFOLLOW, 0o600)
    try:
        validate_lock(fd)
        fcntl.flock(fd, fcntl.LOCK_EX | fcntl.LOCK_NB)
    except Exception:
        os.close(fd)
        raise
    return fd, True


def apply(maintenance_approved):
    require_distinct_identities()
    for directory in (FS_CONFIG, PBX, POLICY, FUSIONPBX_CONFIG.parent):
        status = directory.lstat()
        if not stat.S_ISDIR(status.st_mode) or status.st_uid != 0 or status.st_mode & 0o022:
            raise RuntimeError("A privileged telephony directory is not root-owned and protected.")
    for cache in FUSIONPBX_CACHES:
        if cache.exists():
            status = cache.lstat()
            if not stat.S_ISDIR(status.st_mode) or status.st_uid != 0:
                raise RuntimeError("A FusionPBX cache directory is unsafe.")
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

    recursive_acl_paths = {FS_CONFIG, PBX, POLICY, *FUSIONPBX_CACHES}
    acl_paths = (FS_CONFIG, PBX, POLICY, SOFIA_KEY, OUTBOUND, FUSIONPBX_CONFIG.parent,
                 *FUSIONPBX_CACHES, *(cache.parent for cache in FUSIONPBX_CACHES))
    for path in recursive_acl_paths:
        if path.exists() and path.is_dir():
            require_single_device_tree(path)
    saved_acls = save_acls((path, path in recursive_acl_paths) for path in acl_paths)
    if DROPIN.exists() and DROPIN.is_symlink():
        raise RuntimeError("The FreeSWITCH identity drop-in must not be a symbolic link.")
    prior_dropin = DROPIN.read_bytes() if DROPIN.exists() else None
    prior_dropin_stat = DROPIN.stat(follow_symlinks=False) if prior_dropin is not None else None
    if prior_dropin_stat is not None and (not stat.S_ISREG(prior_dropin_stat.st_mode)
                                         or prior_dropin_stat.st_uid != 0
                                         or prior_dropin_stat.st_mode & 0o022):
        raise RuntimeError("The FreeSWITCH identity drop-in must be a regular file.")
    prior_dropin_mode = prior_dropin_stat.st_mode & 0o777 if prior_dropin_stat is not None else None
    prior_dropin_uid = prior_dropin_stat.st_uid if prior_dropin_stat is not None else 0
    prior_dropin_gid = prior_dropin_stat.st_gid if prior_dropin_stat is not None else 0
    prior_dropin_xattrs = ({name: os.getxattr(DROPIN, name, follow_symlinks=False)
                            for name in os.listxattr(DROPIN, follow_symlinks=False)}
                           if prior_dropin_stat is not None else {})
    prior_dropin_parent_exists = DROPIN.parent.exists()
    key_stat = SOFIA_KEY.stat(follow_symlinks=False)
    if not __import__("stat").S_ISREG(key_stat.st_mode):
        raise RuntimeError("The Sofia key must be a regular file.")
    key_metadata = (key_stat.st_uid, key_stat.st_gid, key_stat.st_mode & 0o777)
    outbound_stat = OUTBOUND.stat(follow_symlinks=False) if OUTBOUND.exists() else None
    if outbound_stat is not None and not __import__("stat").S_ISREG(outbound_stat.st_mode):
        raise RuntimeError("The outbound admission file must be a regular file.")
    outbound_metadata = ((outbound_stat.st_uid, outbound_stat.st_gid, outbound_stat.st_mode & 0o777)
                         if outbound_stat else None)

    snapshot = {
        "acls": saved_acls,
        "dropin": prior_dropin,
        "dropin_mode": prior_dropin_mode,
        "dropin_uid": prior_dropin_uid,
        "dropin_gid": prior_dropin_gid,
        "dropin_xattrs": prior_dropin_xattrs,
        "dropin_parent_exists": prior_dropin_parent_exists,
        "key_metadata": key_metadata,
        "outbound_metadata": outbound_metadata,
        "was_active": active,
        "prior_uid": current_uid,
    }

    try:
        apply_acl_tree(FS_CONFIG, (FS_USER,))
        grant_broker_runtime_access()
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
        wait_for_service_identity(target_uid)
        snapshot["changed"] = True
        return snapshot
    except Exception as cause:
        try:
            restore(snapshot)
        except Exception as error:
            raise RuntimeError("Service isolation failed and automatic metadata restoration was incomplete.") from error
        raise


def restore(snapshot):
    """Restore permissions, drop-in metadata and prior service state from an apply snapshot."""
    if snapshot.get("dropin") is None:
        DROPIN.unlink(missing_ok=True)
    else:
        write_atomic(DROPIN, snapshot["dropin"], snapshot["dropin_mode"] or 0o644,
                     snapshot["dropin_uid"], snapshot["dropin_gid"])
        current = set(os.listxattr(DROPIN, follow_symlinks=False))
        for name in current - set(snapshot["dropin_xattrs"]):
            os.removexattr(DROPIN, name, follow_symlinks=False)
        for name, value in snapshot["dropin_xattrs"].items():
            os.setxattr(DROPIN, name, value, follow_symlinks=False)
    key_uid, key_gid, key_mode = snapshot["key_metadata"]
    os.chown(SOFIA_KEY, key_uid, key_gid)
    os.chmod(SOFIA_KEY, key_mode)
    outbound = snapshot["outbound_metadata"]
    if outbound and OUTBOUND.exists():
        os.chown(OUTBOUND, outbound[0], outbound[1])
        os.chmod(OUTBOUND, outbound[2])
    restore_acls(snapshot["acls"])
    command(["systemctl", "daemon-reload"])

    current_uid = service_uid()
    if snapshot["was_active"]:
        if current_uid != snapshot["prior_uid"]:
            service_active = command(["systemctl", "is-active", "freeswitch.service"], check=False) == "active"
            if service_active:
                result = command(["runuser", "-u", "www-data", "--", "/usr/bin/php8.3",
                                  "-d", "display_errors=0", "-r",
                                  'require "/var/www/fusionpbx/resources/require.php"; event_socket::create(); echo event_socket::api("show calls count");'])
                if not re.fullmatch(r"0(?:\s+total\.)?", result):
                    raise RuntimeError("Active calls prevent restoring the prior FreeSWITCH identity.")
            command(["systemctl", "restart" if service_active else "start", "freeswitch.service"])
        if service_uid() != snapshot["prior_uid"]:
            raise RuntimeError("FreeSWITCH did not return to its prior service identity.")
    else:
        state = command(["systemctl", "is-active", "freeswitch.service"], check=False)
        if state not in ("inactive", "failed"):
            command(["systemctl", "stop", "freeswitch.service"])
    if not snapshot["dropin_parent_exists"]:
        try:
            DROPIN.parent.rmdir()
        except FileNotFoundError:
            pass


def main():
    import argparse
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--apply", action="store_true")
    parser.add_argument("--maintenance-window-approved", action="store_true")
    args = parser.parse_args()
    if os.geteuid() != 0:
        raise SystemExit(64)
    try:
        lock_fd, close_lock = acquire_operation_lock()
    except (OSError, RuntimeError, BlockingIOError):
        raise SystemExit("Another CX telephony operation is running.")
    try:
        require_distinct_identities()
        if args.apply:
            apply(args.maintenance_window_approved)
        print("PASS: service identities and read-only ACL boundaries are valid.")
    except (OSError, KeyError, RuntimeError, subprocess.SubprocessError) as error:
        if isinstance(error, RuntimeError):
            detail = str(error)
        elif isinstance(error, OSError):
            detail = error.strerror or "operating-system error"
        else:
            detail = type(error).__name__
        raise SystemExit(f"Managed service isolation failed: {detail}")
    finally:
        if close_lock:
            os.close(lock_fd)


if __name__ == "__main__":
    main()
