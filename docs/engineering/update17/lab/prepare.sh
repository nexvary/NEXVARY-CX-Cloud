#!/bin/bash
set -euo pipefail
[[ -f /.dockerenv && $DB_DATABASE == queue_lab && $DB_HOST == /tmp && $APP_ENV == testing ]]
bash scripts/queue-lab/db.sh
umask 077
printf 'NEXVARY_OUTBOUND_ADMISSION_URL=http://127.0.0.1:8844\nNEXVARY_OUTBOUND_ADMISSION_SECRET=%s\nNEXVARY_CDR_SECRET=%s\n' \
    "$(openssl rand -hex 36)" "$(openssl rand -hex 36)" >>.env
lua scripts/qa-privacy.lua
php /lab/seed.php
python3 - <<'PY'
import math
from pathlib import Path
for freq in [550, 660]:
    Path(f"/tmp/{freq}.ulaw").write_bytes(bytes(
        0x90 if math.sin(2*math.pi*freq*i/8000) > 0 else 0x10 for i in range(8000)
    ))
PY
