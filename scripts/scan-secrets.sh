#!/usr/bin/env bash
set -euo pipefail

cd "$(git rev-parse --show-toplevel)"
config="$PWD/.gitleaks.toml"

if ! command -v gitleaks >/dev/null; then
  printf '%s\n' 'Install Gitleaks v8.30.0 and put it on PATH before committing or pushing.' >&2
  exit 1
fi

check_env_files() {
  local path
  while IFS= read -r -d '' path; do
    case "$path" in
      .env.example|.env.docker.example) ;;
      .env|.env.*|*/.env|*/.env.*)
        printf '%s\n' 'A private environment file is tracked.' >&2
        return 1
        ;;
    esac
  done < <(git ls-files -z)
}

scan_tree() (
  local temporary
  temporary="$(mktemp -d)"
  trap 'rm -rf "$temporary"' EXIT
  export GIT_INDEX_FILE="$temporary/index"
  git read-tree "$1"
  check_env_files
  mkdir "$temporary/tree"
  git checkout-index --all --prefix="$temporary/tree/"
  gitleaks dir --config "$config" --no-banner --redact=100 --ignore-gitleaks-allow --gitleaks-ignore-path /dev/null "$temporary/tree"
)

scan_history() {
  gitleaks git --config "$config" --no-banner --redact=100 --ignore-gitleaks-allow --gitleaks-ignore-path /dev/null --log-opts="$1"
}

case "${1:-}" in
  staged)
    check_env_files
    gitleaks git --config "$config" --no-banner --redact=100 --ignore-gitleaks-allow --gitleaks-ignore-path /dev/null --staged --pre-commit
    ;;
  refs)
    scan_tree "$2"
    scan_history "$3"
    ;;
  push)
    remote="$2"
    while read -r local_ref local_oid remote_ref remote_oid; do
      [[ "$local_ref" != '(delete)' ]] || continue
      head="$(git rev-parse --verify "$local_oid^{commit}")"
      scan_tree "$head"
      if [[ "$remote_oid" =~ ^0+$ ]]; then
        scan_history "$head --not --remotes=$remote"
      else
        base="$(git rev-parse --verify "$remote_oid^{commit}")"
        scan_history "$base..$head"
      fi
    done
    ;;
  *)
    printf '%s\n' 'Usage: scan-secrets.sh staged | refs <tree-ref> <commit-range> | push <remote>' >&2
    exit 2
    ;;
esac
