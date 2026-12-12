#!/bin/bash
# The key is supplied by path outside the package directory. Do not enable tracing.
set -euo pipefail
source "$(dirname "$0")/../../installer/lib/native-packages.sh"
key=$(realpath -e "$1")
commit=$2 suite=$3
cd "$4"
[[ "$key" != "$PWD/"* ]]
names=$(nx_package_files "$commit" "$suite")
nx_package_manifest "$commit" "$suite" > MANIFEST
while read -r file; do
  openssl dgst -sha256 -sign "$key" -out "$file.sig" "$file"
done <<< "MANIFEST
$names"
