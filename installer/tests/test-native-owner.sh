#!/bin/bash
set -euo pipefail

installer=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)
source "$installer/lib/ui.sh"
source "$installer/lib/fresh.sh"
scratch=$(mktemp -d)
trap 'rm -rf -- "$scratch"' EXIT

NX_APP_USER=nexvary NX_APP_DIR=fixture
runuser() {
  local candidate
  read -r candidate
  [[ "$candidate" =~ ^[0-9a-f]{64}$ ]]
}
export -f runuser

for attempt in first second; do
  NX_FRESH_DIR="$scratch/$attempt"
  mkdir -m 0700 "$NX_FRESH_DIR"
  nx_fresh_create_owner > "$scratch/output" 2>&1
  cp "$NX_FRESH_DIR/owner-password.pending" "$scratch/$attempt.saved"
  nx_fresh_create_owner >> "$scratch/output" 2>&1
  [[ ! -s "$scratch/output" ]]
  cmp -s "$NX_FRESH_DIR/owner-password.pending" "$scratch/$attempt.saved"
done
! cmp -s "$scratch/first.saved" "$scratch/second.saved"
if (NX_OWNER_INTERACTIVE=0 nx_fresh_open_owner_terminal) > "$scratch/output" 2>&1; then exit 1; fi
grep -Fq 'Use an interactive SSH terminal' "$scratch/output"

if command -v script >/dev/null; then
  chmod 0700 "$scratch"
  cat > "$scratch/terminal.sh" <<'SCRIPT'
#!/bin/bash
set -euo pipefail
source "$1/lib/ui.sh"
source "$1/lib/fresh.sh"
NX_FRESH_DIR="$2"
NX_OWNER_INTERACTIVE=1
nx_fresh_open_owner_terminal
nx_fresh_display_owner > "$2/installer-log" 2>&1
nx_fresh_display_owner >> "$2/installer-log" 2>&1
SCRIPT
  chmod 0700 "$scratch/terminal.sh"
  env -u CI script -qec "'$scratch/terminal.sh' '$installer' '$scratch/first'" /dev/null |
    awk '/^Initial owner login: nexvary[.]com/ { name++ }
      /^Initial owner password: / { if (length($4) == 64 || length($4) == 65) shown++ }
      END { exit !(name == 1 && shown == 1) }'
  [[ ! -e "$scratch/first/owner-password.pending" && ! -s "$scratch/first/installer-log" ]]
fi
printf '%s\n' 'Native owner secrets are unique, resumable and terminal-only with one delivery.'
