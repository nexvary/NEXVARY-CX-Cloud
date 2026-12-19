"""Smoke test the upgraded HTTPS phone API. Disposable Debian guest only."""
import base64
import json
import os
import re
from pathlib import Path
import socket
import ssl
import subprocess
import urllib.error
import urllib.request
import uuid


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args):
        return None


app = Path('/var/www/nexvary-cx')
assert socket.gethostname() == 'cx-isolated' and os.geteuid() == 0
assert Path('/root/lab/panel/target').read_bytes() == Path('/etc/nexvary/installed_revision').read_bytes()
panel = Path('/root/lab/panel')
source = (panel / 'from').read_text().strip()
sequence = {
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
}[source]
target = (panel / 'target').read_text().strip()
assert (panel / 'previous-sequence').read_text().startswith(f'{sequence} {source} ')
assert Path('/etc/nexvary/update-sequence').read_text().startswith(f'{sequence + 1} {target} ')
domain = 'pbx.nexvary.test'
assert socket.gethostbyname(domain) == '127.0.0.1'
client = urllib.request.build_opener(urllib.request.ProxyHandler({}), NoRedirect(),
                                    urllib.request.HTTPSHandler(context=ssl.create_default_context()))


def api(path, token=None, body=None, expected=200, reason=None):
    headers = {'Accept': 'application/json', 'Content-Type': 'application/json'}
    if token:
        headers['Authorization'] = 'Bearer ' + token
    req = urllib.request.Request('https://' + domain + '/api/mobile/v1/phone/' + path,
                                 data=json.dumps(body).encode() if body is not None else None, headers=headers)
    try:
        response = client.open(req, timeout=20)
    except urllib.error.HTTPError as error:
        response = error
    with response:
        assert response.code == expected, (path.split('/')[0], response.code, expected)
        if path == 'preview':
            assert re.fullmatch('[0-9a-f]{32}', response.headers.get('X-Request-ID', ''))
            if reason:
                assert response.headers.get('X-Preview-Error') == reason
        return json.load(response) if expected == 200 else None


def refresh(tenant=None):
    args = ['runuser', '-u', 'nexvary', '--']
    if tenant:
        args += ['env', 'NEXVARY_PHONE_TENANT_ID=' + str(uuid.UUID(tenant))]
    subprocess.run(args + ['php8.3', 'artisan', 'config:cache', '--no-interaction'],
                   check=True, cwd=app, stdout=subprocess.DEVNULL)
    # In this disposable guest, wait for the new FPM master to signal readiness.
    # A reload only queues SIGUSR2 and can race the first HTTPS assertion.
    subprocess.run(['systemctl', 'restart', 'php8.3-fpm'], check=True)
    subprocess.run(['systemctl', 'is-active', '--quiet', 'php8.3-fpm'], check=True)


api('directory', expected=404)
fixture = json.loads(subprocess.check_output(['runuser', '-u', 'nexvary', '--', 'php8.3', '--', 'phone'],
                                            input=Path('/root/lab/panel/retention.php').read_bytes(), cwd=app))
try:
    refresh(fixture['tenant'])
    api('directory', expected=401)
    a, b = [api('login', body={'number': n, 'password': fixture[n]}) for n in ('109', '110')]
    if sequence in (13, 14, 15, 16, 17, 18, 19, 20, 21, 22):
        for session in (a, b):
            log = api('calls', session['token'])
            assert isinstance(log['calls'], list) and not log['more']
        print('PASS phone history endpoint under both upgraded line sessions')
    assert a['realm'] == b['realm'] == 'panel-lab.pbx' and a['tlsPort'] == b['tlsPort']
    lines = api('directory', a['token'])['lines']
    assert [line['number'] for line in lines] == ['109', '110']
    assert all('sip_password' not in line for line in lines)
    assert api('preview', a['token'], {'number': '110', 'mode': 'internal'})['id'] == b['id']
    api('preview', a['token'], {'number': '110', 'mode': 'external'}, expected=422)
    target = {'number': '+201000000000', 'mode': 'external'}
    api('preview', b['token'], target, expected=404)
    quote = {'target': target['number'], 'dial': '201000000000', 'route': fixture['route'],
             'id': fixture['gateway'], 'label': 'Preview lab'}
    for _ in range(2):
        assert api('preview', b['token'], dict(target, flexible=True)) == quote
    print('PASS external preview and confirmation for numeric route with unchanged international target')
    literal = {'number': '+12025550123', 'mode': 'external', 'flexible': True}
    for number in ('+12025550123', '12025550123'):
        result = api('preview', b['token'], dict(literal, number=number))
        assert result == dict(quote, target=number, dial=literal['number'], route=fixture['literal'])
    api('preview', b['token'], dict(literal, number='+12025550124'), 404, 'destination_unmatched')
    print('PASS HTTPS literal destination, both formats, mismatch and diagnostic headers')
    payload = {'text': 'اختبار داخلي', 'nonce': str(uuid.uuid4()), 'photo': fixture['photo']}
    sent = api('chat/' + b['id'], a['token'], payload)
    assert sent == api('chat/' + b['id'], a['token'], payload)
    messages = api('chat/' + a['id'], b['token'])['messages']
    assert len(messages) == 1 and messages[0]['text'] == payload['text'] and messages[0]['photo']
    photo = api('photo/' + str(sent['id']), b['token'])
    assert base64.b64decode(photo['photo'], validate=True).startswith(b'\xff\xd8')
    for line in (a, b):
        api('logout', line['token'], {})
        api('directory', line['token'], expected=401)
finally:
    refresh()
api('directory', expected=404)
print('PASS upgraded HTTPS phone API, tenant opt-in, directory, internal preview, Arabic chat, JPEG, dedup and logout')
