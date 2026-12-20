#!/bin/bash
# Only the PostgreSQL sidecars see its private Unix socket.
set -euo pipefail
umask 077
[[ $DB_DATABASE == nexvary_cx && $DB_USERNAME == nexvary_cx && -n $DB_PASSWORD ]]
export PGHOST=/var/run/postgresql PGDATABASE=$DB_DATABASE PGUSER=nx_bootstrap
if ! psql -XwqtAc 'SELECT 1' >/dev/null 2>&1; then
    # Existing official-image volume. roles.sql also checks the bootstrap OID,
    # database ownership and CX schema before retiring its TCP password.
    export PGUSER=$DB_USERNAME
fi
prepare=false
case "$1" in
    prepare)
        prepare=true
        NX_MIGRATION_PASSWORD=$(od -An -N32 -tx1 /dev/urandom | tr -d ' \n')
        export NX_MIGRATION_PASSWORD
        ;;
    finish) ;;
    *) exit 64 ;;
esac
psql -Xwq -v database="$DB_DATABASE" -v runtime="${DB_DATABASE}_web" -v mode=compose \
    -v phase="$1" -v prepare="$prepare" -v compose=true -f /policy/roles.sql >/dev/null
if [[ $prepare == true ]]; then
    file=$(mktemp /handoff/.credential.XXXXXXXX)
    printf '%s\n' "$NX_MIGRATION_PASSWORD" > "$file"
    chown 1001 "$file"
    mv -T "$file" /handoff/credential
else
    unlink /handoff/credential
fi
