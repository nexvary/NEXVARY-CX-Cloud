#!/bin/bash
# Exercise the signing boundary with synthetic bytes. No release, network or sudo.
set -euo pipefail
umask 077
repo=$(cd "$(dirname "$0")/../.." && pwd)
tmp=$(mktemp -d)
trap 'rm -rf -- "$tmp"' EXIT
cd "$tmp"
commit=abcdef0123456789abcdef0123456789abcdef01
version=1.0.0-rc.abcdef0
suite=trixie
dir=candidate/rehearsal
archive=nexvary-cx-$version-$suite-amd64.tar.gz
bootstrap=bootstrap-$version-$suite-amd64.sh
mkdir -p "$dir"
for key in signer other; do
  openssl genpkey -algorithm RSA -pkeyopt rsa_keygen_bits:3072 -out "$key" 2>/dev/null
  openssl pkey -in "$key" -pubout -out "$key.pem"
done
cp signer.pem candidate/test-public.pem
read -r pin _ < <(sha256sum signer.pem)
regenerate() (
  cd "$dir"
  sha256sum "$archive" > "$archive.sha256"
  read -r digest _ < "$archive.sha256"
  bash "$repo/installer/generate-bootstrap.sh" "$version" "$commit" "$digest" \
    "https://pbx.nexvary.test/$archive" > "$bootstrap"
  sha256sum "$bootstrap" > "$bootstrap.sha256"
)
delivery() { bash "$repo/scripts/native/delivery.sh" "$1" candidate "$2" "$3" "$4"; }
verify() { delivery verify "$commit" "$suite" "$pin"; }
reject() {
  if "$@" >/dev/null 2>&1; then echo 'Unexpected acceptance of test delivery' >&2; exit 1; fi
}
echo fixture > "$dir/$archive"
regenerate
reject delivery sign "$commit" "$suite" other
delivery sign "$commit" "$suite" signer
verify
reject delivery verify "${commit%?}0" "$suite" "$pin"
reject delivery verify "$commit" bookworm "$pin"
reject delivery verify "$commit" "$suite" ''
for item in "$archive" "$bootstrap" "$archive.sha256" "$bootstrap.sha256" DELIVERY DELIVERY.sig; do
  mv "$dir/$item" original
  reject verify
  ln -s "$tmp/original" "$dir/$item"
  reject verify
  unlink "$dir/$item"
  cp original "$dir/$item"
  printf altered >> "$dir/$item"
  reject verify
  mv original "$dir/$item"
done
# Replacing both assets and their checksums must still fail.
echo replacement > "$dir/$archive"
regenerate
reject verify
mv "$dir/DELIVERY" prior
mv "$dir/DELIVERY.sig" prior.sig
cp other.pem candidate/test-public.pem
delivery sign "$commit" "$suite" other
reject verify
read -r other_pin _ < <(sha256sum other.pem)
delivery verify "$commit" "$suite" "$other_pin"
# Even a signed bootstrap has to reproduce the exact checked-out generator.
echo changed >> "$dir/$bootstrap"
(cd "$dir" && sha256sum "$bootstrap" > "$bootstrap.sha256")
sed -i '$d' "$dir/DELIVERY"
cat "$dir/$bootstrap.sha256" >> "$dir/DELIVERY"
openssl dgst -sha256 -sign other -out "$dir/DELIVERY.sig" "$dir/DELIVERY"
reject delivery verify "$commit" "$suite" "$other_pin"
echo 'PASS missing, linked, tampered, relabeled, replaced and unexpectedly generated deliveries rejected'
