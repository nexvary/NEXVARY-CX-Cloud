#!/usr/bin/env python3
"""Private VM test client. Never relay unfiltered terminal output to CI."""
import base64
import fcntl
import hashlib
import hmac
import http.cookiejar
import http.server
import json
import os
import re
import shlex
import ssl
import struct
import subprocess
import sys
import time
import urllib.error
import urllib.parse
import urllib.request
from html.parser import HTMLParser
from pathlib import Path

domain = 'pbx.nexvary.test'
mode = sys.argv[1]
os.umask(0o077)
if mode == 'serve':
    os.chdir('www')
    server = http.server.HTTPServer(('127.0.0.1', 443), http.server.SimpleHTTPRequestHandler)
    tls = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
    tls.load_cert_chain(f'/etc/letsencrypt/live/{domain}/fullchain.pem',
                        f'/etc/letsencrypt/live/{domain}/privkey.pem')
    server.socket = tls.wrap_socket(server.socket, server_side=True)
    server.serve_forever()

profile = sys.argv[2]
assert mode in ('install', 'repeat', 'verify', 'concurrent', 'reconnect', 'completed', 'resume', 'certbot')
assert profile in ('strict', 'debian-base')
state = Path('/run/nexvary/fresh')
pending = Path('/var/lib/nexvary-installer/owner-password.pending')
unit = 'nexvary-fresh.service'


def property_value(name, service=unit):
    return subprocess.check_output(['systemctl', 'show', '--value', '--property', name, service],
                                   text=True).strip()


def wait_for(check, seconds, error):
    limit = time.monotonic() + seconds
    while not check():
        if time.monotonic() >= limit:
            raise SystemExit(error)
        time.sleep(0.3)


def unlocked():
    with (state / 'client.lock').open('rb') as handle:
        try:
            fcntl.flock(handle, fcntl.LOCK_EX | fcntl.LOCK_NB)
            return True
        except BlockingIOError:
            return False


def terminal(command, timeout=1200):
    return subprocess.run(['script', '-qefc', shlex.join(command), '/dev/null'],
                          stdin=subprocess.DEVNULL, stdout=subprocess.PIPE,
                          stderr=subprocess.STDOUT, timeout=timeout)


def rejected(command, message):
    result = terminal(command, 15)
    assert result.returncode and message in result.stdout and b'Initial owner' not in result.stdout


def test_disconnect(command):
    identity = Path('/root/lab/worker-id')
    output = state / 'output'
    if mode == 'concurrent':
        wait_for(lambda: output.exists() and b'stage=dependencies result=started' in output.read_bytes(),
                 240, 'No real package stage before disconnect')
        invocation = property_value('InvocationID')
        assert re.fullmatch('[0-9a-f]{32}', invocation) and not unlocked()
        identity.write_text(invocation)
        rejected(command, b'Another installation terminal is already attached.')
        assert property_value('ActiveState') == 'active' and not pending.exists()
        print('PASS concurrent install refused at dependencies, worker', invocation)
        sys.exit(0)
    wait_for(unlocked, 15, 'Detached SSH client retained the terminal lock')
    rejected([arg if not arg.startswith('--domain=') else '--domain=other.nexvary.test'
              for arg in command], b'different release or options is active.')
    assert property_value('ActiveState') == 'active'
    assert property_value('InvocationID') == identity.read_text()
    print('PASS unchanged systemd invocation after SSH loss, changed domain refused', identity.read_text())
    if mode == 'completed':
        wait_for(lambda: property_value('ActiveState') == 'inactive', 1100, 'Disconnected worker did not finish')
        assert (state / 'result').read_text().strip() == '0'
        assert pending.is_file() and not pending.is_symlink()
        assert pending.stat().st_uid == 0 and (pending.stat().st_mode & 0o777) == 0o600
        print('PASS unattended success, owner credential pending for root only')
        return output.read_bytes()
    return b''


def test_staging_failure(command):
    # The conditional Git policy only applies inside the disposable guest's
    # app staging directory. The initial bare preflight fetch still runs.
    assert os.uname().nodename == 'cx-isolated' and Path.cwd() == Path('/root/lab')
    assert profile == 'debian-base' and not Path('/var/www/nexvary-cx').exists()
    policy = Path('/root/lab/deny-stage-https')
    with policy.open('x') as f:
        f.write('[protocol "https"]\n    allow = never\n')
    config = Path('/etc/gitconfig')
    with config.open('x') as f:
        f.write(f'[includeIf "gitdir:/var/www/.nexvary-deploy.*/app/.git"]\n    path = {policy}\n')
    try:
        failure = terminal(command)
    finally:
        config.unlink()
        policy.unlink()
    assert failure.returncode and b'Application staging failed at source (exit 128).' in failure.stdout
    assert b'stage=application_and_migrations result=failed' in failure.stdout
    assert b'Initial owner' not in failure.stdout and not pending.exists()
    assert not Path('/etc/nexvary/installed_revision').exists()
    assert not Path('/var/www/nexvary-cx').exists()
    assert not list(Path('/var/www').glob('.nexvary-deploy.*'))
    for name in ('nexvary-queue.service', 'nexvary-scheduler.timer'):
        assert property_value('ActiveState', name) == 'inactive'
    progress = Path('/var/lib/nexvary-installer/progress')
    identity, step = progress.read_text().split()
    assert re.fullmatch('[0-9a-f]{64}', identity) and step == '4'
    print('PASS controlled source exit 128, checkpoint 4, no staged app, app units or owner credential')
    wait_for(lambda: property_value('ActiveState') == 'inactive', 15, 'Failed unit not collected')
    wrong = [arg if not arg.startswith('--domain=') else '--domain=other.nexvary.test' for arg in command]
    rejected(wrong, b'An existing installation attempt has different release or options.')
    assert progress.read_text().split() == [identity, '4'] and not pending.exists()
    wait_for(lambda: property_value('ActiveState') == 'inactive', 15, 'Rejected unit not collected')
    print('PASS wrong-domain retry rejected, checkpoint preserved')
    return failure.stdout, identity


private = Path('/root/lab/owner')
if mode != 'verify':
    args = ['nexvary', 'install', f'--domain={domain}']
    acme = Path('/root/lab/pebble').is_file()
    if acme:
        assert mode in ('certbot', 'repeat')
        assert Path('/etc/letsencrypt/cli.ini').read_text().strip() == f'server = https://{domain}:14000/dir'
        args.extend(['--https=certbot', '--certbot-email=qa@example.test'])
    else:
        assert mode != 'certbot'
        args.append('--https=existing-cert')
    if profile == 'debian-base':
        args.extend(['--profile=debian-base', '--smtp-host=mail.example.test'])
    else:
        args.append('--pcre2=10.49')
    previous = test_disconnect(args) if mode in ('concurrent', 'reconnect', 'completed') else b''
    if mode == 'completed':
        saved_password = pending.read_text().strip()
    if mode == 'resume':
        previous, original_identity = test_staging_failure(args)
    result = terminal(args)
    if mode == 'resume' and not result.returncode:
        for stage in ('dependencies', 'postgresql', 'freeswitch'):
            assert f'stage={stage} result=previously_completed'.encode() in result.stdout
            assert f'stage={stage} result=started'.encode() not in result.stdout
        assert b'stage=application_and_migrations result=completed' in result.stdout
        assert Path('/var/lib/nexvary-installer/progress').read_text().split() == [original_identity, '8']
        print('PASS same request resumed at application, preserved stages 1-3 and reached checkpoint 8')
    if mode == 'reconnect':
        assert b'Reconnected to the installation in progress.' in result.stdout
        print('PASS reattached to active worker')
    if mode == 'completed':
        assert b'This release is already installed' in result.stdout
        assert b'stage=dependencies result=started' not in result.stdout
        assert b'Initial owner' not in previous
        print('PASS completed release reverified without rerunning installation stages')
    output = re.sub(rb'\x1b\[[0-9;]*m', b'', previous + result.stdout).decode(errors='replace')
    for line in output.splitlines():
        if 'Initial owner' in line or re.search('[0-9a-f]{64}', line):
            continue
        if re.fullmatch(r'[ ✓═→\[\]]*stage=[a-z_]+ result=[a-z_]+[a-z0-9_%() =/]*[═ ]*', line):
            print(line.strip())
        elif 'ERROR:' in line and re.fullmatch(r'[a-zA-Z0-9 .,/:()_-]{1,200}', line.split('ERROR:')[-1]):
            print('installer error', line.split('ERROR:')[-1])
        elif re.match(r'^(E: |W: Failed to fetch |curl: |fatal: |Your lock file |  - Root composer)', line):
            print(re.sub(r'https?://\S+', '[remote]', line)[:180])
    if result.returncode:
        print('last checkpoint', Path('/var/lib/nexvary-installer/progress').exists())
        raise SystemExit(f'{mode} returned {result.returncode}')
    if mode != 'repeat':
        estimates = re.findall(r'ETA=~[0-9]+s \(lab estimate, network varies\)', output)
        if acme:
            assert not estimates and 'ETA=unavailable' in output
            print('PASS no uncalibrated ACME estimate')
        else:
            assert estimates, 'Missing measured stage estimate'
            print('First stage', estimates[0])
    assert 'Local fax prerequisites verified.' in output
    assert ('SMTP host approved.' if profile == 'debian-base' else 'SMTP delivery not tested.') in output
    assert not pending.exists()
    if mode != 'repeat':
        assert output.count('Initial owner login: nexvary.com') == 1
        assert output.count('Initial owner password:') == 1
        match = re.search(r'Initial owner password: ([0-9a-f]{64})\r?\n', output)
        assert match
        if mode == 'completed':
            assert match[1] == saved_password
        print('PASS initial owner credential delivered exactly once')
        with private.open('x') as stream:
            stream.write(match[1])
    else:
        assert 'Initial owner password:' not in output and private.read_text() not in output
        print('PASS repeated install without credential replay')

password = private.read_text()
assert re.fullmatch('[0-9a-f]{64}', password)
for directory in (Path('/var/log'), Path('/var/www/nexvary-cx/storage/logs'), Path('/run/nexvary/fresh')):
    for path in directory.rglob('*'):
        if path.is_file() and not path.is_symlink() and path.stat().st_size < 100_000_000:
            assert password.encode() not in path.read_bytes()
assert password.encode() not in subprocess.check_output(['journalctl', '-o', 'cat', '--no-pager'])
print('PASS credential absent from installer, service, application and journal output')
if mode != 'verify':
    sys.exit(0)

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None

origin = f'https://{domain}'
context = ssl.create_default_context()
cookies = http.cookiejar.CookieJar()
client = urllib.request.build_opener(urllib.request.ProxyHandler({}), urllib.request.HTTPSHandler(context=context),
                                     urllib.request.HTTPCookieProcessor(cookies), NoRedirect())

def request(path, method='GET', fields=None):
    headers = {'Referer': origin + '/login'}
    if fields is not None:
        token = next(cookie.value for cookie in cookies if cookie.name == 'XSRF-TOKEN')
        headers['X-XSRF-TOKEN'] = urllib.parse.unquote(token)
        headers['Content-Type'] = 'application/x-www-form-urlencoded'
    req = urllib.request.Request(origin + path, method=method, headers=headers,
                                 data=urllib.parse.urlencode(fields).encode() if fields is not None else None)
    try:
        response = client.open(req, timeout=20)
    except urllib.error.HTTPError as err:
        response = err
    with response:
        return response.code, response.headers.get('Location', ''), response.read()

class InertiaPage(HTMLParser):
    page = None

    def handle_starttag(self, name, attrs):
        for key, value in attrs:
            if key == 'data-page':
                self.page = json.loads(value)

def props(body):
    page = InertiaPage()
    page.feed(body.decode())
    assert page.page is not None, 'Missing application page.'
    return page.page['props']

assert request('/login')[0] == 200, 'Login page requires working, verified HTTPS.'
code, location, _ = request('/login', 'POST', {'email': 'nexvary.com', 'password': password})
assert code in {302, 303} and urllib.parse.urlsplit(location).path == '/settings/mfa/enroll', 'Owner credentials did not reach MFA.'
print('The exact generated owner password authenticated over verified HTTPS and reached MFA.')

code, _, body = request('/settings/mfa/enroll')
assert code == 200, 'Authenticated owner could not load MFA enrollment.'
secret = props(body)['secret']
key = base64.b32decode(secret + '=' * ((-len(secret)) % 8))
if int(time.time()) % 30 > 23:
    time.sleep(8)
digest = hmac.new(key, struct.pack('>Q', int(time.time()) // 30), hashlib.sha1).digest()
offset = digest[-1] & 15
totp = f'{(struct.unpack(">I", digest[offset:offset+4])[0] & 0x7fffffff) % 1000000:06d}'
code, location, _ = request('/settings/mfa/enroll', 'POST', {'code': totp})
assert code in {302, 303} and location.endswith('/settings/mfa/recovery'), 'Owner MFA enrollment failed.'

code, _, body = request('/profile')
assert code == 200, 'Verified owner could not load profile.'
identity = props(body)['identity']
assert identity['ownerLogin'] == 'nexvary.com' and identity['email'] is None
print('PASS verified HTTPS, post-reboot password, MFA and owner profile')

code, _, body = request('/email')
assert code == 200
email = props(body)
assert email['allowedHosts'] == (['mail.example.test'] if profile == 'debian-base' else [])
assert email['settings'] is None and not email['hasSecret']
if profile == 'debian-base':
    # Use a URL-encoded port, as in a browser form. No DNS, connection or message.
    smtp_secret = os.urandom(24).hex()
    fields = {'host': 'mail.example.test', 'port': '465', 'encryption': 'smtps',
              'username': 'qa', 'smtp_password': smtp_secret, 'from_name': 'Lab',
              'from_address': 'qa@example.test', 'password': password}
    for name in ('Lab', 'Revised'):
        if int(time.time()) % 30 > 23:
            time.sleep(8)
        digest = hmac.new(key, struct.pack('>Q', int(time.time()) // 30), hashlib.sha1).digest()
        offset = digest[-1] & 15
        fields['code'] = f'{(struct.unpack(">I", digest[offset:offset+4])[0] & 0x7fffffff) % 1000000:06d}'
        fields['from_name'] = name
        assert request('/email', 'PUT', fields)[0] in (302, 303)
        fields['smtp_password'] = ''
        code, _, body = request('/email')
        assert code == 200 and smtp_secret.encode() not in body
        email = props(body)
        assert email['hasSecret'] and email['settings']['port'] == 465 and email['settings']['from_name'] == name
        assert 'smtp_password' not in email['settings']
    print('PASS approved SMTP host, numeric port and credential-preserving owner edit over HTTPS')
else:
    print('PASS no SMTP host approval on default installation')

# Additional isolated QA test after the real production-mode MFA checks.
# The VM is destroyed after this test. Do not edit the installed .env file.
app = Path('/var/www/nexvary-cx')


def artisan(*arguments, qa=False):
    cmd = ['runuser', '-u', 'nexvary', '--']
    if qa:
        cmd.extend(['env', 'APP_ENV=qa'])
    cmd.extend(['php8.3', 'artisan', *arguments, '--no-interaction'])
    return subprocess.run(cmd, cwd=app, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL).returncode


control = 'nexvary:test-login-mfa'
assert artisan(control, 'start') == 1, 'Production must refuse the test window'
assert artisan('config:cache', qa=True) == 0
subprocess.run(['systemctl', 'restart', 'php8.3-fpm'], check=True)
assert artisan(control, 'start') == 0
cookies.clear()
assert request('/login')[0] == 200
code, location, _ = request('/login', 'POST', {'email': 'nexvary.com', 'password': password})
assert code in {302, 303} and urllib.parse.urlsplit(location).path == '/dashboard'
code, _, body = request('/profile')
assert code == 200 and props(body)['auth']['testLoginMfaPaused'] is True
assert artisan(control, 'finish') == 0
assert request('/profile')[0] == 200
assert artisan(control, 'restore') == 0
code, location, _ = request('/profile')
assert code in {302, 303} and urllib.parse.urlsplit(location).path == '/mfa'
private.unlink()
print('PASS production refusal, isolated QA password login, grace period and restored challenge')
