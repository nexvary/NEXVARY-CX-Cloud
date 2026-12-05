#!/usr/bin/env bash
set -euo pipefail

root="$(git rev-parse --show-toplevel)"
temporary="$(mktemp -d)"
trap 'rm -rf "$temporary"' EXIT
mkdir -p "$temporary/repo"/{scripts,.githooks}
cp "$root/.gitleaks.toml" "$temporary/repo/"
cp "$root/scripts/scan-secrets.sh" "$temporary/repo/scripts/"
cp "$root/.githooks/"* "$temporary/repo/.githooks/"

expect_rejection() {
  local expected="$1"
  shift
  if "$@" >"$temporary/check.log" 2>&1; then
    echo 'Expected the secret control to reject the synthetic input.' >&2
    return 1
  fi
  grep -q "$expected" "$temporary/check.log"
}

(
  cd "$temporary/repo"
  git init -q -b main
  git config user.name 'Security regression test'
  git config user.email 'security-test@example.test'
  git config core.hooksPath .githooks
  printf 'APP_KEY=\n' >.env.example
  git add .env.example
  git commit -qm 'Add empty example'

  mkdir deploy
  : > deploy/.env.staging
  git add deploy/.env.staging
  expect_rejection 'private environment file' git commit -m 'Test ignored file control'
  git reset -q HEAD -- deploy/.env.staging
  rm deploy/.env.staging

  umask 077
  printf 'APP_KEY=base64:%s\n' "$(openssl rand -base64 32)" > config.txt
  git add config.txt
  expect_rejection 'leaks found:' git commit -m 'Test Laravel key control'

  printf 'TELNYX_API_KEY=%s\n' "$(openssl rand -hex 24)" > config.txt
  git add config.txt
  expect_rejection 'leaks found:' git commit -m 'Test provider credential control'
  git -c core.hooksPath=/dev/null commit -qm 'Simulate bypass in disposable repository'
  base="$(git rev-parse HEAD^)"
  head="$(git rev-parse HEAD)"
  expect_rejection 'leaks found:' bash scripts/scan-secrets.sh refs HEAD "$base..$head"

  git rm -q config.txt
  git commit -qm 'Remove synthetic credential'
  head="$(git rev-parse HEAD)"
  printf 'refs/heads/main %s refs/heads/main %s\n' "$head" "$base" >"$temporary/refs"
  expect_rejection 'leaks found:' .githooks/pre-push origin <"$temporary/refs"
)

if [[ "${1:-}" == --docker ]]; then
  for relative in . rtc-bridge docker/freeswitch; do
    mkdir -p "$temporary/context"/{src,conf,deploy,backups,patches}
    cp "$root/$relative/.dockerignore" "$temporary/context/"
    touch "$temporary/context"/{package.json,package-lock.json,modules.conf,required-modules.txt,.env.example,src/index.js,conf/expected.xml,patches/local-audio-hold.patch}
    touch "$temporary/context"/{.env.production,.envrc,deploy/.env,backups/database.dump,src/id_rsa,conf/private.pem}
    printf 'FROM scratch\nCOPY . /\n' |
      docker build --file - --output "type=local,dest=$temporary/output" "$temporary/context"
    case "$relative" in
      .) test -f "$temporary/output/.env.example" ;;
      rtc-bridge) test -f "$temporary/output/src/index.js" ;;
      docker/freeswitch)
        test -f "$temporary/output/conf/expected.xml"
        test -f "$temporary/output/required-modules.txt"
        test -f "$temporary/output/patches/local-audio-hold.patch"
        ;;
    esac
    for path in .env.production .envrc deploy/.env backups/database.dump src/id_rsa conf/private.pem; do
      if [[ -e "$temporary/output/$path" ]]; then
        printf 'Sensitive test fixture %s entered build context %s.\n' "$path" "$relative" >&2
        exit 1
      fi
    done
    rm -rf "$temporary/context" "$temporary/output"
  done
fi

echo 'Secret controls passed.'
