# Debian 13 legacy FusionPBX clean installation

This profile retires the two known CX application paths, `/srv/nexvary-cx-web`
and `/srv/nexvary-cx-web-5d90d10`, from a dedicated Nginx virtual host on a
Debian 13 machine already serving FusionPBX. The old CX database
`nexvary_lab` and the existing FusionPBX databases remain in place. Use the
engineering prerelease and verify its archive SHA-256 before invoking the
installer.

```bash
sudo bash ./install-cx.sh --clean-plan --profile=legacy-fusionpbx \
  --domain=cx.erthi.org --new-database=nexvary_cx_clean_erthi

sudo bash ./install-cx.sh --clean-install --profile=legacy-fusionpbx \
  --domain=cx.erthi.org --new-database=nexvary_cx_clean_erthi --approve-plan=prompt
```

The prompt accepts the complete SHA-256 printed after inventory. A reviewed
digest can also be supplied with `--approve-plan=SHA256`. The inventory is
rechecked after approval under the installer locks. Use an authorized
maintenance window. The installer refuses competing deployments, old active
workers, an ambiguous virtual host or a failed local FreeSWITCH status probe.

The installer builds the pinned code in `/srv/nexvary-cx-managed`, creates a
new private PostgreSQL login and database, and starts a dedicated PHP-FPM unit
on its own Unix socket. It checks the HTTPS response locally, using the
existing domain and certificate, before retiring the old application paths.
The only site changes are the document root and PHP upstream. The existing
FreeSWITCH PID is checked before and after cutover. PBX access is limited to
the existing managed-mode operations. The installer uses file cache and
sessions and synchronous queues in this profile. It uses the existing
compatible PHP-FPM version and installs only missing packages.

The printed root-only `/srv/.nexvary-cx-retired-*` directory contains the
original virtual host, a PostgreSQL recovery dump, and the retired paths.
The recovery dump is retained for rollback custody. Read `setup-token` from
that directory with sudo, open `https://cx.erthi.org/setup` and create the
new owner. The managed setup accepts the preconfigured database and guides the
operator through a read-only FreeSWITCH probe. It never requests the old
database or SIP credentials in the browser.

If normal cutover fails after the site changes, the installer restores the
original virtual host and moves any retired paths back. A partial install may
leave a new database, runtime directory or unit for inspection. The same
database name and application directory are refused on retry while that state
exists. Review the printed recovery directory and local service journal.
When restoring an older site by hand, use the saved virtual host and put
both original paths back, then run `nginx -t` before reloading Nginx. Preserve
both application databases and follow the existing maintenance approval
process. Existing telephony must stay online through this procedure.
