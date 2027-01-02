#!/bin/bash
set -euo pipefail
[[ -f /.dockerenv && ${CX_VM_LAB:-} == ephemeral && ${DB_HOST:-} == /tmp && ${DB_DATABASE:-} == cx_vm_test ]] || exit 1
export PATH=/usr/lib/postgresql/17/bin:$PATH
export PGHOST=/tmp PGPORT=55791 PGUSER=postgres
runuser -u postgres -- initdb -D /tmp/vm-pg --auth-local=trust --auth-host=reject --locale=C.UTF-8 >/dev/null
runuser -u postgres -- pg_ctl -D /tmp/vm-pg -o "-k /tmp -p 55791 -c listen_addresses=''" -l /tmp/vm-pg/log start
createdb "$DB_DATABASE"
mkdir -p storage/framework/{cache/data,sessions,views} storage/logs bootstrap/cache
touch .env
export FREESWITCH_ESL_PASSWORD="$(cat /tmp/esl)"
python3 - <<'PY'
import math, os, struct, wave
duration = int(os.environ['CX_VM_TEST_CAP']) + 20 if os.environ.get('CX_VM_TEST_CAP') else 20
if os.environ.get('CX_VM_SHORT') == '1':
    assert duration == 50
    duration = 16
with wave.open('/usr/local/var/lib/freeswitch/storage/caller.wav', 'wb') as audio:
    audio.setparams((1, 2, 8000, 0, 'NONE', 'NONE'))
    audio.writeframes(b''.join(struct.pack('<h', int(15000 * math.sin(2 * math.pi * i * 770 / 8000)))
                               for i in range(8000 * duration)))
PY
php vendor/bin/pest --colors=never --fail-on-warning --fail-on-skipped tests/Feature/NativeVoicemailTest.php >/tmp/result 2>&1 ||
    { grep -Eo "(NativeVoicemailTest.php:[0-9]+|[A-Za-z]+Exception|[A-Za-z]+Error)" /tmp/result | sort -u || true; echo "Voicemail integration failed. Synthetic messages and raw events suppressed." >&2; exit 1; }
grep "1 passed" /tmp/result
if [[ -n ${CX_VM_TEST_CAP:-} ]]; then cat /tmp/verified-frames; fi
