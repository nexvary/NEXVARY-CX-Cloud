#!/bin/bash
# Read-only checks after isolated Compose up and again after restarting the three services.
set -euo pipefail
[[ ${CX_COMPOSE_LAB:-} == 1 ]]
compose=(docker compose "$@")
for job in db-prepare migrate db-ready; do
    id=$("${compose[@]}" ps --all -q "$job")
    [[ $(docker inspect -f '{{.State.Status}} {{.State.ExitCode}}' "$id") == 'exited 0' ]]
done
for service in app queue scheduler; do
    "${compose[@]}" exec -T "$service" sh -ec '
        test -s bootstrap/cache/config.php
        test ! -e /handoff && test ! -S /var/run/postgresql/.s.PGSQL.5432
        test -z "${NX_MIGRATION_PASSWORD:-}${POSTGRES_PASSWORD:-}"
        if grep -Fq "${DB_DATABASE}_migrate" bootstrap/cache/config.php; then exit 1; fi
        php installer/database/session.php runtime
    '
done
