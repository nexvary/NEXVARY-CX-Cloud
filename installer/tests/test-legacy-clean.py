from contextlib import ExitStack
import importlib.util
import json
import os
from types import SimpleNamespace
from pathlib import Path
import socket
from tempfile import TemporaryDirectory
import threading
import unittest
from unittest.mock import patch

spec = importlib.util.spec_from_file_location('legacy_clean', Path(__file__).resolve().parents[1] / 'legacy-clean.py')
clean = importlib.util.module_from_spec(spec)
spec.loader.exec_module(clean)

HOST = 'cx.erthi.org'
SITE = r'''server {
    server_name cx.erthi.org;
    listen 443 ssl;
    ssl_certificate /etc/letsencrypt/live/cx.erthi.org/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/cx.erthi.org/privkey.pem;
    root /srv/nexvary-cx-web-5d90d10/public;
    location / { try_files $uri /index.php$is_args$args; }
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }
}
server {
    server_name cx.erthi.org;
    listen 80;
    return 301 https://$host$request_uri;
}
'''


class LegacyCleanTest(unittest.TestCase):
    def test_interrupted_cutover_inventory_preserves_remnants_and_redacts_secrets(self):
        with TemporaryDirectory() as folder:
            root = Path(folder)
            app = root / 'nexvary-cx-managed'
            app.mkdir()
            old = (root / 'nexvary-cx-web', root / 'nexvary-cx-web-5d90d10')
            old[0].mkdir()
            archive = root / '.nexvary-cx-retired-fixture1'
            archive.mkdir(mode=0o700)
            (archive / old[1].name).mkdir()
            (archive / 'setup-token').write_text('synthetic-secret-that-must-not-print')
            (archive / 'plan.json').write_text(json.dumps({
                'profile': 'debian13-legacy-fusionpbx',
                'domain': 'recovery.example.test',
                'database': 'nexvary_cx_clean_recovery',
                'site': '/etc/nginx/sites-available/recovery.example.test',
                'release': '5' * 40,
            }))
            with (patch.object(clean, 'APP', app), patch.object(clean, 'OLD', old),
                  patch.object(clean, 'trusted', return_value=True),
                  patch.object(clean, 'pg', return_value='nexvary_cx_clean_recovery') as postgres):
                status = clean.recovery_status(archive)
            self.assertTrue(status['planned_database_or_role_present'])
            self.assertTrue(status['application_tree_present'])
            self.assertFalse(status['completion_marker_present'])
            self.assertFalse(status['mutations_performed'])
            self.assertTrue(status['legacy_paths'][1]['in_recovery'])
            self.assertTrue((archive / 'setup-token').is_file())
            self.assertNotIn('synthetic-secret', json.dumps(status))
            self.assertTrue(postgres.call_args.args[0].startswith('BEGIN READ ONLY;'))

    def test_dedicated_vhost_changes_only_document_root_and_app_socket(self):
        old, cert, key, rendered, upstream = clean.rewrite_site(SITE, HOST)
        self.assertEqual(old, clean.OLD[1])
        self.assertEqual(upstream, Path('/run/php/php8.3-fpm.sock'))
        self.assertEqual(rendered, SITE.replace(str(old), str(clean.APP))
                         .replace('/run/php/php8.3-fpm.sock', clean.SOCKET))
        self.assertIn(str(cert), rendered)
        self.assertIn(str(key), rendered)

    def test_custom_socket_matches_included_pool_alongside_the_default_pool(self):
        custom = Path('/run/php/nexvary-cx-web.sock')
        site = SITE.replace('/run/php/php8.3-fpm.sock', str(custom))
        self.assertEqual(clean.rewrite_site(site, HOST)[-1], custom)
        with TemporaryDirectory() as temp, patch.object(clean, 'trusted', return_value=True):
            root = Path(temp)
            pools = root / 'pool.d'
            pools.mkdir()
            main = root / 'php-fpm.conf'
            main.write_text(f'[global]\ninclude = {pools}/*.conf\n')
            (pools / 'www.conf').write_text('[www]\nlisten = /run/php/php8.3-fpm.sock\n')
            (pools / 'nexvary.conf').write_text('[nexvary-cx-web]\nlisten = "/var/run/php/$pool.sock" ; existing pool\n')
            self.assertEqual(clean.fpm_pool(main, custom), 'nexvary-cx-web')
            (pools / 'other.conf').write_text(f'[other]\nlisten = {custom}\n')
            with self.assertRaisesRegex(RuntimeError, 'exactly one pool'):
                clean.fpm_pool(main, custom)

    def test_requires_a_real_listening_socket_and_rejects_a_stale_path(self):
        with TemporaryDirectory() as temp, socket.socket(socket.AF_UNIX) as listener:
            path = Path(temp) / 'nexvary-cx-web.sock'
            listener.bind(str(path))
            listener.listen()
            self.assertEqual(clean.listening_inode(path), str(os.fstat(listener.fileno()).st_ino))
            listener.close()
            with self.assertRaisesRegex(RuntimeError, 'live listener'):
                clean.listening_inode(path)

    def test_removes_only_the_known_setup_deny_location(self):
        legacy = SITE.replace('    location / {', '    location = /setup { return 403; }\n    location = /webhooks { return 404; }\n    location / {')
        replacement = clean.rewrite_site(legacy, HOST)[3]
        self.assertNotIn('location = /setup ', replacement)
        self.assertIn('location = /webhooks { return 404; }', replacement)

    def test_uses_the_packaged_composer_when_the_local_wrapper_fails(self):
        with TemporaryDirectory() as directory:
            root = Path(directory)
            for prefix in ('usr/local/bin', 'usr/bin'):
                tool = root / prefix / 'composer'
                tool.parent.mkdir(parents=True)
                tool.touch()

            def probe(*args, **kwargs):
                if '/usr/local/' in args[1]:
                    raise RuntimeError('Broken local wrapper')
                return 'Composer version 2.8.8'

            with patch.object(clean, 'Path', side_effect=lambda value: root / value.lstrip('/')), \
                    patch.object(clean, 'trusted', return_value=True), patch.object(clean, 'run', side_effect=probe):
                self.assertEqual(clean.packaged_tool('composer', '8.3'), str(root / 'usr/bin/composer'))

    def test_refuses_other_www_roots_and_hosts_and_extra_fastcgi_handlers(self):
        for site in (SITE.replace('cx.erthi.org;', 'cx.erthi.org other.test;', 1),
                     SITE.replace('/srv/nexvary-cx-web-5d90d10/public', '/var/www/fusionpbx'),
                     SITE.replace('listen 80;', 'listen 80;\n    fastcgi_pass unix:/run/php/other.sock;'),
                     SITE.replace('listen 80;', 'listen 80;\n    alias /srv/nexvary-cx-web/public;')):
            with self.subTest(site=site), self.assertRaises(RuntimeError):
                clean.rewrite_site(site, HOST)

    def test_legacy_dotenv_is_data_and_duplicate_keys_and_symlinks_are_rejected(self):
        with TemporaryDirectory() as temp:
            env = Path(temp) / '.env'
            env.write_text("APP_URL='https://cx.erthi.org'\nFREESWITCH_ESL_PASSWORD='dummy$literal'\nAPP_KEY=sensitive\n")
            self.assertEqual(clean.settings(env), {'APP_URL': 'https://cx.erthi.org',
                                                  'FREESWITCH_ESL_PASSWORD': 'dummy$literal'})
            alias = Path(temp) / 'alias'
            alias.symlink_to(env)
            with self.assertRaises(RuntimeError):
                clean.settings(alias)
            env.write_text('DB_DATABASE=one\nDB_DATABASE=two\n')
            with self.assertRaises(RuntimeError):
                clean.settings(env)

    def test_only_auth_and_status_are_sent_to_esl(self):
        with socket.socket() as receiver:
            receiver.bind(('127.0.0.1', 0))
            receiver.listen()
            commands = []
            socket_connect = socket.create_connection

            def serve():
                with receiver.accept()[0] as conn, conn.makefile('rb') as stream:
                    conn.sendall(b'Content-Type: auth/request\n\n')
                    commands.append(stream.readline().strip())
                    stream.readline()
                    conn.sendall(b'Reply-Text: +OK accepted\n\n')
                    commands.append(stream.readline().strip())
                    stream.readline()
                    conn.sendall(b'Content-Type: api/response\nContent-Length: 2\n\nUP')

            peer = threading.Thread(target=serve, daemon=True)
            peer.start()
            with patch.object(clean.socket, 'create_connection',
                              side_effect=lambda address, timeout: socket_connect(receiver.getsockname(), timeout=timeout)):
                clean.probe_esl('fixture-secret')
            peer.join(timeout=5)
            self.assertEqual(commands, [b'auth fixture-secret', b'api status'])
            with self.assertRaises(RuntimeError):
                clean.probe_esl('secret\n\napi shutdown')

    def test_cutover_and_health_failure_preserve_shared_state(self):
        for healthy in (True, False):
            with self.subTest(healthy=healthy), TemporaryDirectory() as temp, ExitStack() as mocks:
                root = Path(temp)
                old = (root / 'cx-original', root / 'cx-versioned')
                for path in old:
                    path.mkdir()
                    (path / 'storage-fixture').write_text('legacy-data')
                site = root / 'active-vhost'
                site.write_text('original vhost')
                archive, destination, unit = root / 'archive', root / 'new-app', root / 'cx.service'
                archive.mkdir(mode=0o700)
                uid = SimpleNamespace(pw_uid=800, pw_gid=800, pw_shell='/usr/sbin/nologin', pw_dir=temp)
                revision = 'c' * 40
                plan = {
                    'domain': HOST, 'database': 'nexvary_cx_clean_test', 'release': revision,
                    'php': '8.3', 'php_socket': '/run/php/nexvary-cx-web.sock',
                    'freeswitch_pid': '236', 'missing': [],
                    'retire': [[str(p), str(p), p.stat().st_dev, p.stat().st_ino] for p in old],
                }
                commands = []

                def command(*args, **kwargs):
                    commands.append(args)
                    if 'rev-parse' in args:
                        return revision
                    if 'mkdir' in args:
                        Path(args[-1]).mkdir(parents=True, exist_ok=True)
                    if args[-2:] == ('run', 'build'):
                        manifest = destination / 'public/build/manifest.json'
                        manifest.parent.mkdir(parents=True)
                        manifest.write_text('{}')
                    if 'extension_loaded' in str(args):
                        return '1'
                    if args[0] == 'curl':
                        if args[-1].endswith('/setup'):
                            return '{&quot;preconfiguredFusionPbx&quot;:true}'
                        return json.dumps({'status': 'ok' if healthy else 'error'})
                    if args[:2] == ('systemctl', 'show'):
                        return '236'
                    if args[0] == 'openssl':
                        return 'fixture-key'
                    return ''

                mocks.enter_context(patch.multiple(clean, OLD=old, APP=destination, UNIT_FILE=unit))
                mocks.enter_context(patch.object(clean, 'run', side_effect=command))
                sql = mocks.enter_context(patch.object(clean, 'pg'))
                esl = mocks.enter_context(patch.object(clean, 'probe_esl'))
                mocks.enter_context(patch.object(clean, 'check_legacy_writers'))
                mocks.enter_context(patch.object(clean.tempfile, 'mkdtemp', return_value=str(archive)))
                mocks.enter_context(patch.object(clean.pwd, 'getpwnam', return_value=uid))
                mocks.enter_context(patch.object(clean.os, 'getgrouplist', return_value=[800]))
                mocks.enter_context(patch.object(clean.os, 'chown'))
                mocks.enter_context(patch.object(clean, 'php_fpm', return_value='/usr/sbin/php-fpm8.3'))
                mocks.enter_context(patch.object(clean, 'legacy_php', return_value={'php': '8.3'}))
                mocks.enter_context(patch.object(clean, 'packaged_tool', return_value='/usr/bin/composer'))
                ready = mocks.enter_context(patch.object(clean, 'wait_fpm_socket'))
                dump = mocks.enter_context(patch.object(clean.subprocess, 'run'))
                args = (plan, site, 'original vhost', 'replacement vhost', 'fixture-esl')
                if healthy:
                    clean.install(args)
                    self.assertEqual(site.read_text(), 'replacement vhost')
                    for path in old:
                        self.assertFalse(path.exists())
                        self.assertEqual((archive / path.name / 'storage-fixture').read_text(), 'legacy-data')
                    self.assertEqual(esl.call_count, 2)
                else:
                    with self.assertRaisesRegex(RuntimeError, 'HTTPS health'):
                        clean.install(args)
                    self.assertEqual(site.read_text(), 'original vhost')
                    self.assertTrue(all(path.exists() for path in old))
                    self.assertIn(('systemctl', 'disable', '--now', clean.UNIT), commands)
                self.assertEqual(dump.call_args.args[0][-1], clean.OLD_DB)
                self.assertNotIn(clean.OLD_DB, sql.call_args.args[0])
                self.assertFalse(any('restart' in cmd or
                                     ('freeswitch' in cmd and cmd[:2] != ('systemctl', 'show')) for cmd in commands))
                self.assertEqual((os.stat(archive).st_mode & 0o777), 0o700)


if __name__ == '__main__':
    unittest.main()
