"""Restore the post-upgrade lab DB into a disposable database on this guest."""
import os
import re
import socket
import subprocess
import tempfile
import uuid
from pathlib import Path


def require(ok):
    if not ok:
        raise RuntimeError('Isolated DB restore check failed')


def pg(*args, **kwargs):
    return subprocess.run(['runuser', '-u', 'postgres', '--', *args], cwd='/tmp',
                          check=True, timeout=120, **kwargs)


def inventory(db):
    query = """SELECT tablename FROM pg_tables WHERE schemaname='public' ORDER BY 1"""
    tables = pg('psql', '-XAtqc', query, db, stdout=subprocess.PIPE, text=True).stdout.splitlines()
    selected = sorted(set(tables).intersection({
        'tenants', 'users', 'extensions', 'outbound_routes', 'sip_profiles', 'pbx_fax_inboxes',
        'billing_hold_history', 'billing_hold_coverage', 'billing_invoice_entries', 'cdr_settlement_conflicts', 'provider_reconciliations',
        'billing_accounts', 'billing_ledger_entries', 'outbound_call_reservations', 'call_charges',
        'voicemail_folders', 'billing_rate_versions', 'invoices', 'tariff_archives', 'invoice_receipts', 'extension_tariff_events', 'billing_alerts', 'device_subscriptions', 'device_outbox', 'fax_mail_claims', 'fax_usage', 'rate_tables', 'rates', 'personal_access_tokens',
        'trunks', 'call_records', 'organization_settings', 'recording_holds', 'migrations', 'queue_callbacks', 'call_queue_memberships', 'call_queues', 'voicemail_mailboxes', 'fax_attempts', 'fax_contacts', 'fax_drafts'
    }))
    require({'users', 'migrations'}.issubset(selected) and len(selected) >= 4)
    queries = [f"""SELECT count(*), md5(string_agg(d, '' ORDER BY d))
                   FROM (SELECT md5(row_to_json(t)::text) AS d FROM "{name}" t) a""" for name in selected]
    rows = pg('psql', '-XAtqc', ' UNION ALL '.join(queries), db, stdout=subprocess.PIPE, text=True)
    return tables, selected, rows.stdout


def failure_checks(shadow, expected):
    # Only an independently restored DB may be made unavailable.
    require(re.fullmatch('restore_[0-9a-f]{32}', shadow))
    pg('psql', '-XAtqc', f'ALTER DATABASE {shadow} ALLOW_CONNECTIONS false', 'postgres')
    try:
        try:
            pg('psql', '-XAtqc', 'SELECT 1', shadow, stderr=subprocess.PIPE)
        except subprocess.CalledProcessError as exc:
            require(exc.returncode == 2)
        else:
            raise RuntimeError('Shadow database still accepted connections')
    finally:
        pg('psql', '-XAtqc', f'ALTER DATABASE {shadow} ALLOW_CONNECTIONS true', 'postgres')
    require(inventory(shadow) == expected)
    print('PASS restored database refused connections and recovered unchanged')

    # Never fill the VM root volume. Exhaust only this 64 KiB private filesystem.
    with tempfile.TemporaryDirectory() as mount:
        subprocess.run(['mount', '-t', 'tmpfs', '-o', 'size=64k,mode=0700,nodev,nosuid,noexec',
                        'tmpfs', mount], check=True)
        try:
            partial = Path(mount) / 'broken.dump'
            with partial.open('wb') as output:
                try:
                    pg('pg_dump', '-Fc', '-Z0', shadow, stdout=output, stderr=subprocess.PIPE)
                except subprocess.CalledProcessError:
                    require(os.statvfs(mount).f_bavail == 0)
                else:
                    raise RuntimeError('Expected a storage error')
            try:
                pg('pg_restore', '-f', '/dev/null', stdin=partial.open('rb'), stderr=subprocess.PIPE)
            except subprocess.CalledProcessError:
                print('PASS full tmpfs failed backup, incomplete archive rejected')
            else:
                raise RuntimeError('Truncated backup was readable')
        finally:
            subprocess.run(['umount', mount], check=True)
    require(inventory(shadow) == expected)


def main():
    require(socket.gethostname() == 'cx-isolated' and os.geteuid() == 0)
    require(Path('/root/lab/panel/target').read_bytes() == Path('/etc/nexvary/installed_revision').read_bytes())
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
    require((panel / 'previous-sequence').read_text().startswith(f'{sequence} {source} '))
    require(Path('/etc/nexvary/update-sequence').read_text().startswith(f'{sequence + 1} {target} '))
    php = r"""require 'vendor/autoload.php';
    $app = require 'bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    echo $app['db']->connection()->getDatabaseName();"""
    source = subprocess.check_output(['runuser', '-u', 'nexvary', '--', 'php8.3', '-r', php],
                                     cwd='/var/www/nexvary-cx', text=True).strip()
    require(re.fullmatch('[a-z][a-z0-9_]{1,62}', source))
    shadow = 'restore_' + uuid.uuid4().hex
    with tempfile.TemporaryFile() as archive:
        expected = inventory(source)
        pg('pg_dump', '-Fc', '--no-owner', '--no-acl', source, stdout=archive)
        archive.seek(0)
        pg('createdb', '-T', 'template0', shadow)
        try:
            pg('pg_restore', '-x', '--no-owner', '--exit-on-error', '-d', shadow, stdin=archive)
            require(inventory(shadow) == expected)
            failure_checks(shadow, expected)
        finally:
            pg('dropdb', shadow)
    print('PASS PostgreSQL backup and isolated restore', len(expected[0]), 'tables, row checks', expected[1])


if __name__ == '__main__':
    main()
