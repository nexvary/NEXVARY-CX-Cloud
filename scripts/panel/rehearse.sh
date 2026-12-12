#!/bin/bash
# Disposable CI runner only. No private signing key or production endpoint enters the VM.
set -euo pipefail
umask 077
[[ "$GITHUB_ACTIONS" == true && "$CANDIDATE" == "$(git -C baseline rev-parse HEAD)" ]]
export PANEL
PANEL=$(mktemp -d)
key=$(mktemp)
trap 'rm -rf -- "$PANEL"; rm -f -- "$key"' EXIT
mkdir -p "$PANEL/installer/lib" "$PANEL/assets"
cp UPDATE-NEXVARY.sh "$PANEL/"
cp installer/{provision-native-updates.sh,managed-operations.py} "$PANEL/installer/"
cp installer/lib/operations.sh "$PANEL/installer/lib/"
cp -r installer/managed-services "$PANEL/installer/"
cp scripts/panel/probe.py "$PANEL/"
bash scripts/panel/build.sh "$GITHUB_SHA" "$PANEL/assets"
echo "$GITHUB_SHA" > "$PANEL/target"
openssl genpkey -quiet -algorithm RSA -pkeyopt rsa_keygen_bits:3072 -out "$key"
openssl pkey -in "$key" -pubout -out "$PANEL/test-public.pem"
openssl pkey -in "$key" -pubout -outform DER | sha256sum | cut -d' ' -f1 > "$PANEL/pin"
(
  cd "$PANEL/assets"
  printf 'schema=nexvary-update-v1\npublisher_key_sha256=%s\nsequence=1\nfrom_revision=%s\ntarget_revision=%s\narchive_sha256=%s\n' \
    "$(<../pin)" "$CANDIDATE" "$GITHUB_SHA" "$(sha256sum release.tar.gz | cut -d' ' -f1)" > release.manifest
  openssl dgst -sha256 -sign "$key" -out release.sig release.manifest
  openssl dgst -sha256 -verify ../test-public.pem -signature release.sig release.manifest
)
# Only substitute the download origin in this private copy. Keep TLS, signature and apply checks.
sed -i 's|https://github.com/{REPOSITORY}/releases/download/|https://pbx.nexvary.test:14443/|' "$PANEL/installer/managed-operations.py"
cd baseline
# Run the pinned, previously qualified installation and owner enrollment first.
sed -i '/^cp scripts\/qa-debian-vm\/{guest.sh,probe.py}/a cp -a "$PANEL" "$dir/lab/panel"' scripts/qa-debian-vm/host.sh
sed -i '/^# Additional isolated QA test/,$d' scripts/qa-debian-vm/probe.py
echo 'exec(compile(Path("panel/probe.py").read_bytes(), "panel/probe.py", "exec"))' >> scripts/qa-debian-vm/probe.py
# A failed baseline download must remain visible and must not be counted as panel acceptance.
sed -i '/^    result = terminal(args)$/a\    if result.returncode and mode == "install" and b"Application staging failed at composer (exit 100)" in result.stdout:\n        print("Baseline Composer exit 100. Retrying the identical installer once from its checkpoint.")\n        time.sleep(10)\n        result = terminal(args)' scripts/qa-debian-vm/probe.py
bash scripts/qa-debian-vm/host.sh trixie debian-base normal
