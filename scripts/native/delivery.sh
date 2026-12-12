#!/bin/bash
# Test-only delivery record. The verifier requires a key digest from outside the download.
set -euo pipefail
umask 077
[[ $# == 5 ]] || { echo 'Expected sign|verify ROOT COMMIT SUITE KEY_PATH_OR_TRUSTED_PEM_SHA256' >&2; exit 2; }
mode=$1 root=$2 commit=$3 suite=$4 trust=$5
repo=$(cd "$(dirname "$0")/../.." && pwd)
[[ "$commit" =~ ^[a-f0-9]{40}$ && "$suite" =~ ^(trixie|bookworm)$ ]]
version=1.0.0-rc.${commit:0:7}
archive="nexvary-cx-$version-$suite-amd64.tar.gz"
bootstrap="bootstrap-$version-$suite-amd64.sh"
public="$root/test-public.pem"
dir="$root/rehearsal"
record="$dir/DELIVERY"
[[ -d "$dir" && ! -L "$dir" && -f "$public" && ! -L "$public" ]]
scratch=$(mktemp -d)
trap 'rm -rf -- "$scratch"' EXIT
case "$mode" in
  sign)
    key=$(realpath -e "$trust")
    [[ "$key" != "$(realpath "$dir")/"* && ! -e "$record" && ! -L "$record" &&
       ! -e "$record.sig" && ! -L "$record.sig" ]]
    openssl pkey -in "$key" -pubout | cmp -s - "$public"
    ;;
  verify)
    [[ "$trust" =~ ^[a-f0-9]{64}$ && -f "$record" && ! -L "$record" &&
       -f "$record.sig" && ! -L "$record.sig" && $(stat -c %s "$record.sig") == 384 ]]
    # Compare the exact PEM before trusting it to verify any signature.
    printf '%s  -\n' "$trust" | cmp -s - <(sha256sum < "$public")
    openssl dgst -sha256 -verify "$public" -signature "$record.sig" "$record" >/dev/null
    ;;
  *) exit 2 ;;
esac
# Reconstruct names and contents. Do not follow paths read from an artifact.
(
  cd "$dir"
  printf 'purpose=internal-test\nversion=%s\ncommit=%s\nsuite=%s\narch=amd64\n' "$version" "$commit" "$suite"
  for name in "$archive" "$bootstrap"; do
    [[ -f "$name" && ! -L "$name" && -f "$name.sha256" && ! -L "$name.sha256" ]]
    sha256sum -- "$name" > "$scratch/$name.sha256"
    cmp -s "$scratch/$name.sha256" "$name.sha256"
    cat "$scratch/$name.sha256"
  done
) > "$scratch/expected"
if [[ "$mode" == verify ]]; then cmp -s "$scratch/expected" "$record"; fi
read -r digest _ < "$scratch/$archive.sha256"
bash "$repo/installer/generate-bootstrap.sh" "$version" "$commit" "$digest" \
  "https://pbx.nexvary.test/$archive" > "$scratch/expected-bootstrap"
cmp -s "$scratch/expected-bootstrap" "$dir/$bootstrap"
if [[ "$mode" == sign ]]; then
  openssl dgst -sha256 -sign "$key" -out "$scratch/signature" "$scratch/expected"
  cp "$scratch/expected" "$record"
  cp "$scratch/signature" "$record.sig"
else
  echo "PASS test delivery signature, separate key pin, both digests and trusted bootstrap generator ($suite)"
fi
