#!/bin/bash
set -euo pipefail
export DEBIAN_FRONTEND=noninteractive
source /etc/os-release
[[ "$VERSION_CODENAME" == "$1" && "$(dpkg --print-architecture)" == amd64 ]]
apt-get -o Acquire::Retries=3 update
apt-get -y --no-install-recommends install /packages/*.deb openssl
# Check both the Debian metadata install and the actual isolated deployment helpers.
source /repo/installer/lib/native-packages.sh
source /repo/installer/lib/freeswitch.sh
commit=$(dpkg-deb -f /packages/nexvary-frontend*.deb X-Nexvary-Commit)
mkdir /tmp/installer-check
tar -xzf /repo/rehearsal/*.tar.gz --strip-components=1 -C /tmp/installer-check
(
  # Use an independent process for alternate test prefixes.
  exec bash -seu -o pipefail -s "$commit" "$1" "$NX_FS_SOURCE_REVISION" <<'CHECK'
source /repo/installer/lib/native-packages.sh
NX_FS_SOURCE_REVISION=$3
NX_FS_INSTALL_PREFIX=/tmp/fixture-fs
NX_FS_DEPENDENCY_PREFIX=/tmp/fixture-libs
NX_APP_USER=nobody
install -d -o nobody /tmp/frontend-check/public
nx_unpack_native_freeswitch /tmp/installer-check/installer "$1" "$2"
nx_native_frontend /tmp/frontend-check /tmp/installer-check/installer "$1" "$2"
cmp /tmp/fixture-fs/bin/freeswitch /usr/local/freeswitch/bin/freeswitch
diff -qr /tmp/frontend-check/public/build /usr/share/nexvary/build
CHECK
)
test -s /usr/share/nexvary/build/manifest.json
cd /usr/local/freeswitch
for binary in bin/freeswitch bin/fs_cli mod/*.so; do
  dependencies=$(ldd "$binary")
  if grep -F 'not found' <<< "$dependencies"; then echo "Unresolved dependency in $binary"; exit 1; fi
done
bin/freeswitch -version | grep -F '1.10.11'
