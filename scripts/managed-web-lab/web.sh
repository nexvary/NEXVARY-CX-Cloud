#!/bin/bash
set -euo pipefail
[[ -f /.dockerenv && ${CX_MANAGED_WEB_LAB:-} == ephemeral && ! -e /etc/nexvary ]] || exit 1
umask 077
cd /work
export PATH=/usr/lib/postgresql/17/bin:$PATH
export PGHOST=/tmp PGPORT=55791 PGUSER=postgres
mkdir -p /etc/fusionpbx
runuser -u postgres -- mkdir -p /tmp/qa-pg
runuser -u postgres -- initdb -D /tmp/qa-pg --auth-local=trust --auth-host=reject --locale=C.UTF-8 >/dev/null
runuser -u postgres -- pg_ctl -D /tmp/qa-pg -o "-k /tmp -p 55791 -c listen_addresses=''" -l /tmp/qa-pg/log start
for db in fusionpbx cx_closure_gateway_web cx_05_inbound_web cx_last_telephony; do
    createdb "$db"
done
cat > /etc/fusionpbx/config.conf <<CONFIG
database.0.type = pgsql
database.0.host = /tmp
database.0.port = 55791
database.0.name = fusionpbx
database.0.username = postgres
document.root = /var/www/fusionpbx
switch.event_socket.password = $(cat /tmp/esl)
CONFIG
php /var/www/fusionpbx/core/upgrade/upgrade_schema.php >/dev/null
psql -d fusionpbx -v ON_ERROR_STOP=1 <<'SQL'
insert into v_domains (domain_uuid,domain_name,domain_enabled)
values ('00000000-0000-4000-8000-000000000001','closure-wire.example.test',true);
insert into v_extensions (domain_uuid,extension_uuid,extension,enabled)
values ('00000000-0000-4000-8000-000000000001','06393f26-9a38-4c80-8754-90bff3d138cd','2601',true);
SQL
mkdir -p /etc/nexvary /var/lib/nexvary-cx-fusionpbx /run/nexvary-cx-fusionpbx /qa /usr/local/lib/nexvary
ln -sfT /work/installer/fusionpbx /usr/local/lib/nexvary/fusionpbx
d=/usr/share/freeswitch/scripts/app/xml_handler/resources/scripts
mkdir -p "$d/configuration" "$d/dialplan"
src=/var/www/fusionpbx/app/switch/resources/scripts/app/xml_handler/resources/scripts
cp "$src/configuration/sofia.conf.lua" "$d/configuration/sofia.vendor.lua"
cp "$src/dialplan/dialplan.lua" "$d/dialplan/dialplan.lua"
cp installer/fusionpbx/sofia.conf.lua "$d/configuration/"
echo '{"c35368f9-144d-4b7d-9530-83bd039032f0":"00000000-0000-4000-8000-000000000001"}' > /etc/nexvary/fusionpbx-domains.json
php -r '$k=sodium_crypto_box_keypair(); file_put_contents("/etc/nexvary/fusionpbx-sofia.pub",base64_encode(sodium_crypto_box_publickey($k)));file_put_contents("/etc/nexvary/fusionpbx-sofia.key",base64_encode($k));file_put_contents("/qa/rotated.credential",bin2hex(random_bytes(20)));'
touch /etc/nexvary/fusionpbx-outbound.ready
mkdir -p storage/framework/views storage/framework/cache/data storage/framework/sessions
touch .env
php -r '
$admission = bin2hex(random_bytes(32));
file_put_contents("/qa/admission",$admission);
$token = hash_hmac("sha256","fusionpbx-outbound-dispatch",$admission);
file_put_contents("/etc/nexvary/fusionpbx-outbound.conf","url = \"https://127.0.0.1/webhooks/freeswitch/outbound-admission\"\nuser = \"nexvary-outbound:$token\"\n");'
mkdir -p storage/logs bootstrap/cache
DB_DATABASE=cx_last_telephony CACHE_STORE=array APP_KEY="base64:$(openssl rand -base64 32)" php artisan migrate --force >/dev/null
