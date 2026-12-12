#!/bin/bash
set -euo pipefail
export DEBIAN_FRONTEND=noninteractive
source /etc/os-release
[[ "$VERSION_CODENAME" == "$1" && "$(dpkg --print-architecture)" == amd64 ]]
apt-get -o Acquire::Retries=3 update
apt-get -y --no-install-recommends install /packages/*.deb
test -s /usr/share/nexvary/build/manifest.json
cd /usr/local/freeswitch
for binary in bin/freeswitch bin/fs_cli mod/*.so; do
  dependencies=$(ldd "$binary")
  if grep -F 'not found' <<< "$dependencies"; then echo "Unresolved dependency in $binary"; exit 1; fi
done
bin/freeswitch -version | grep -F '1.10.11'
