#!/usr/bin/env python3
"""Retire the two known CX trees and activate a separate managed-PBX app."""

import argparse
from contextlib import suppress
import glob
import hashlib
import json
import os
from pathlib import Path
import pwd
import re
import secrets
import signal
import socket
import stat
import subprocess
import sys
import tempfile
import time

OLD = (Path('/srv/nexvary-cx-web'), Path('/srv/nexvary-cx-web-5d90d10'))
APP = Path('/srv/nexvary-cx-managed')
PBX = Path('/var/www/fusionpbx')
OLD_DB = 'nexvary_lab'
USER = 'nexvary-cx-managed'
UNIT = 'nexvary-cx-managed.service'
UNIT_FILE = Path('/etc/systemd/system') / UNIT
SOCKET = '/run/nexvary-cx-managed/fpm.sock'


def require(ok, message):
    if not ok:
        raise RuntimeError(message)


def run(*args, data=None, timeout=90, diagnostics=None):
    result = subprocess.run(args, input=data, text=True, stdout=subprocess.PIPE,
                            stderr=subprocess.PIPE, timeout=timeout)
    if result.returncode != 0:
        if diagnostics is not None and data is None:
            write_private(diagnostics, result.stdout[-4000:] + result.stderr[-8000:])
        raise RuntimeError(f'{args[0]} {args[1] if len(args) > 1 else ""} failed; inspect the protected host logs.')
    return result.stdout


def trusted(path):
    st = path.stat()
    return st.st_uid == 0 and not st.st_mode & 0o022


def present(path):
    return path.exists() or path.is_symlink()


def pg(sql):
    return run('runuser', '-u', 'postgres', '--', 'psql', '-XqAt', '-v', 'ON_ERROR_STOP=1', '-d', 'postgres', data=sql).strip()


def settings(file):
    require(file.is_file() and not file.is_symlink(), 'The active CX .env must be a regular file.')
    allowed = {'APP_URL', 'DB_DATABASE', 'DB_HOST', 'FREESWITCH_FUSIONPBX',
               'FREESWITCH_HOST', 'FREESWITCH_ESL_PORT', 'FREESWITCH_ESL_PASSWORD'}
    result = {}
    for line in file.read_text().splitlines():
        name, sep, value = line.partition('=')
        if not sep or name not in allowed:
            continue
        require(name not in result, 'Duplicate legacy setting.')
        value = value.strip()
        if len(value) >= 2 and value[0] == value[-1] and value[0] in ('"', "'"):
            value = value[1:-1]
        result[name] = value
    return result


def interrupt(*_):
    raise RuntimeError('Installation interrupted.')


def probe_esl(password):
    # ESL accepts a line-delimited command. Restrict the legacy credential to literal printable text.
    require(re.fullmatch(r'[!-~]{1,160}', password or '') is not None, 'The legacy ESL credential needs operator review.')
    with socket.create_connection(('127.0.0.1', 8021), timeout=4) as conn, conn.makefile('rb') as stream:
        def frame():
            headers = {}
            for _ in range(16):
                line = stream.readline(4096).strip()
                if not line:
                    size = int(headers.get(b'Content-Length', b'0'))
                    require(0 <= size < 16384, 'Unexpected ESL reply size.')
                    return headers, stream.read(size)
                key, _, value = line.partition(b':')
                headers[key] = value.strip()
            raise RuntimeError('Unexpected ESL response.')
        require(frame()[0].get(b'Content-Type') == b'auth/request', 'Expected local FreeSWITCH ESL.')
        conn.sendall(b'auth ' + password.encode() + b'\n\n')
        require(frame()[0].get(b'Reply-Text', b'').startswith(b'+OK'), 'Existing FreeSWITCH rejected the legacy credential.')
        conn.sendall(b'api status\n\n')
        require(b'UP' in frame()[1], 'FreeSWITCH status probe failed.')


def rewrite_site(config, domain):
    # Admit only a dedicated virtual host and a single local PHP handler.
    names = re.findall(r'(?m)^\s*server_name\s+([^;]+);', config)
    require(names and all(value.split() == [domain] for value in names), 'The Nginx site serves additional domains.')
    roots = re.findall(r'(?m)^\s*root\s+([^;]+);', config)
    eligible = {str(path / 'public'): path for path in OLD}
    require(roots and set(roots) <= eligible.keys() and len(set(roots)) == 1, 'The Nginx roots are not exclusively the active CX tree.')
    passes = re.findall(r'(?m)^\s*fastcgi_pass\s+([^;]+);', config)
    require(len(passes) == 1 and re.fullmatch(r'unix:/(?:var/)?run/php/[a-zA-Z0-9_.-]+\.sock', passes[0]), 'The legacy site has an unexpected PHP handler.')
    require(not re.search(r'(?m)^\s*(alias|proxy_pass|try_files)\s+[^;]*/srv/nexvary-cx', config),
            'The virtual host has a custom old application mapping.')
    certificates = re.findall(r'(?m)^\s*ssl_certificate\s+(/[^;\s]+);', config)
    keys = re.findall(r'(?m)^\s*ssl_certificate_key\s+(/[^;\s]+);', config)
    require(len(set(certificates)) == len(set(keys)) == 1, 'A single existing certificate and key are required.')
    replacement = re.sub(r'(?m)^(\s*root\s+)' + re.escape(roots[0]) + r'(;)',
                         lambda m: m[1] + str(APP / 'public') + m[2], config)
    replacement = re.sub(r'(?m)^(\s*fastcgi_pass\s+)' + re.escape(passes[0]) + r'(;)',
                         lambda m: m[1] + 'unix:' + SOCKET + m[2], replacement)
    # The application guards setup with its installation token and closes it after completion.
    replacement = re.sub(r'(?m)^[ \t]*location[ \t]+=[ \t]+/setup[ \t]*\{\s*(?:return[ \t]+(?:403|404)|deny[ \t]+all);\s*\}[ \t]*(?:\n|$)',
                         '', replacement)
    require(not re.search(r'(?m)^\s*location\s+[^\n{]*?/setup\b', replacement),
            'The legacy virtual host contains a custom /setup rule that requires review.')
    require(not any(str(path) in replacement for path in OLD), 'A residual old application path needs review.')
    return eligible[roots[0]], Path(certificates[0]), Path(keys[0]), replacement, Path(passes[0][5:])


def php_fpm(php):
    path = Path(f'/usr/sbin/php-fpm{php}')
    require(path.is_file() and trusted(path), 'The compatible PHP-FPM runtime must already serve the legacy site.')
    return str(path)


def listening_inode(socket_path):
    require(stat.S_ISSOCK(socket_path.stat().st_mode), 'The Nginx PHP upstream is not a Unix socket.')
    target = socket_path.resolve()
    inodes = []
    for line in Path('/proc/net/unix').read_text(errors='surrogateescape').splitlines()[1:]:
        fields = line.split(maxsplit=7)
        if (len(fields) == 8 and fields[4:6] == ['0001', '01'] and int(fields[3], 16) & 0x10000
                and fields[7].startswith('/') and Path(fields[7]).resolve() == target):
            inodes.append(fields[6])
    require(len(inodes) == 1, 'The Nginx PHP socket needs exactly one live listener.')
    return inodes[0]


def fpm_pool(config, socket_path):
    listeners = {}
    section = 'global'

    def read(path, depth=0):
        nonlocal section
        require(depth < 15 and path.is_file() and trusted(path), 'The active PHP-FPM configuration is not trusted.')
        for line in path.read_text().splitlines():
            line = line.partition(';')[0].strip()
            if line.startswith('[') and line.endswith(']'):
                section = line[1:-1]
                continue
            name, _, value = line.partition('=')
            value = value.strip().strip('"\'')
            if name.strip() == 'include':
                require(value.startswith('/') and '$' not in value, 'The active PHP-FPM include needs an absolute path.')
                for match in sorted(glob.glob(value)):
                    if not Path(match).is_dir():
                        read(Path(match), depth + 1)
            if name.strip() == 'listen' and section.lower() != 'global':
                listeners[section.lower()] = (section, value.replace('$pool', section))

    read(config)
    target = socket_path.resolve()
    matches = [pool for pool, listen in listeners.values() if listen.startswith('/') and Path(listen).resolve() == target]
    require(len(matches) == 1, 'The Nginx PHP socket must match exactly one pool in the active PHP-FPM configuration.')
    return matches[0]


def legacy_php(socket_path):
    require(socket_path.exists(), 'The configured Nginx PHP socket does not exist.')
    inode = listening_inode(socket_path)
    masters = []
    for process in Path('/proc').glob('[0-9]*'):
        try:
            php = re.fullmatch(r'/usr/sbin/php-fpm(8\.[34])', os.readlink(process / 'exe'))
            if not php:
                continue
            title = (process / 'cmdline').read_bytes().split(b'\0', 1)[0].decode(errors='surrogateescape')
            master = re.fullmatch(r'php-fpm: master process \((/[^\n]+)\)', title)
            if not master:
                continue
            for fd in (process / 'fd').iterdir():
                with suppress(FileNotFoundError):
                    if os.readlink(fd) == f'socket:[{inode}]':
                        masters.append((process.name, php[1], Path(master[1])))
                        break
        except OSError:
            continue
    require(len(masters) == 1, 'The Nginx PHP socket needs one supported PHP-FPM master (8.3 or 8.4).')
    pid, php, config = masters[0]
    php_fpm(php)
    service = run('systemctl', 'whoami', pid).strip()
    require(re.fullmatch(r'[a-zA-Z0-9][a-zA-Z0-9_.@-]*\.service', service), 'The PHP-FPM master is not managed by a system service.')
    require(run('systemctl', 'show', '--property=MainPID', '--value', service).strip() == pid,
            'The serving PHP-FPM master does not match the system service MainPID.')
    run('systemctl', 'is-active', '--quiet', service)
    return dict(php=php, php_service=service, php_pid=pid, php_socket=str(socket_path),
                php_socket_inode=inode, php_pool=fpm_pool(config, socket_path))


def check_dependencies(php):
    packages = ['git', 'composer', 'nodejs', 'npm', f'php{php}-cli',
                *[f'php{php}-{extension}' for extension in ('pgsql', 'curl', 'mbstring', 'xml', 'zip', 'bcmath', 'intl', 'gd')]]
    missing = []
    for package in packages:
        if package in ('npm', 'composer') and packaged_tool(package, php):
            continue
        result = subprocess.run(['dpkg-query', '-W', '-f=${db:Status-Status}', package],
                                text=True, capture_output=True)
        if result.stdout != 'installed':
            missing.append(package)
    return missing


def packaged_tool(tool, php):
    for directory in ('/usr/local/bin', '/usr/bin', '/bin'):
        executable = Path(directory) / tool
        try:
            path = executable.resolve(strict=True)
            if not path.is_file() or not trusted(path) or not all(trusted(parent) for parent in path.parents):
                continue
            if tool == 'composer':
                # Keep the original entry point for installers whose PHP wrapper uses __DIR__.
                version = run(f'php{php}', str(executable), '--no-plugins', '--version', timeout=10)
                supported = re.search(r'\bComposer(?: version)? 2\.\d+\.\d+\b', version)
            else:
                supported = re.fullmatch(r'\d+\.\d+\.\d+(?:[-+][\w.-]+)?', run(str(executable), '--version', timeout=10).strip())
        except (RuntimeError, OSError, subprocess.TimeoutExpired):
            continue
        if supported:
            return str(executable)
    return None


def wait_fpm_socket(path=SOCKET):
    for _ in range(40):
        with socket.socket(socket.AF_UNIX) as check:
            check.settimeout(0.2)
            try:
                check.connect(path)
                return
            except OSError:
                time.sleep(0.2)
    raise RuntimeError('The dedicated PHP-FPM socket did not accept connections before cutover.')


def check_legacy_writers():
    cron = Path('/etc/crontab')
    if cron.is_file() and any(str(path) in cron.read_text(errors='replace') for path in OLD):
        raise RuntimeError('A system crontab references a legacy application.')
    for unit_dir in (Path('/etc/systemd/system'), Path('/usr/lib/systemd/system'), Path('/etc/cron.d'),
                     Path('/var/spool/cron/crontabs')):
        for entry in unit_dir.rglob('*'):
            if entry.is_file() and not entry.is_symlink() and entry.suffix in ('.service', '.timer', '.conf', ''):
                if any(str(path) in entry.read_text(errors='replace') for path in OLD):
                    raise RuntimeError('A legacy CX worker or scheduled task needs to be stopped and retired before cutover.')
    for process in Path('/proc').glob('[0-9]*'):
        try:
            cwd = os.readlink(process / 'cwd')
            cmd = (process / 'cmdline').read_bytes()
        except OSError:
            continue
        if any((str(path) == cwd or cwd.startswith(str(path) + '/') or str(path).encode() in cmd)
               for path in OLD):
            raise RuntimeError('A running process references a legacy CX tree.')


def inventory(domain, database, revision):
    require(os.geteuid() == 0, 'Run using sudo.')
    os_release = Path('/etc/os-release').read_text().splitlines()
    require('ID=debian' in os_release and ('VERSION_ID="13"' in os_release or 'VERSION_ID=13' in os_release), 'This profile requires Debian 13.')
    require(re.fullmatch(r'[a-z0-9]+(?:[.-][a-z0-9]+)+', domain) and len(domain) <= 253,
            'Use the existing DNS name.')
    require(re.fullmatch(r'nexvary_cx_clean_[a-z0-9_]{1,30}', database), 'Use an unused nexvary_cx_clean_* database.')
    require(re.fullmatch(r'[a-f0-9]{40}', revision), 'Use a pinned release bundle.')
    require(all(not present(path) for path in (APP, UNIT_FILE)), 'The managed CX destination is already in use. Inspect the prior run.')
    require(trusted(Path('/srv')), 'The /srv parent must be protected by root.')
    require(Path('/srv').resolve() == Path('/srv'), 'The /srv parent must be a real directory.')
    require(PBX.is_dir() and not PBX.is_symlink(), 'Local FusionPBX was not found.')
    for unit in ('nginx', 'freeswitch'):
        run('systemctl', 'is-active', '--quiet', unit)
    site = Path('/etc/nginx/sites-enabled') / domain
    vhost = site.resolve(strict=True)
    require(vhost in (site, Path('/etc/nginx/sites-available') / domain)
            and vhost.is_file() and trusted(vhost), 'The Nginx site is not a trusted dedicated virtual host.')
    original = vhost.read_text()
    active, cert, key, replacement, upstream = rewrite_site(original, domain)
    php = legacy_php(upstream)
    require(all(p.is_file() and trusted(p) for p in (cert, key)), 'The current TLS certificate or key is untrusted.')
    require('does match certificate' in run('openssl', 'x509', '-in', str(cert), '-noout', '-checkhost', domain),
            'The current TLS certificate does not cover the requested host.')
    run('openssl', 'x509', '-in', str(cert), '-noout', '-checkend', '0')
    nginx = run('nginx', '-T')
    require(nginx.count(f'# configuration file {site}:') + nginx.count(f'# configuration file {vhost}:') ==
            (2 if site == vhost else 1), 'The configured CX virtual host is missing or ambiguous.')
    for path in OLD:
        require(present(path), f'Expected legacy tree {path} was not found.')
        resolved = path.resolve(strict=True)
        require(resolved in OLD and resolved.is_dir() and (resolved / 'artisan').is_file()
                and (resolved / 'public/index.php').is_file(), f'Unclassified legacy tree {path}.')
        manifest = json.loads((resolved / 'composer.json').read_text())
        require(manifest.get('name') == 'nexvary/nexvary-cx-cloud', f'Unrecognized application at {path}.')
        require(nginx.count(str(path) + '/') == original.count(str(path) + '/'),
                'Another Nginx configuration references the legacy CX tree.')
    legacy = settings(active / '.env')
    require(legacy.get('APP_URL', '').rstrip('/') in ('https://' + domain, 'http://' + domain) and legacy.get('DB_DATABASE') == OLD_DB
            and legacy.get('DB_HOST', '127.0.0.1') in ('localhost', '127.0.0.1')
            and legacy.get('FREESWITCH_FUSIONPBX', '').lower() in ('1', 'true')
            and legacy.get('FREESWITCH_HOST', '127.0.0.1') in ('localhost', '127.0.0.1')
            and legacy.get('FREESWITCH_ESL_PORT', '8021') == '8021',
            'Active CX database, HTTPS, or FusionPBX settings differ from the supported profile.')
    check_legacy_writers()
    probe_esl(legacy.get('FREESWITCH_ESL_PASSWORD'))
    require(pg(f"SELECT datname FROM pg_database WHERE datname = '{OLD_DB}';") == OLD_DB, 'The original database is missing.')
    require(not pg(f"SELECT datname FROM pg_database WHERE datname = '{database}' UNION ALL SELECT rolname FROM pg_roles WHERE rolname = '{database}';"),
            'The requested clean database or role is already in use.')
    members = []
    for path in OLD:
        st = path.lstat()
        members.append([str(path), str(path.resolve()), st.st_dev, st.st_ino, st.st_mtime_ns])
    freeswitch_pid = run('systemctl', 'show', '--property=MainPID', '--value', 'freeswitch').strip()
    require(freeswitch_pid.isdecimal() and int(freeswitch_pid) > 0, 'The FreeSWITCH service PID could not be verified.')
    plan = dict(**php, freeswitch_pid=freeswitch_pid, profile='debian13-legacy-fusionpbx', domain=domain, database=database,
                retained_database=OLD_DB, release=revision, retire=members, site=str(vhost),
                site_sha256=hashlib.sha256(original.encode()).hexdigest(),
                certificate_sha256=hashlib.sha256(cert.read_bytes()).hexdigest(), missing=check_dependencies(php['php']),
                retained_services=['freeswitch', 'fusionpbx', 'postgresql', 'nginx', php['php_service']])
    return plan, vhost, original, replacement, legacy['FREESWITCH_ESL_PASSWORD']


def write_private(path, value):
    fd = os.open(path, os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW, 0o600)
    with os.fdopen(fd, 'w') as stream:
        stream.write(value)


def replace_site(path, value):
    fd, name = tempfile.mkstemp(prefix='.nexvary-cx-', dir=path.parent)
    try:
        previous = path.stat()
        with os.fdopen(fd, 'w') as stream:
            os.fchown(stream.fileno(), previous.st_uid, previous.st_gid)
            os.fchmod(stream.fileno(), stat.S_IMODE(previous.st_mode))
            stream.write(value)
        os.replace(name, path)
    finally:
        Path(name).unlink(missing_ok=True)


def dotenv(value):
    return '"' + value.replace('\\', '\\\\').replace('"', '\\"').replace('$', '\\$') + '"'


def install(result):
    plan, vhost, original, replacement, password = result
    domain, database, revision, php = (plan[key] for key in ('domain', 'database', 'release', 'php'))
    backup = Path(tempfile.mkdtemp(prefix='.nexvary-cx-retired-', dir='/srv'))
    print(f'protected_recovery={backup}', flush=True)

    def execute(*args, **kwargs):
        return run(*args, diagnostics=backup / 'installer-error.log', **kwargs)
    write_private(backup / 'nginx-original', original)
    write_private(backup / 'plan.json', json.dumps(plan, indent=2))
    # Dumps are retained for recovery only. They are never imported or used by the new app.
    with (backup / 'old-database.dump').open('xb') as archive:
        subprocess.run(['runuser', '-u', 'postgres', '--', 'pg_dump', '-Fc', OLD_DB],
                       stdout=archive, check=True, timeout=3600)
    run('pg_restore', '--list', str(backup / 'old-database.dump'))
    if plan['missing']:
        execute('apt-get', 'update', timeout=600)
        apt_args = ('install', '--no-install-recommends', '--no-upgrade', '--no-remove', *plan['missing'])
        proposed = execute('apt-get', '-s', *apt_args, timeout=120)
        require(not re.search(r'(?m)^(?:Remv |Inst \S+ \[)', proposed),
                'Installing the missing dependencies would alter existing packages.')
        execute('apt-get', '-y', *apt_args, timeout=1200)
    fpm_binary = php_fpm(php)
    require(not present(APP), 'Destination appeared during dependency preparation.')
    require(execute(f'php{php}', '-r', 'echo (int) extension_loaded("sockets");') == '1',
            'The selected PHP runtime does not provide sockets.')
    try:
        pwd.getpwnam(USER)
    except KeyError:
        execute('useradd', '--system', '--user-group', '--home-dir', '/var/lib/' + USER, '--create-home',
            '--shell', '/usr/sbin/nologin', USER)
    account = pwd.getpwnam(USER)
    require(account.pw_uid < 1000 and account.pw_shell == '/usr/sbin/nologin' and
            os.getgrouplist(USER, account.pw_gid) == [account.pw_gid], 'The dedicated application account has unexpected privileges.')
    APP.mkdir(mode=0o755)
    os.chown(APP, account.pw_uid, account.pw_gid)
    as_app = ('runuser', '-u', USER, '--')
    on_app = (*as_app, 'env', 'HOME=' + account.pw_dir)
    env_file = APP / '.env'
    moved = []
    changed = False
    created_unit = False
    try:
        execute(*on_app, 'git', '-C', str(APP), 'init', '--quiet')
        execute(*on_app, 'git', '-C', str(APP), 'fetch', '--depth=1', 'https://github.com/nexvary/NEXVARY-CX-Cloud.git', revision, timeout=300)
        execute(*on_app, 'git', '-C', str(APP), 'checkout', '--quiet', '--detach', 'FETCH_HEAD')
        require(execute(*on_app, 'git', '-C', str(APP), 'rev-parse', 'HEAD').strip() == revision, 'Release checkout mismatch.')
        db_password, setup = secrets.token_hex(32), secrets.token_hex(32)
        pg(f"CREATE ROLE {database} LOGIN PASSWORD '{db_password}';\nCREATE DATABASE {database} OWNER {database} TEMPLATE template0;")
        values = dict(APP_NAME='NEXVARY CX Cloud', APP_ENV='production', APP_DEBUG='false',
                      APP_URL='https://' + domain, APP_KEY='base64:' + run('openssl', 'rand', '-base64', '32').strip(),
                      DB_CONNECTION='pgsql', DB_HOST='127.0.0.1', DB_DATABASE=database,
                      DB_USERNAME=database, DB_PASSWORD=db_password, SESSION_DRIVER='file',
                      SESSION_SECURE_COOKIE='true', CACHE_STORE='file', QUEUE_CONNECTION='sync',
                      NEXVARY_INSTALL_SECRET=setup, NEXVARY_FUSIONPBX_PRECONFIGURED_SETUP='true',
                      FREESWITCH_FUSIONPBX='true', FREESWITCH_MANAGE_TENANT_XML='false',
                      FREESWITCH_HOST='127.0.0.1', FREESWITCH_ESL_PORT='8021', FREESWITCH_ESL_PASSWORD=password,
                      MAIL_MAILER='log', LOG_LEVEL='error')
        for name in ('storage/app/private', 'storage/framework/sessions', 'storage/framework/views',
                     'storage/framework/cache/data', 'storage/logs', 'bootstrap/cache'):
            execute(*as_app, 'mkdir', '-p', str(APP / name))
        flags = {'APP_DEBUG', 'SESSION_SECURE_COOKIE', 'NEXVARY_FUSIONPBX_PRECONFIGURED_SETUP',
                 'FREESWITCH_FUSIONPBX', 'FREESWITCH_MANAGE_TENANT_XML'}
        write_private(env_file, ''.join(f'{key}={value if key in flags else dotenv(value)}\n'
                                        for key, value in values.items()))
        os.chown(env_file, 0, account.pw_gid)
        env_file.chmod(0o640)
        write_private(backup / 'setup-token', setup + '\n')
        composer = packaged_tool('composer', php)
        npm = packaged_tool('npm', php)
        require(composer and npm, 'Root-managed Composer 2 and npm executables are required.')
        execute(*on_app, f'php{php}', composer, 'install', '--working-dir=' + str(APP),
            '--no-dev', '--no-interaction', '--prefer-dist', '--optimize-autoloader', timeout=900)
        execute(*on_app, npm, '--prefix', str(APP), 'ci', '--no-audit', '--no-fund', timeout=900)
        execute(*on_app, npm, '--prefix', str(APP), 'run', 'build', timeout=600)
        require((APP / 'public/build/manifest.json').is_file(), 'Frontend build missing.')
        execute(*on_app, f'php{php}', str(APP / 'artisan'), 'migrate', '--force', '--no-interaction', timeout=300)
        # Root-owned release code; restrict write access to Laravel's runtime directories.
        execute('chown', '-R', f'root:{USER}', str(APP))
        execute('chmod', '-R', 'g+rX,g-w,o-rwx', str(APP))
        (APP / 'public').chmod(0o755)
        APP.chmod(0o755)
        execute('chmod', '-R', 'o+rX', str(APP / 'public'))
        for name in ('storage', 'bootstrap/cache'):
            execute('chown', '-R', f'{USER}:{USER}', str(APP / name))
        fpm_config = APP / 'cx-fpm.conf'
        write_private(fpm_config, f'''[global]
daemonize = no
error_log = syslog
[cx]
user = {USER}
group = {USER}
listen = {SOCKET}
listen.owner = www-data
listen.group = www-data
listen.mode = 0660
pm = ondemand
pm.max_children = 8
clear_env = yes
''')
        execute(fpm_binary, '--test', '--fpm-config', str(fpm_config))
        write_private(UNIT_FILE, f'''[Unit]
Description=NEXVARY CX managed-PBX PHP-FPM
After=network.target postgresql.service
[Service]
ExecStart={fpm_binary} --nodaemonize --fpm-config {fpm_config}
RuntimeDirectory=nexvary-cx-managed
Restart=on-failure
PrivateTmp=yes
NoNewPrivileges=yes
ProtectSystem=full
[Install]
WantedBy=multi-user.target
''')
        UNIT_FILE.chmod(0o644)
        created_unit = True
        execute('systemctl', 'daemon-reload')
        execute('systemctl', 'enable', '--now', UNIT)
        wait_fpm_socket()
        require(vhost.read_text() == original, 'The live virtual host changed. Review it before cutover.')
        current_php = legacy_php(Path(plan['php_socket']))
        require(all(plan[key] == value for key, value in current_php.items()),
                'The legacy PHP-FPM service or pool changed during preparation.')
        check_legacy_writers()
        probe_esl(password)
        require(all(path.lstat().st_ino == member[3] and path.lstat().st_dev == member[2]
                    and path.resolve() == Path(member[1]) for path, member in zip(OLD, plan['retire'])),
                'A legacy application path changed during preparation.')
        changed = True
        replace_site(vhost, replacement)
        execute('nginx', '-t')
        execute('systemctl', 'reload', 'nginx')
        curl = ('curl', '--disable', '--noproxy', '*', '--fail', '--silent', '--show-error',
                '--retry', '3', '--retry-delay', '1', '--retry-max-time', '12', '--max-time', '8',
                '--resolve', domain + ':443:127.0.0.1')
        try:
            body = execute(*curl, 'https://' + domain + '/api/health')
        except RuntimeError as error:
            raise RuntimeError('HTTPS cutover failed at /api/health. The protected log contains the curl phase and HTTP status.') from error
        require(json.loads(body).get('status') == 'ok', 'The new CX application did not pass HTTPS health.')
        try:
            setup_page = execute(*curl, 'https://' + domain + '/setup')
        except RuntimeError as error:
            raise RuntimeError('HTTPS setup readiness failed at /setup. The protected log contains the curl phase and HTTP status.') from error
        require(re.search(r'(?:&quot;|")preconfiguredFusionPbx(?:&quot;|")\s*:\s*true', setup_page),
                'The HTTPS site did not serve the new managed setup.')
        for path in OLD:
            path.rename(backup / path.name)
            moved.append(path)
        probe_esl(password)
        require(execute('systemctl', 'show', '--property=MainPID', '--value', 'freeswitch').strip() == plan['freeswitch_pid'],
                'The FreeSWITCH process changed during the cutover.')
        write_private(backup / 'installed-revision', revision + '\n')
        print(f'Start setup at https://{domain}/setup. Read the setup token with sudo cat {backup}/setup-token.')
    except BaseException:
        for path in reversed(moved):
            (backup / path.name).rename(path)
        if changed:
            replace_site(vhost, original)
            run('nginx', '-t')
            run('systemctl', 'reload', 'nginx')
        if created_unit:
            run('systemctl', 'disable', '--now', UNIT)
        print(f'Cutover did not complete. Preserved recovery state: {backup}', file=sys.stderr)
        raise


def recovery_status(backup):
    require(backup.parent == APP.parent and re.fullmatch(r'\.nexvary-cx-retired-[a-z0-9_]{8}', backup.name)
            and backup.is_dir() and not backup.is_symlink() and trusted(backup)
            and stat.S_IMODE(backup.stat().st_mode) == 0o700,
            'Use the protected recovery directory reported by the interrupted installer.')
    plan_file = backup / 'plan.json'
    require(plan_file.is_file() and not plan_file.is_symlink() and trusted(plan_file),
            'The protected installer plan is unavailable.')
    plan = json.loads(plan_file.read_text())
    domain = plan['domain']
    database = plan['database']
    site = Path(plan['site'])
    require(plan.get('profile') == 'debian13-legacy-fusionpbx' and
            re.fullmatch(r'[a-z0-9]+(?:[.-][a-z0-9]+)+', domain)
            and re.fullmatch(r'nexvary_cx_clean_[a-z0-9_]{1,30}', database)
            and site in {Path('/etc/nginx/sites-enabled') / domain, Path('/etc/nginx/sites-available') / domain},
            'The protected plan does not identify this installer profile.')
    site_matches = (site.is_file() and not site.is_symlink() and trusted(site)
                    and hashlib.sha256(site.read_bytes()).hexdigest() == plan.get('site_sha256'))
    return {
        'recovery_path': str(backup),
        'planned_revision': plan['release'],
        'application_tree_present': present(APP),
        'managed_unit_present': present(UNIT_FILE),
        'managed_socket_present': Path(SOCKET).is_socket(),
        'original_site_file_matches': site_matches,
        'legacy_paths': [
            {'path': str(path), 'in_place': present(path), 'in_recovery': present(backup / path.name)}
            for path in OLD
        ],
        'planned_database_or_role_present': bool(pg(
            "BEGIN READ ONLY; "
            f"SELECT datname FROM pg_database WHERE datname = '{database}' "
            f"UNION ALL SELECT rolname FROM pg_roles WHERE rolname = '{database}'; COMMIT;"
        )),
        'database_dump_present': (backup / 'old-database.dump').is_file(),
        'completion_marker_present': (backup / 'installed-revision').is_file(),
        'mutations_performed': False,
    }


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('mode', choices=['plan', 'install', 'recovery-status'])
    parser.add_argument('--domain')
    parser.add_argument('--database')
    parser.add_argument('--revision')
    parser.add_argument('--approve-plan')
    parser.add_argument('--recovery', type=Path)
    args = parser.parse_args()
    os.umask(0o077)
    os.environ.update(PATH='/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin', LC_ALL='C', DEBIAN_FRONTEND='noninteractive')
    try:
        if args.mode == 'recovery-status':
            if not args.recovery or any((args.domain, args.database, args.revision, args.approve_plan)):
                parser.error('recovery-status requires only --recovery.')
            print(json.dumps(recovery_status(args.recovery), indent=2, sort_keys=True))
            return 0
        if args.recovery or not all((args.domain, args.database, args.revision)):
            parser.error('plan and install require --domain, --database and --revision.')
        result = inventory(args.domain, args.database, args.revision)
        plan = json.dumps(result[0], indent=2, sort_keys=True)
        digest = hashlib.sha256((plan + '\n').encode()).hexdigest()
        print(f'{plan}\nplan_sha256={digest}', flush=True)
        if args.mode == 'install':
            approval = args.approve_plan
            if approval == 'prompt':
                require(sys.stdin.isatty(), 'Review and approve the plan from an interactive terminal.')
                approval = input('Review the plan above, then type its complete plan_sha256 to authorize cutover: ').strip()
            require(approval == digest, 'Pass the owner-approved SHA-256 of the current plan.')
            signal.signal(signal.SIGTERM, interrupt)
            confirmed = inventory(args.domain, args.database, args.revision)
            require(confirmed[0] == result[0], 'The live plan changed while waiting for approval.')
            install(confirmed)
    except (OSError, RuntimeError, ValueError, KeyError, TypeError, subprocess.SubprocessError) as error:
        # Subprocess exceptions may include configuration or credentials; never echo them.
        print(f'[ERROR] {error if isinstance(error, RuntimeError) else "Legacy installer failed. Inspect its protected recovery directory and local service journal."}', file=sys.stderr)
        return 1
    return 0


if __name__ == '__main__':
    sys.exit(main())
