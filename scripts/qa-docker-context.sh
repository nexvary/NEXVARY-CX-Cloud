#!/usr/bin/env bash
# Exercise Docker's real ignore matcher with harmless generated files only.
set -euo pipefail
repo_root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
case_root="$(mktemp -d)"
trap 'rm -rf -- "$case_root"' EXIT
context_root="$case_root/context"
output_root="$case_root/output"
mkdir -p "$context_root"
cp "$repo_root/.dockerignore" "$context_root/.dockerignore"

# A later Dockerfile-specific ignore file would override the policy tested here.
if [[ -e "$repo_root/docker/app/Dockerfile.dockerignore" ]]; then
  echo 'Review the app Dockerfile-specific ignore policy before running this gate.' >&2
  exit 1
fi

excluded=(
  .env .env.local deploy/.env deploy/.env.bak.timestamp nested/.env.production
  nested/deeper/.env nested/.env.example nested/.env.docker.example
  .git/config node_modules/synthetic vendor/synthetic
  storage/installation-settings storage/app/private/synthetic storage/app/backups/synthetic
  storage/logs/synthetic.log storage/framework/cache/synthetic
  bootstrap/cache/config.php nested/node_modules/synthetic nested/vendor/synthetic
  nested/private.key nested/private.pem nested/private.crt nested/secrets.json
  nested/db-password.txt nested/install-token.txt
)
retained=(
  .env.example .env.docker.example app/synthetic.php config/synthetic.php
  resources/js/synthetic.tsx composer.json composer.lock package.json package-lock.json
  artisan bootstrap/app.php public/index.php docker/app/Dockerfile
)
for relative_path in "${excluded[@]}" "${retained[@]}"; do
  mkdir -p "$(dirname -- "$context_root/$relative_path")"
  printf 'synthetic context fixture\n' > "$context_root/$relative_path"
done
printf 'FROM scratch\nCOPY . /context/\n' > "$context_root/Dockerfile"
docker build --no-cache --output "type=local,dest=$output_root" "$context_root"
for relative_path in "${excluded[@]}"; do
  if [[ -e "$output_root/context/$relative_path" || -L "$output_root/context/$relative_path" ]]; then
    printf 'FAIL: sensitive-path fixture entered Docker context: %s\n' "$relative_path" >&2
    exit 1
  fi
done
for relative_path in "${retained[@]}"; do
  if [[ ! -f "$output_root/context/$relative_path" ]]; then
    printf 'FAIL: required source fixture excluded: %s\n' "$relative_path" >&2
    exit 1
  fi
done
echo 'PASS: Docker excludes runtime-secret fixtures and retains required source/templates.'
