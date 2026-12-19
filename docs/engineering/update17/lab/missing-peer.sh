#!/bin/bash
# Run the same policy fixture with no local destination identity on the B leg.
set -euo pipefail
cd "$(git rev-parse --show-toplevel)"
source <(sed '/^configure$/,$d' docs/engineering/update17/lab/policies.sh)
sed 's/\[dialed_user=\$1,dialed_domain=${domain_name}\]//' "$lab/policies.php" | docker exec -i "$web" php | grep '^west applied'
trial east 4101 2 5630
