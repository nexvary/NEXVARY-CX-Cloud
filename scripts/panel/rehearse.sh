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
cp "$RUNNER_TEMP/dist-cache.tar.gz" "$PANEL/"
if [[ -n ${PANEL_SOURCE:-} ]]; then
  [[ $PANEL_SOURCE == "$(git -C source-app rev-parse HEAD)" ]]
  echo "$PANEL_SOURCE" > "$PANEL/from"
  git -C source-app archive "$PANEL_SOURCE" > "$PANEL/source.tar"
  tar rf "$PANEL/source.tar" -C source-app public/build
  gzip "$PANEL/source.tar"
  cp scripts/panel/{guest-source.sh,retention.php} "$PANEL/"
  cp "$RUNNER_TEMP/panel/native/release.tar.gz" "$PANEL/assets/"
else
  bash scripts/panel/build.sh "$GITHUB_SHA" "$PANEL/assets"
fi
target=${PANEL_TARGET:-$GITHUB_SHA}
if [[ -n ${PANEL_TARGET:-} ]]; then
  [[ "$target" == "$(<"$RUNNER_TEMP/panel/native/REVISION")" ]]
  cp scripts/panel/media.py "$PANEL/"
fi
echo "$target" > "$PANEL/target"
if [[ -n ${PANEL_PUBLIC:-} ]]; then
  [[ "$PANEL_PUBLIC" == cx-native-engineering-3a35fd1 ]]
  cp -a "$RUNNER_TEMP/panel/native/panel-runner" "$PANEL/published"
  echo "$PANEL_PUBLIC" > "$PANEL/tag"
else
  openssl genpkey -quiet -algorithm RSA -pkeyopt rsa_keygen_bits:3072 -out "$key"
  openssl pkey -in "$key" -pubout -out "$PANEL/test-public.pem"
  openssl pkey -in "$key" -pubout -outform DER | sha256sum | cut -d' ' -f1 > "$PANEL/pin"
  (
    cd "$PANEL/assets"
    printf 'schema=nexvary-update-v1\npublisher_key_sha256=%s\nsequence=3\nfrom_revision=%s\ntarget_revision=%s\narchive_sha256=%s\n' \
      "$(<../pin)" "${PANEL_SOURCE:-$CANDIDATE}" "$target" "$(sha256sum release.tar.gz | cut -d' ' -f1)" > release.manifest
    openssl dgst -sha256 -sign "$key" -out release.sig release.manifest
    openssl dgst -sha256 -verify ../test-public.pem -signature release.sig release.manifest
  )
  if [[ -n ${PANEL_NEXT:-} ]]; then
    [[ $PANEL_NEXT =~ ^[0-9a-f]{40}$ ]]
    mkdir "$PANEL/assets/next"
    cp "$RUNNER_TEMP/next/native/release.tar.gz" "$PANEL/assets/next/"
    echo "$PANEL_NEXT" > "$PANEL/next"
    (
      cd "$PANEL/assets/next"
      printf 'schema=nexvary-update-v1\npublisher_key_sha256=%s\nsequence=4\nfrom_revision=%s\ntarget_revision=%s\narchive_sha256=%s\n' \
        "$(<../../pin)" "$target" "$PANEL_NEXT" "$(sha256sum release.tar.gz | cut -d' ' -f1)" > release.manifest
      openssl dgst -sha256 -sign "$key" -out release.sig release.manifest
      openssl dgst -sha256 -verify ../../test-public.pem -signature release.sig release.manifest
    )
  fi
  if [[ -n ${PANEL_FINAL:-} ]]; then
    [[ $PANEL_FINAL =~ ^[0-9a-f]{40}$ ]]
    mkdir "$PANEL/assets/final"
    cp "$RUNNER_TEMP/final/native/release.tar.gz" "$PANEL/assets/final/"
    echo "$PANEL_FINAL" > "$PANEL/final"
    (
      cd "$PANEL/assets/final"
      printf 'schema=nexvary-update-v1\npublisher_key_sha256=%s\nsequence=5\nfrom_revision=%s\ntarget_revision=%s\narchive_sha256=%s\n' \
        "$(<../../pin)" "$PANEL_NEXT" "$PANEL_FINAL" "$(sha256sum release.tar.gz | cut -d' ' -f1)" > release.manifest
      openssl dgst -sha256 -sign "$key" -out release.sig release.manifest
      openssl dgst -sha256 -verify ../../test-public.pem -signature release.sig release.manifest
    )
  fi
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
fi
cd baseline
if [[ -n ${PANEL_SOURCE:-} ]]; then
  sed -i '/^before=$(remote /i remote "sudo bash /root/lab/panel/guest-source.sh"' scripts/qa-debian-vm/host.sh
  cat >>scripts/qa-debian-vm/host.sh <<'REBOOT'
before=$(remote 'cat /proc/sys/kernel/random/boot_id')
remote 'sudo systemctl reboot --no-block'
boot "$before"
remote 'sudo bash -se' <<'HEALTH'
expected=/root/lab/panel/target
if [[ -f /root/lab/panel/next ]]; then expected=/root/lab/panel/next; fi
if [[ -f /root/lab/panel/final ]]; then expected=/root/lab/panel/final; fi
test "$(cat /etc/nexvary/installed_revision)" = "$(cat "$expected")"
test ! -e /etc/nexvary/panel-pending
systemctl is-active --quiet nexvary-cx-operations.socket
for attempt in {1..40}; do
  if nexvary --verify >/dev/null; then break; fi
  sleep 3
done
nexvary --verify >/dev/null
if [[ -f /root/lab/panel/media.py ]]; then python3 /root/lab/panel/media.py; fi
HEALTH
echo "PASS verified upgraded application after reboot"
REBOOT
fi
# Run the pinned, previously qualified installation and owner enrollment first.
sed -i '/^cp scripts\/qa-debian-vm\/{guest.sh,probe.py}/a cp -a "$PANEL" "$dir/lab/panel"' scripts/qa-debian-vm/host.sh
sed -i '/^# Additional isolated QA test/,$d' scripts/qa-debian-vm/probe.py
echo 'exec(compile(Path("panel/probe.py").read_bytes(), "panel/probe.py", "exec"))' >> scripts/qa-debian-vm/probe.py
# A failed baseline download must remain visible and must not be counted as panel acceptance.
sed -i '/^    result = terminal(args)$/a\    if result.returncode and mode == "install" and b"Application staging failed at composer (exit 100)" in result.stdout:\n        print("Baseline Composer exit 100. Retrying the identical installer once from its checkpoint.")\n        cache = Path("/var/lib/nexvary/.cache/composer")\n        assert Path("/etc/hostname").read_text().strip() == "cx-isolated"\n        cache.mkdir(parents=True, exist_ok=True)\n        subprocess.run(["tar", "-xzf", "/root/lab/panel/dist-cache.tar.gz", "-C", str(cache)], check=True)\n        subprocess.run(["chown", "-R", "nexvary:nexvary", str(cache.parent)], check=True)\n        result = terminal(args)' scripts/qa-debian-vm/probe.py
bash scripts/qa-debian-vm/host.sh trixie debian-base normal
