#!/bin/bash
# Build an operator-reviewed bootstrap using the exact release archive digest.
set -euo pipefail

if [[ $# -ne 4 ]]; then
  printf 'Usage: bash installer/generate-bootstrap.sh VERSION COMMIT SHA256 HTTPS_ARCHIVE_URL > bootstrap.sh\n' >&2
  exit 2
fi
version=$1 commit=$2 digest=$3 url=$4
[[ "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+(-[a-zA-Z0-9.]+)?$ &&
   "$commit" =~ ^[a-f0-9]{40}$ && "$digest" =~ ^[a-f0-9]{64}$ &&
   "$url" =~ ^https://[a-zA-Z0-9.-]+/[a-zA-Z0-9./_-]+$ &&
   ( "${url##*/}" == "nexvary-cx-${version}.tar.gz" ||
       "${url##*/}" == "nexvary-cx-${version}-trixie-amd64.tar.gz" ||
       "${url##*/}" == "nexvary-cx-${version}-bookworm-amd64.tar.gz" ) ]] ||
  { printf 'Invalid fixed release identity, SHA-256 or archive URL.\n' >&2; exit 2; }

sed -e "s|@VERSION@|$version|" -e "s|@COMMIT@|$commit|" -e "s|@SHA256@|$digest|" -e "s|@URL@|$url|" \
  "$(dirname -- "${BASH_SOURCE[0]}")/nexvary-bootstrap.sh"
