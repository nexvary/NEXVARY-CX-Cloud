#!/usr/bin/env python3
"""Provision the local FusionPBX call-policy and CDR transport."""
import grp
import hashlib
import hmac
import os
from pathlib import Path
import pwd
import re
import secrets
import subprocess
import sys
import tempfile
from urllib.parse import urlsplit
import xml.etree.ElementTree as ET

POLICY = Path('/etc/nexvary')
APP_ENV = Path('/srv/nexvary-cx-managed/.env')
APP_USER = 'nexvary-cx-managed'
CONFIG = Path('/etc/freeswitch/autoload_configs')
SPOOL = Path('/var/spool/nexvary-cx-cdr')
PBX = Path('/var/www/fusionpbx')


def trusted(path, directory=False):
    status = path.lstat()
    if (path.is_symlink() or status.st_uid != 0 or status.st_mode & 0o022
            or not (path.is_dir() if directory else path.is_file())):
        raise RuntimeError('Unsafe telephony configuration path.')
    return status


def write(path, content, mode, gid):
    with tempfile.NamedTemporaryFile(dir=path.parent, delete=False) as temporary:
        os.fchmod(temporary.fileno(), mode)
        os.fchown(temporary.fileno(), 0, gid)
        temporary.write(content)
        temporary.flush()
        os.fsync(temporary.fileno())
    os.replace(temporary.name, path)


def app_configuration(original):
    keys = ('APP_URL', 'NEXVARY_CDR_SECRET', 'NEXVARY_OUTBOUND_ADMISSION_SECRET', 'NEXVARY_OUTBOUND_ADMISSION_URL')
    values = {}
    for key in keys:
        lines = re.findall(r'^' + key + r'=(.*)$', original, re.M)
        if len(lines) > 1:
            raise RuntimeError('Duplicated telephony setting.')
        if lines:
            values[key] = lines[0].strip().strip('"\'')
    url = values.get('APP_URL', '').rstrip('/')
    host = urlsplit(url).netloc
    if not re.fullmatch(r'https://[A-Za-z0-9.-]+', url) or '.' not in host:
        raise RuntimeError('Managed telephony requires a verified HTTPS application URL.')
    for key in keys[1:3]:
        if key not in values:
            values[key] = secrets.token_hex(32)
            original += f'\n{key}={values[key]}\n'
        if not re.fullmatch(r'[A-Za-z0-9._~-]{32,128}', values[key]):
            raise RuntimeError('Unsupported telephony credential format.')
    if keys[3] not in values:
        original += f'\n{keys[3]}={url}\n'
    elif values[keys[3]].rstrip('/') != url:
        raise RuntimeError('Outbound admission URL differs from the installed service.')
    return original, url, values[keys[1]], values[keys[2]]


def cdr_config(previous, url, secret):
    if b'<!DOCTYPE' in previous.upper() or b'<!ENTITY' in previous.upper():
        raise RuntimeError('Unsupported CDR configuration.')
    tree = ET.fromstring(previous)
    settings = tree.find('settings')
    if tree.get('name') != 'xml_cdr.conf' or settings is None:
        raise RuntimeError('Unsupported CDR configuration.')
    endpoint = url + '/webhooks/freeswitch/cdr'
    params = {}
    for item in settings.findall('param'):
        key = item.get('name', '').lower()
        if key in params:
            raise RuntimeError('Duplicate FreeSWITCH CDR settings.')
        params[key] = item
    if ('url' in params and params['url'].get('value') not in ('', endpoint)
            or 'log-dir' not in params
            or any(params[name].get('value', '').lower() not in ('false', 'no', '0', '')
                   for name in ('rotate', 'log-b-leg') if name in params)):
        raise RuntimeError('The existing FusionPBX CDR transport requires separate migration.')
    entries = {
        'url': endpoint, 'cred': 'nexvary-managed-cdr:' + secret, 'auth-scheme': 'basic',
        'encode': 'textxml', 'enable-cacert-check': 'true', 'enable-ssl-verifyhost': 'true',
        'log-http-and-disk': 'true', 'err-log-dir': str(SPOOL), 'retries': '2', 'delay': '1',
        'timeout': '3', 'prefix-a-leg': 'true',
    }
    for key, value in entries.items():
        node = params.get(key)
        if node is None:
            node = ET.SubElement(settings, 'param', {'name': key})
        node.set('value', value)
    return ET.tostring(tree, encoding='utf-8') + b'\n'


def freeswitch(command):
    # The vendor PHP library reads the existing bounded local ESL configuration.
    script = ('require "/var/www/fusionpbx/resources/require.php"; '
              'event_socket::create(); echo event_socket::api($argv[1]);')
    return subprocess.check_output(['runuser', '-u', 'www-data', '--', '/usr/bin/php8.3',
                                    '-d', 'display_errors=0', '-r', script, '--', command],
                                   cwd=PBX, timeout=12, stderr=subprocess.DEVNULL).decode().strip()


def provision(group):
    default = grp.getgrnam(group)
    reader = pwd.getpwnam(APP_USER)
    trusted(POLICY, True)
    trusted(CONFIG, True)
    previous_env = APP_ENV.read_bytes() if trusted(APP_ENV) else None
    env, url, cdr_secret, admission_secret = app_configuration(previous_env.decode())
    target, modules = CONFIG / 'xml_cdr.conf.xml', CONFIG / 'modules.conf.xml'
    old_cdr = target.read_bytes() if trusted(target) else None
    old_modules = modules.read_bytes() if trusted(modules) else None
    cdr = cdr_config(old_cdr, url, cdr_secret)
    module = b'<load module="mod_xml_cdr"/>'
    changed_modules = re.sub(rb'<!--\s*<load module="mod_xml_cdr"/>\s*-->', module, old_modules)
    if len(re.findall(rb'^\s*<load module="mod_xml_cdr"/>', changed_modules, re.M)) != 1:
        raise RuntimeError('Cannot locate the native CDR module declaration.')
    loaded = freeswitch('module_exists mod_xml_cdr')
    if loaded not in ('true', 'false') or not os.access('/usr/bin/curl', os.X_OK):
        raise RuntimeError('Required FreeSWITCH modules are unavailable.')
    for path in (SPOOL, SPOOL / 'rejected'):
        try:
            path.mkdir(mode=0o770)
            os.chown(path, 0, default.gr_gid)
        except FileExistsError:
            status = path.lstat()
            if not path.is_dir() or path.is_symlink() or status.st_uid != 0 or status.st_gid != default.gr_gid:
                raise RuntimeError('Unsafe CDR spool.')
        os.chmod(path, 0o2770)
        subprocess.run(['setfacl', '-m', f'u:{reader.pw_uid}:rwx,d:u:{reader.pw_uid}:rwx', str(path)], check=True)
    token = hmac.new(admission_secret.encode(), b'fusionpbx-outbound-dispatch', hashlib.sha256).hexdigest()
    resources = {
        APP_ENV: (env.encode(), previous_env, 0o640, reader.pw_gid),
        target: (cdr, old_cdr, 0o640, default.gr_gid),
        modules: (changed_modules, old_modules, 0o644, default.gr_gid),
    }
    config = POLICY / 'fusionpbx-outbound.conf'
    old = config.read_bytes() if config.exists() and trusted(config) else None
    resources[config] = (f'url = "{url}/webhooks/freeswitch/outbound-admission"\nuser = "nexvary-outbound:{token}"\n'.encode(),
                         old, 0o640, default.gr_gid)
    changes = {}
    try:
        for path, (content, before, mode, gid) in resources.items():
            if content != before:
                write(path, content, mode, gid)
                changes[path] = (before, mode, gid)
        if target in changes or modules in changes or loaded == 'false':
            if not freeswitch('reloadxml').startswith('+OK'):
                raise RuntimeError('Could not reload the production dialplan configuration.')
            command = 'reload' if loaded == 'true' else 'load'
            if not freeswitch(command + ' mod_xml_cdr').startswith('+OK') or freeswitch('module_exists mod_xml_cdr') != 'true':
                raise RuntimeError('Could not configure the native CDR sender.')
        marker = POLICY / 'fusionpbx-outbound.ready'
        if marker.exists() or marker.is_symlink():
            trusted(marker)
        write(marker, b'', 0o644, 0)
    except Exception:
        for path, (before, mode, gid) in changes.items():
            if before is None:
                path.unlink(missing_ok=True)
            else:
                write(path, before, mode, gid)
        freeswitch('reloadxml')
        if loaded == 'true':
            freeswitch('reload mod_xml_cdr')
        elif freeswitch('module_exists mod_xml_cdr') == 'true':
            freeswitch('unload mod_xml_cdr')
        raise


if __name__ == '__main__':
    os.umask(0o077)
    if os.geteuid() != 0 or len(sys.argv) != 2:
        raise SystemExit(64)
    try:
        provision(sys.argv[1])
    except (OSError, RuntimeError, ValueError, subprocess.SubprocessError, ET.ParseError):
        # Native responses and CDR configuration can include credentials.
        raise SystemExit('Managed telephony provisioning failed.')
