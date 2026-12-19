#!/usr/bin/env bash
set -euo pipefail

repo_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"

docker run --rm --network none \
  -v "$repo_dir/installer:/opt/nexvary/installer/installer:ro" \
  -v "$repo_dir/INSTALL-NEXVARY.sh:/opt/nexvary/installer/INSTALL-NEXVARY.sh:ro" \
  debian:12 bash -euo pipefail -c '
    cd /opt/nexvary/installer
    awk "\$0 == \"WRAPPER\" {exit} copying {print} /^cat .*WRAPPER/ {copying=1}" \
      installer/nexvary-bootstrap.sh > /usr/local/bin/nexvary
    chmod +x /usr/local/bin/nexvary

    nexvary install --help | grep -Fx "Usage: sudo nexvary install [OPTIONS]"
    nexvary --help | grep -F "Debian 12, Debian 13 and Ubuntu 24.04 LTS"
    bash INSTALL-NEXVARY.sh --help | grep -Fx "Usage: sudo nexvary install [OPTIONS]"
    if output="$(nexvary install --unknown-option 2>&1)"; then
      echo "Unknown option unexpectedly accepted" >&2
      exit 1
    fi
    grep -Fx "Unknown option: --unknown-option" <<< "$output"
  '
