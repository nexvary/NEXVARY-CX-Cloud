#!/usr/bin/env bash
set -euo pipefail

installer_dir=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)
# shellcheck source=installer/lib/uninstall.sh
source "$installer_dir/lib/uninstall.sh"

case "${1:---dry-run}" in
  --help|-h)
    printf 'Usage: sudo nexvary uninstall [--dry-run|--apply]\n'
    exit 0
    ;;
  --dry-run) mode=plan ;;
  --apply) mode=apply ;;
  *) printf 'Unknown uninstall option.\n' >&2; exit 2 ;;
esac
(( $# <= 1 )) || { printf 'Pass one uninstall option.\n' >&2; exit 2; }

if [[ "$mode" == apply ]]; then
  (( EUID == 0 )) || { printf 'Uninstall requires an administrator.\n' >&2; exit 1; }
  install -d -o root -g root -m 0750 /run/nexvary
  exec 9>>/run/nexvary/install.lock
  flock -n 9 || { printf 'Another NEXVARY installation action is running.\n' >&2; exit 1; }
fi

nx_uninstall '' /var/www/nexvary-cx /var/lib/nexvary-uninstall "$mode"
