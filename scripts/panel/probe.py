# Executed in the disposable VM by the authenticated owner probe after enrollment.
import shutil
import threading

assert domain == 'pbx.nexvary.test' and os.getuid() == 0 and mode == 'verify'
panel = Path('/root/lab/panel')
target = (panel / 'target').read_text().strip()
marker = Path('/etc/nexvary/installed_revision')
before = marker.read_text()
app = Path('/var/www/nexvary-cx')
signed_source = (panel / 'previous-sequence').is_file()
sequence_file = Path('/etc/nexvary/update-sequence')
original_env = (app / '.env').read_bytes()
if not signed_source:
    # Baseline installation uses a private APT list directory. Populate the guest's
    # standard signed Debian indexes for the explicitly authorized package addition.
    subprocess.run(['apt-get', '-o', 'APT::Update::Error-Mode=any', '-o', 'Acquire::Retries=2',
                    '-q', 'update'], stdout=subprocess.DEVNULL, check=True)
    fax_request = Path('/etc/nexvary/panel-fax-target')
    with fax_request.open('x') as request_file:
        request_file.write(target + '\n')
    fax_request.chmod(0o600)
storage = (app / 'storage').stat().st_ino
fs = property_value('MainPID', 'freeswitch.service')
endpoint = '/settings/operations/managed'
assert not props(request('/settings/operations')[2])['managedOperations']
if (panel / 'from').is_file():
    assert before.strip() == (panel / 'from').read_text().strip()
    subprocess.run(['bash', str(panel / 'bootstrap.sh')], check=True)
else:
    shutil.copyfile(panel / 'test-public.pem', '/etc/nexvary/update-publisher.pem')
    subprocess.run(['bash', str(panel / 'installer/provision-native-updates.sh'),
                    (panel / 'pin').read_text().strip()], check=True)
assert 'prepare-update' in props(request('/settings/operations')[2])['managedOperations']


if signed_source:
    previous = (panel / 'previous-sequence').read_text()
    source_sequence = {
        'b6f95da2ff94b1042da7e6474b03ebd041be8b6b': 11,
        'e9dc6c34a20df6ac1247d5a707e31ff0e6c10841': 12,
        '027243f788ff4429e94caa660e43389b12158748': 13,
        '3aa0c3243065dc3bb1b3de0006a19a984ec7e3a7': 14,
        '64ac074c291dcb09fb4428586deef76777258f90': 15,
        '4305eace44272e1d033269950646edaa72a7fd45': 16,
        '5b641bced8551da07bb76abcb4d1468a9de0adbc': 17,
        '5ff84c8732b20c3f276549b11894d2800f8250b9': 18,
        '45ae1028a0de9f0b416a55a5d7ec2e1030b03e93': 19,
        '1fe815c9d093be730f9ccfcd4ae8890967e5acca': 20,
        'bcfccb4df5b82aed958a974a881816fd95054635': 21,
        'dcb5968a79625ed8f7bdc2311749291ad8997fb6': 22,
    }[before.strip()]
    assert previous.startswith(str(source_sequence) + ' ' + before.strip() + ' ')
    with sequence_file.open('x') as stream:
        sequence_file.chmod(0o600)
        stream.write(previous)
    expected_sequence = str(source_sequence + 1) + ' ' + target + ' ' + (panel / 'assets/release.manifest').read_text().split('archive_sha256=')[1]


class LabAssets(http.server.SimpleHTTPRequestHandler):
    def __init__(self, *args, **kwargs):
        super().__init__(*args, directory=str(panel / 'assets'), **kwargs)

    def translate_path(self, path):
        tag, name = path.lstrip('/').split('/')
        assert tag in ('invalid', 'lab', 'tampered', 'engineering-lab') and name in ('release.sig', 'release.manifest', 'release.tar.gz')
        if tag == 'tampered' and name == 'release.tar.gz':
            return str(panel / 'assets/tampered.tar.gz')
        return str(panel / 'assets' / ('invalid.sig' if tag == 'invalid' and name == 'release.sig' else name))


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
    logs = set(Path('/var/log').glob('nexvary-update-*.log'))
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
            if record['state'] == 'failed' and action == 'update':
                events = []
                for log in set(Path('/var/log').glob('nexvary-update-*.log')) - logs:
                    for line in log.read_text(errors='replace').splitlines():
                        if line in ('panel_conflict=billing_rate_versions_duplicate_relation', 'panel_rollback=verified') or re.fullmatch(
                            r'panel_failure stage=(preflight|admission|staging|activation|migrate|cache|services|verification|rollback) '
                            r'reason=(precondition_failed|source_health_failed|switch_pid_invalid|history_changed|unreviewed_migration|digest_mismatch|staging_failed|'
                            r'switch_failed|scheduler_busy|migration_failed|cache_failed|restart_failed|health_check_failed|restore_failed)', line
                        ):
                            events.append(line)
                            print(line, flush=True)
                if expected == 'failed' and signed_source:
                    assert events == ['panel_conflict=billing_rate_versions_duplicate_relation',
                                      'panel_failure stage=migrate reason=migration_failed',
                                      'panel_rollback=verified'], 'Missing collision or verified rollback evidence'
            if record['state'] != expected:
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
    snapshot = retention('seed')
    status, _, releases = request('/settings/operations/releases?channel=development')
    assert status == 200
    assert json.loads(releases)['managedReleases'] == ['engineering-lab']
    tag = json.loads(releases)['available']
    print('PASS source owner discovery via synthetic cached release index')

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
start_panel = time.monotonic()
assert operation('prepare-update', tag)['prepared'] == tag
assert marker.read_text() == before
if signed_source:
    assert sequence_file.read_text() == previous
apply_tag = tag if signed_source else None
print('PASS authenticated owner prepared verified application archive')
# The collision fixture targets billing DDL introduced in 12, already present on 12.
if (panel / 'from').is_file() and (not signed_source or source_sequence == 11):
    assert retention('conflict') == snapshot
    assert operation('update', apply_tag, expected='failed')['prepared'] == tag
    assert marker.read_text() == before and (app / '.env').read_bytes() == original_env
    assert not Path('/etc/nexvary/panel-pending').exists()
    assert (app / 'storage').stat().st_ino == storage and property_value('MainPID', 'freeswitch.service') == fs
    if signed_source:
        assert sequence_file.read_text() == expected_sequence
    assert retention('clear-conflict') == snapshot
    print('PASS injected migration collision recovered original code, environment and storage')
start_apply = time.monotonic()
assert not operation('update', apply_tag)['prepared']
if signed_source:
    assert sequence_file.read_text() == expected_sequence
    print('PASS sequence', source_sequence, 'to', source_sequence + 1, 'and exact admitted digest')
print('panel_elapsed_seconds', int(time.monotonic() - start_panel), 'apply_with_totp_seconds', int(time.monotonic() - start_apply))
if (panel / 'from').is_file():
    assert props(request('/settings/operations')[2])['update']['channel'] == 'development'
    assert retention('check') == snapshot
    print('PASS tenant, 109/110, offline gateway, NAT/TLS, route, CDR, MFA, SMTP, fax, device token, balance, tariff, invoice, queue and synthetic storage WAVs preserved')
assert marker.read_text().strip() == target
if signed_source:
    assert (app / '.env').read_bytes() == original_env
    assert not Path('/etc/nexvary/panel-fax-target').exists()
else:
    assert (app / '.env').read_bytes() == original_env + (
        b'\nFREESWITCH_FAX_DIR=/var/lib/nexvary-fax\nNEXVARY_FAX_PDF_BINARY=/usr/bin/tiff2pdf\n'
        b'NEXVARY_FAX_PDF_RENDERER=/usr/bin/gs\nNEXVARY_FAX_OUTBOX_ENABLED=true\n'
        b'NEXVARY_FAX_EMAIL_ENABLED=true\nNEXVARY_FAX_EXTERNAL_ENABLED=false\n')
    assert not fax_request.exists()
    assert all(os.access(f, os.X_OK) for f in ('/usr/bin/gs', '/usr/bin/tiff2pdf'))
    assert Path('/var/lib/nexvary-fax').stat().st_mode & 0o7777 == 0o2770
assert (app / 'storage').stat().st_ino == storage and property_value('MainPID', 'freeswitch.service') == fs
assert not Path('/etc/nexvary/panel-pending').exists()
assert props(request('/settings/operations')[2])['managedOperations'] == ['prepare-update', 'update']
print('PASS panel activated', target, 'preserved settings, unchanged storage and FreeSWITCH PID')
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
