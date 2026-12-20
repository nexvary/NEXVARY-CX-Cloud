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
sequence=3
if [[ -n ${PANEL_SOURCE:-} ]]; then
  [[ $PANEL_SOURCE == "$(git -C source-app rev-parse HEAD)" ]]
  if [[ $GITHUB_REF_NAME == feature/cx-update-17 ]]; then
    export PANEL_SOURCE=dcb5968a79625ed8f7bdc2311749291ad8997fb6
    sequence=23
    cp scripts/panel/ledger-services.sh "$PANEL/"
    bash scripts/panel/source-14.sh
    cp scripts/panel/{media,phone,restore}.py "$PANEL/"
    cp "$RUNNER_TEMP/panel/native/release.manifest" "$PANEL/unsigned.manifest"
  elif [[ $GITHUB_REF_NAME == feature/cx-update-16 ]]; then
    export PANEL_SOURCE=bcfccb4df5b82aed958a974a881816fd95054635
    sequence=22
    bash scripts/panel/source-14.sh
    cp scripts/panel/{media,phone,restore}.py "$PANEL/"
    cp "$RUNNER_TEMP/panel/native/release.manifest" "$PANEL/unsigned.manifest"
  elif [[ $GITHUB_REF_NAME == feature/cx-update-15 ]]; then
    export PANEL_SOURCE=64ac074c291dcb09fb4428586deef76777258f90
    sequence=16
    bash scripts/panel/source-14.sh
    cp scripts/panel/{media,phone,restore}.py "$PANEL/"
    cp "$RUNNER_TEMP/panel/native/release.manifest" "$PANEL/unsigned.manifest"
  elif [[ $GITHUB_REF_NAME == feature/cx-update-14 ]]; then
    export PANEL_SOURCE=3aa0c3243065dc3bb1b3de0006a19a984ec7e3a7
    sequence=15
    bash scripts/panel/source-14.sh
    cp scripts/panel/{media,phone,restore}.py "$PANEL/"
    cp "$RUNNER_TEMP/panel/native/release.manifest" "$PANEL/unsigned.manifest"
  elif [[ $GITHUB_REF_NAME == feature/cx-update-13 ]]; then
    export PANEL_SOURCE=e9dc6c34a20df6ac1247d5a707e31ff0e6c10841
    sequence=13
    bash scripts/panel/source-12.sh
    cp scripts/panel/{media,phone,restore}.py "$PANEL/"
    cp "$RUNNER_TEMP/panel/native/release.manifest" "$PANEL/unsigned.manifest"
  elif [[ $GITHUB_REF_NAME == feature/pbx-core-production-12 ]]; then
    export PANEL_SOURCE=b6f95da2ff94b1042da7e6474b03ebd041be8b6b
    sequence=12
    bash scripts/panel/source-11.sh
    cp scripts/panel/{media,phone,restore}.py "$PANEL/"
    cp "$RUNNER_TEMP/panel/native/release.manifest" "$PANEL/unsigned.manifest"
  else
    git -C source-app archive "$PANEL_SOURCE" > "$PANEL/source.tar"
    tar rf "$PANEL/source.tar" -C source-app public/build
    gzip "$PANEL/source.tar"
  fi
  echo "$PANEL_SOURCE" > "$PANEL/from"
  cp scripts/panel/{guest-source.sh,retention.php} "$PANEL/"
  cp "$RUNNER_TEMP/panel/native/release.tar.gz" "$PANEL/assets/"
else
  bash scripts/panel/build.sh "$GITHUB_SHA" "$PANEL/assets"
fi
echo "$GITHUB_SHA" > "$PANEL/target"
openssl genpkey -quiet -algorithm RSA -pkeyopt rsa_keygen_bits:3072 -out "$key"
openssl pkey -in "$key" -pubout -out "$PANEL/test-public.pem"
openssl pkey -in "$key" -pubout -outform DER | sha256sum | cut -d' ' -f1 > "$PANEL/pin"
(
  cd "$PANEL/assets"
  printf 'schema=nexvary-update-v1\npublisher_key_sha256=%s\nsequence=%s\nfrom_revision=%s\ntarget_revision=%s\narchive_sha256=%s\n' \
    "$(<../pin)" "$sequence" "${PANEL_SOURCE:-$CANDIDATE}" "$GITHUB_SHA" "$(sha256sum release.tar.gz | cut -d' ' -f1)" > release.manifest
  if [[ $sequence == 12 || $sequence == 13 || $sequence == 14 || $sequence == 15 || $sequence == 16 || $sequence == 17 || $sequence == 18 || $sequence == 19 || $sequence == 20 || $sequence == 21 || $sequence == 22 || $sequence == 23 ]]; then
    # The rehearsal differs only in the disposable publisher fingerprint.
    sed "s/^publisher_key_sha256=.*/publisher_key_sha256=$(<../pin)/" ../unsigned.manifest | cmp - release.manifest
    grep -Fxq "publisher_key_sha256=$(<../source-pin)" ../unsigned.manifest
  fi
  openssl dgst -sha256 -sign "$key" -out release.sig release.manifest
  openssl dgst -sha256 -verify ../test-public.pem -signature release.sig release.manifest
)
# Only substitute the download origin in this private copy. Keep TLS, signature and apply checks.
sed -i 's|https://github.com/{REPOSITORY}/releases/download/|https://pbx.nexvary.test:14443/|' "$PANEL/installer/managed-operations.py"
if [[ -n ${PANEL_SOURCE:-} ]]; then
  # Exercise the bootstrap with a lab pin and a loopback-only download origin.
  cp scripts/panel/bootstrap.sh "$PANEL/"
  cp "$PANEL/pin" "$PANEL/PUBLISHER"
  cp "$PANEL/from" "$PANEL/FROM"
  echo development > "$PANEL/CHANNEL"
  cp "$PANEL/test-public.pem" "$PANEL/publisher.pem"
  (cd "$PANEL"; find installer -type f -print0 | sort -z | xargs -0 sha256sum > SHA256SUMS
   sha256sum UPDATE-NEXVARY.sh bootstrap.sh PUBLISHER FROM CHANNEL publisher.pem >> SHA256SUMS)
fi
cd baseline
if [[ -n ${PANEL_SOURCE:-} ]]; then
  sed -i '/^before=$(remote /i remote "sudo bash /root/lab/panel/guest-source.sh"' scripts/qa-debian-vm/host.sh
  cat >>scripts/qa-debian-vm/host.sh <<'REBOOT'
before=$(remote 'cat /proc/sys/kernel/random/boot_id')
remote 'sudo systemctl reboot --no-block'
boot "$before"
remote 'sudo bash -se' <<'HEALTH'
test "$(cat /etc/nexvary/installed_revision)" = "$(cat /root/lab/panel/target)"
test ! -e /etc/nexvary/panel-pending
# SSH can accept connections before all services are ready. Retain the
# mandatory final checks and stop after a bounded warm-up period.
for attempt in {1..40}; do
  if systemctl is-active --quiet nexvary-cx-operations.socket && nexvary --verify >/dev/null; then
    echo "Service checks ready on post-boot attempt $attempt"
    break
  fi
  sleep 3
done
systemctl is-active --quiet nexvary-cx-operations.socket
nexvary --verify >/dev/null
if [[ -f /root/lab/panel/media.py ]]; then python3 /root/lab/panel/media.py; fi
if [[ -f /root/lab/panel/phone.py ]]; then python3 /root/lab/panel/phone.py; fi
if [[ -f /root/lab/panel/restore.py ]]; then python3 /root/lab/panel/restore.py; fi
if [[ -f /root/lab/panel/ledger-services.sh ]]; then bash /root/lab/panel/ledger-services.sh; fi
# G43-G47 deferred by owner. Keep capacity.py outside the upgrade rehearsal.
HEALTH
echo "PASS verified upgraded application after reboot"
REBOOT
fi
# Run the pinned, previously qualified installation and owner enrollment first.
sed -i '/^cp scripts\/qa-debian-vm\/{guest.sh,probe.py}/a cp -a "$PANEL" "$dir/lab/panel"' scripts/qa-debian-vm/host.sh
sed -i '/^# Additional isolated QA test/,$d' scripts/qa-debian-vm/probe.py
echo 'exec(compile(Path("panel/probe.py").read_bytes(), "panel/probe.py", "exec"))' >> scripts/qa-debian-vm/probe.py
# A failed baseline download must remain visible and must not be counted as panel acceptance.
sed -i '/^    result = terminal(args)$/a\    if result.returncode and mode == "install" and b"Application staging failed at composer (exit 100)" in result.stdout:\n        print("Baseline Composer exit 100. Retrying the identical installer once from its checkpoint.")\n        time.sleep(10)\n        result = terminal(args)' scripts/qa-debian-vm/probe.py
bash scripts/qa-debian-vm/host.sh "${REHEARSAL_OS:-trixie}" debian-base normal
