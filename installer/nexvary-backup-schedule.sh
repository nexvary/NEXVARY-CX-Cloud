#!/usr/bin/env bash
set -euo pipefail

installer_dir=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)
# shellcheck source=installer/lib/backup-schedule.sh
source "$installer_dir/lib/backup-schedule.sh"

case "${1:---help}" in
  --help|-h)
    printf 'Usage: sudo nexvary backup --schedule [--dry-run|--apply] <public-recovery-key> <private-backup-directory>\n'
    exit 0 ;;
  --dry-run) mode=plan ;;
  --apply) mode=apply ;;
  *) printf 'Unknown backup scheduling option.\n' >&2; exit 2 ;;
esac
[[ $# -eq 3 ]] || { printf 'Provide the public key and backup directory.\n' >&2; exit 2; }

if [[ "$mode" == apply ]]; then
  (( EUID == 0 )) || { printf 'Scheduling a backup requires an administrator.\n' >&2; exit 1; }
  install -d -o root -g root -m 0750 /run/nexvary
  exec 9>>/run/nexvary/install.lock
  flock -n 9 || { printf 'Another NEXVARY installation action is running.\n' >&2; exit 1; }
fi

nx_backup_schedule '' "$installer_dir" "$2" "$3" "$mode"
