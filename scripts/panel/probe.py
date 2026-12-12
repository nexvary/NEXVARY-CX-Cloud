# Executed in the disposable VM by the authenticated owner probe after enrollment.
import shutil
import threading

assert domain == 'pbx.nexvary.test' and os.getuid() == 0 and mode == 'verify'
panel = Path('/root/lab/panel')
published = (panel / 'tag').is_file()
target = (panel / 'target').read_text().strip()
marker = Path('/etc/nexvary/installed_revision')
before = marker.read_text()
app = Path('/var/www/nexvary-cx')
original_env = (app / '.env').read_bytes()
fax_opt_in = not (panel / 'media.py').exists()
fax_request = Path('/etc/nexvary/panel-fax-target')
if fax_opt_in:
    # Baseline installation uses a private APT list directory. Populate the guest's
    # standard signed Debian indexes for the explicitly authorized package addition.
    subprocess.run(['apt-get', '-o', 'APT::Update::Error-Mode=any', '-o', 'Acquire::Retries=2',
                    '-q', 'update'], stdout=subprocess.DEVNULL, check=True)
    with fax_request.open('x') as request_file:
        request_file.write(target + '\n')
    fax_request.chmod(0o600)
storage = (app / 'storage').stat().st_ino
fs = property_value('MainPID', 'freeswitch.service')
endpoint = '/settings/operations/managed'
assert not props(request('/settings/operations')[2])['managedOperations']
if (panel / 'from').is_file():
    assert before.strip() == (panel / 'from').read_text().strip()
    subprocess.run(['bash', str((panel / 'published' if published else panel) / 'bootstrap.sh')], check=True)
else:
    shutil.copyfile(panel / 'test-public.pem', '/etc/nexvary/update-publisher.pem')
    subprocess.run(['bash', str(panel / 'installer/provision-native-updates.sh'),
                    (panel / 'pin').read_text().strip()], check=True)
assert 'prepare-update' in props(request('/settings/operations')[2])['managedOperations']


class LabAssets(http.server.SimpleHTTPRequestHandler):
    def __init__(self, *args, **kwargs):
        super().__init__(*args, directory=str(panel / 'assets'), **kwargs)

    def translate_path(self, path):
        tag, name = path.lstrip('/').split('/')
        assert tag in ('invalid', 'lab', 'tampered', 'engineering-lab', 'engineering-next', 'engineering-final') and name in ('release.sig', 'release.manifest', 'release.tar.gz')
        if tag == 'engineering-final':
            return str(panel / 'assets/final' / name)
        if tag == 'engineering-next':
            return str(panel / 'assets/next' / name)
        if tag == 'tampered' and name == 'release.tar.gz':
            return str(panel / 'assets/tampered.tar.gz')
        return str(panel / 'assets' / ('invalid.sig' if tag == 'invalid' and name == 'release.sig' else name))


if not published:
    (panel / 'assets/invalid.sig').write_bytes(b'invalid')
    server = http.server.HTTPServer(('127.0.0.1', 14443), LabAssets)
    tls = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
    certificate = Path('/etc/letsencrypt/live') / domain
    tls.load_cert_chain(certificate / 'fullchain.pem', certificate / 'privkey.pem')
    server.socket = tls.wrap_socket(server.socket, server_side=True)
    threading.Thread(target=server.serve_forever, daemon=True).start()

def fresh_code():
    global totp
    while True:
        now = int(time.time())
        mac = hmac.new(key, struct.pack('>Q', now // 30), hashlib.sha1).digest()
        start = mac[-1] & 15
        value = f'{(struct.unpack(">I", mac[start:start+4])[0] & 0x7fffffff) % 1000000:06d}'
        if value != totp and now % 30 < 25:
            totp = value
            return value
        time.sleep(1)


def operation(action, tag=None, expected='completed'):
    fields = {'action': action, 'password': password, 'code': fresh_code()}
    if tag:
        fields['tag'] = tag
    status, _, _ = request(endpoint, 'POST', fields)
    assert status == 202, f'{action} not accepted: HTTP {status}'
    for _ in range(45):
        time.sleep(3)
        try:
            status, _, data = request(endpoint)
        except (OSError, urllib.error.URLError):
            continue
        if status != 200:
            continue
        result = json.loads(data)
        record = result['operation']
        if record and record['action'] == action and record['state'] != 'running':
            if record['state'] != expected:
                for log in Path('/var/log').glob('nexvary-update-*.log'):
                    for line in log.read_text(errors='replace').splitlines():
                        if re.fullmatch(r'[a-zA-Z0-9._-]+=(active|running|available|ok|unavailable|missing|not_run)', line):
                            print(line)
                raise RuntimeError(f"{action}: {record['state']}")
            return result
    raise RuntimeError('Panel operation timed out')


def retention(mode):
    data = subprocess.check_output(['runuser', '-u', 'nexvary', '--', 'php8.3', '--', mode],
                                   input=(panel / 'retention.php').read_bytes(), cwd=app)
    assert re.fullmatch(rb'[0-9a-f]{64}', data)
    return data


tag = 'lab'
if (panel / 'from').is_file():
    snapshot = retention('public' if published else 'seed')
    status, _, releases = request('/settings/operations/releases?channel=development')
    assert status == 200
    tag = (panel / 'tag').read_text().strip() if published else 'engineering-lab'
    assert tag in json.loads(releases)['managedReleases']
    print('PASS source owner discovery', tag, 'public' if published else 'synthetic')

if not published:
    assert not operation('prepare-update', 'invalid', 'failed')['prepared']
    assert marker.read_text() == before
    print('PASS rejected bad signature without activating')
    bad = panel / 'assets/tampered.tar.gz'
    shutil.copyfile(panel / 'assets/release.tar.gz', bad)
    with bad.open('ab') as stream:
        stream.write(b'changed')
    assert not operation('prepare-update', 'tampered', 'failed')['prepared']
    assert marker.read_text() == before
    print('PASS rejected modified archive without activation')

if (panel / 'next').exists():
    assert not operation('prepare-update', 'engineering-next', 'failed')['prepared']
    assert marker.read_text() == before
    print('PASS rejected skipped source revision')

start_panel = time.monotonic()
assert operation('prepare-update', tag)['prepared'] == tag
assert marker.read_text() == before
print('PASS authenticated owner prepared verified application archive')
if (panel / 'from').is_file() and not published:
    assert retention('conflict') == snapshot
    assert operation('update', expected='failed')['prepared'] == tag
    assert marker.read_text() == before and (app / '.env').read_bytes() == original_env
    assert not Path('/etc/nexvary/panel-pending').exists()
    assert (app / 'storage').stat().st_ino == storage and property_value('MainPID', 'freeswitch.service') == fs
    assert retention('clear-conflict') == snapshot
    print('PASS injected migration collision recovered original code, environment and storage')
start_apply = time.monotonic()
assert not operation('update')['prepared']
print('panel_elapsed_seconds', int(time.monotonic() - start_panel), 'apply_with_totp_seconds', int(time.monotonic() - start_apply))
if (panel / 'from').is_file():
    assert props(request('/settings/operations')[2])['update']['channel'] == 'development'
    assert retention('check') == snapshot
    print('PASS tenant, 109/110, offline gateway, NAT/TLS, route, CDR, MFA, SMTP and fax rows preserved')
assert marker.read_text().strip() == target
if fax_opt_in:
    assert (app / '.env').read_bytes() == original_env + (
        b'\nFREESWITCH_FAX_DIR=/var/lib/nexvary-fax\nNEXVARY_FAX_PDF_BINARY=/usr/bin/tiff2pdf\n'
        b'NEXVARY_FAX_PDF_RENDERER=/usr/bin/gs\nNEXVARY_FAX_OUTBOX_ENABLED=true\n'
        b'NEXVARY_FAX_EMAIL_ENABLED=true\nNEXVARY_FAX_EXTERNAL_ENABLED=false\n')
    assert not fax_request.exists()
    assert all(os.access(f, os.X_OK) for f in ('/usr/bin/gs', '/usr/bin/tiff2pdf'))
    assert Path('/var/lib/nexvary-fax').stat().st_mode & 0o7777 == 0o2770
else:
    assert (app / '.env').read_bytes() == original_env
    assert not fax_request.exists() and not Path('/var/lib/nexvary-fax').exists()
    print('PASS application-only update, fax not provisioned')
assert (app / 'storage').stat().st_ino == storage and property_value('MainPID', 'freeswitch.service') == fs
assert not Path('/etc/nexvary/panel-pending').exists()
assert props(request('/settings/operations')[2])['managedOperations'] == ['prepare-update', 'update']
print('PASS panel activated', target, 'preserved settings, unchanged storage and FreeSWITCH PID')
if (panel / 'next').exists():
    seq = Path('/etc/nexvary/update-sequence')
    assert seq.read_text().split()[:2] == ['3', target]
    assert retention('next') == snapshot
    status, _, releases = request('/settings/operations/releases?channel=development')
    assert status == 200 and 'engineering-next' in json.loads(releases)['managedReleases']
    start_next = time.monotonic()
    assert operation('prepare-update', 'engineering-next')['prepared'] == 'engineering-next'
    assert not operation('update', 'engineering-next')['prepared']
    expected = (panel / 'next').read_text().strip()
    assert marker.read_text().strip() == expected and seq.read_text().split()[:2] == ['4', expected]
    assert not Path('/etc/nexvary/panel-pending').exists() and (app / '.env').read_bytes() == original_env
    assert retention('check') == snapshot and (app / 'storage').stat().st_ino == storage
    assert property_value('MainPID', 'freeswitch.service') == fs
    print('PASS sequence 4 owner update and retention', expected, int(time.monotonic() - start_next))
    assert not operation('prepare-update', 'engineering-lab', 'failed')['prepared']
    assert seq.read_text().split()[:2] == ['4', expected] and marker.read_text().strip() == expected
    print('PASS rejected replay of sequence 3')
    assert retention('final') == snapshot
    status, _, releases = request('/settings/operations/releases?channel=development')
    assert status == 200 and 'engineering-final' in json.loads(releases)['managedReleases']
    start_final = time.monotonic()
    assert operation('prepare-update', 'engineering-final')['prepared'] == 'engineering-final'
    assert not operation('update', 'engineering-final')['prepared']
    expected = (panel / 'final').read_text().strip()
    assert marker.read_text().strip() == expected and seq.read_text().split()[:2] == ['5', expected]
    assert not Path('/etc/nexvary/panel-pending').exists() and (app / '.env').read_bytes() == original_env
    assert retention('check') == snapshot and (app / 'storage').stat().st_ino == storage
    assert property_value('MainPID', 'freeswitch.service') == fs
    print('PASS sequence 5 owner update and retention', expected, int(time.monotonic() - start_final))
cookies.clear()


def login():
    assert request('/login')[0] == 200
    status, redirect, _ = request('/login', 'POST', {'email': 'nexvary.com', 'password': password})
    assert status in (302, 303)
    return urllib.parse.urlsplit(redirect).path


assert login() == '/mfa' and props(request('/mfa')[2])['canRememberDevice']
assert request('/mfa', 'POST', {'code': fresh_code(), 'remember_device': '1'})[0] in (302, 303)
assert request('/logout', 'POST', {})[0] in (302, 303)
assert login() == '/dashboard'
assert request('/profile')[0] == 200
assert request('/settings/mfa/forget-devices', 'POST', {})[0] in (302, 303)
assert request('/profile')[1].endswith('/mfa')
private.unlink()
print('PASS owner password preserved, remember and revoke over HTTPS via Nginx and PHP-FPM')
