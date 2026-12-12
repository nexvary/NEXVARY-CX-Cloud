#!/usr/bin/env bash
set -euo pipefail

repo_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cli="$repo_dir/install-cx.sh"
output="$(bash "$cli" install --help)"
grep -Fq 'install --domain=FQDN' <<< "$output"

reject() {
  local expected="$1"
  shift
  if output=$(bash "$cli" "$@" 2>&1); then
    printf 'Unexpected success for %s\n' "$expected" >&2
    return 1
  fi
  grep -Fq -- "$expected" <<< "$output"
}
reject 'Unknown, repeated or invalid option' install --not-a-real-option=anything
reject 'Unknown, repeated or invalid option' install --domain=one.test --domain=two.test
reject 'Options must have the form --name=value' install --domain
reject 'Options must have the form --name=value' install --domain=
reject 'not valid for this operation' install --bundle=unused
reject 'Unknown, repeated or invalid option' install --smtp-host=a.test --smtp-host=b.test
source "$repo_dir/installer/lib/operations.sh"
nx_op_domain mail.example.test
for bad in user@mail.example.test mail.example.test:465 'mail.example.test,other.test' 'https://mail.example.test' 'mail.test secret'; do
  if nx_op_domain "$bad"; then exit 1; fi
done
reject 'Select a supported operation' configure-freeswitch

grep -Fq 'Fresh install candidates: Debian 12 or Debian 13.8, amd64' < <(bash "$repo_dir/installer/nexvary-install.sh" --help)
printf '%s\n' 'Installer command parsing passed.'
