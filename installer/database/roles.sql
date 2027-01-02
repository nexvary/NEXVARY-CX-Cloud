-- Run only via the local administrative socket. No application code in this process.
\set ON_ERROR_STOP on
\getenv runtime_password DB_PASSWORD
\getenv migration_password NX_MIGRATION_PASSWORD
BEGIN;
SET LOCAL search_path = pg_catalog;
SET LOCAL lock_timeout = '5s';
SELECT set_config('cx.runtime', :'runtime', true), set_config('cx.mode', :'mode', true),
       set_config('cx.expected', :'database', true), set_config('cx.phase', :'phase', true);
DO $policy$
DECLARE
    db text := current_database();
    service text := current_setting('cx.runtime');
    owner_name text := db || '_owner';
    migrator text := db || '_migrate';
    docker boolean := current_setting('cx.mode') = 'compose';
    finish boolean := current_setting('cx.phase') = 'finish';
    prior text := pg_get_userbyid((SELECT datdba FROM pg_database WHERE datname=db));
    legacy text := CASE WHEN docker THEN session_user ELSE service END;
    allowed text[] := ARRAY[
        'invoice_credit_notes', 'gateway_retail_windows', 'plan_preview_events', 'plan_preview_months',
        'billing_alert_receipts', 'device_subscriptions', 'device_outbox', 'bundle_preview_grants', 'bundle_preview_calls', 'invoice_mail_outbox',
        'ai_sessions', 'audit_logs', 'billing_accounts', 'billing_alerts', 'billing_hold_coverage', 'billing_hold_history',
        'billing_invoice_entries', 'billing_ledger_entries', 'billing_rate_versions', 'business_hours',
        'call_financial_reconciliations',
        'call_agents', 'call_blacklists', 'call_charges', 'call_freezes', 'call_queue_memberships',
        'call_queues', 'call_records', 'cdr_settlement_conflicts', 'cdr_settlement_reviews', 'contacts', 'day_night_modes', 'device_provisions', 'dialplan_rules',
        'dids', 'domains', 'email_messages', 'extensions', 'fax_usage', 'fax_mail_claims', 'fax_attempts', 'fax_contacts', 'fax_drafts',
        'fax_email_deliveries', 'fax_email_preferences', 'fraud_alert_deliveries', 'inbound_routes',
        'invoices', 'invoice_receipts', 'tariff_archives', 'extension_tariff_events', 'ivr_entries', 'ivr_menus', 'mfa_devices', 'migrations', 'model_has_permissions',
        'model_has_roles', 'moh_classes', 'number_translations', 'organization_settings',
        'outbound_call_reservations', 'outbound_routes', 'password_reset_tokens', 'pbx_announcements',
        'pbx_fax_inboxes', 'pbx_fax_jobs', 'pbx_fax_receipts', 'pbx_flow_publications',
        'pbx_flow_revisions', 'pbx_flows', 'permissions', 'personal_access_tokens', 'phone_messages',
        'platform_browser_sessions', 'provider_reconciliations', 'queue_agents', 'queue_callbacks',
        'rate_tables', 'rates', 'recording_access_events', 'recording_deletions', 'recording_holds',
        'ring_group_members', 'ring_groups', 'role_has_permissions', 'roles', 'sessions', 'sip_profiles',
        'sms_conversations', 'sms_messages', 'telnyx_webhook_receipts', 'tenant_user_groups', 'tenants',
        'ticket_replies', 'tickets', 'time_conditions', 'trunks', 'users', 'voice_ai_policies',
        'voicemail_email_deliveries', 'voicemail_email_preferences', 'voicemail_folders'
    ];
    obj record;
    rights text;
BEGIN
    IF db <> current_setting('cx.expected') OR db !~ '^nexvary_cx(_clean_[a-z0-9_]{1,30})?$'
       OR service <> (CASE WHEN docker THEN db || '_web' ELSE db END)
       OR (docker AND (session_user NOT IN ('nx_bootstrap', db) OR
           NOT EXISTS (SELECT FROM pg_roles WHERE rolname=session_user AND oid=10 AND rolsuper)))
       OR (NOT docker AND session_user <> 'postgres')
       OR prior NOT IN (legacy, owner_name) OR (finish AND prior <> owner_name)
       OR NOT pg_try_advisory_xact_lock(440017) THEN
        RAISE EXCEPTION 'Unexpected CX database, owner or concurrent migration';
    END IF;
    IF EXISTS (SELECT FROM pg_hba_file_rules WHERE type LIKE 'host%' AND auth_method='trust'
               AND NOT (docker AND ((address='127.0.0.1' AND netmask='255.255.255.255')
                    OR (address='::1' AND netmask='ffff:ffff:ffff:ffff:ffff:ffff:ffff:ffff'))))
       OR EXISTS (SELECT FROM pg_trigger t JOIN pg_class c ON c.oid=t.tgrelid
                  WHERE c.relnamespace='public'::regnamespace AND NOT t.tgisinternal
                    AND (t.tgname,c.relname) NOT IN (('protect_billing_ledger','billing_ledger_entries'),
                                                      ('track_billing_hold','outbound_call_reservations')))
       OR EXISTS (SELECT FROM pg_roles WHERE rolname IN (owner_name,migrator,service) AND
        (rolsuper OR rolcreatedb OR rolcreaterole OR rolreplication OR rolbypassrls OR
         (rolname=owner_name AND rolcanlogin) OR
         (prior=legacy AND (docker OR rolname<>service))))
       OR EXISTS (SELECT FROM pg_auth_members WHERE
         (pg_get_userbyid(member) IN (service,owner_name,migrator) OR
          pg_get_userbyid(roleid) IN (service,owner_name,migrator))
         AND NOT (pg_get_userbyid(member)=migrator AND pg_get_userbyid(roleid)=owner_name))
       OR EXISTS (SELECT FROM pg_database WHERE datname<>db AND pg_get_userbyid(datdba) IN (service,owner_name,migrator))
       OR EXISTS (SELECT FROM pg_stat_activity WHERE datname=db AND pid<>pg_backend_pid()
                  AND usename IN (legacy,service,migrator))
       OR EXISTS (SELECT FROM pg_namespace WHERE nspname='public' AND
                  pg_get_userbyid(nspowner) NOT IN ('pg_database_owner',prior))
       OR EXISTS (SELECT FROM pg_namespace WHERE nspname !~ '^pg_' AND nspname NOT IN ('information_schema','public'))
       OR EXISTS (SELECT FROM pg_default_acl WHERE pg_get_userbyid(defaclrole) IN (service,owner_name)
                  AND EXISTS (SELECT FROM aclexplode(defaclacl) WHERE grantee<>defaclrole))
    THEN RAISE EXCEPTION 'Review role, membership, schema, grants or active sessions'; END IF;
    IF prior=legacy THEN
        IF EXISTS (SELECT FROM pg_class WHERE relnamespace='public'::regnamespace)
           AND (to_regclass('public.migrations') IS NULL OR to_regclass('public.tenants') IS NULL)
        THEN RAISE EXCEPTION 'Unrecognised application schema'; END IF;
        IF docker THEN
            IF session_user=db AND to_regclass('public.migrations') IS NULL THEN
                RAISE EXCEPTION 'Unrecognised legacy volume';
            END IF;
            EXECUTE format('ALTER ROLE %I PASSWORD NULL',session_user);
            EXECUTE format('CREATE ROLE %I NOLOGIN',service);
        END IF;
        EXECUTE format('CREATE ROLE %I NOLOGIN',owner_name);
        EXECUTE format('CREATE ROLE %I NOLOGIN NOINHERIT',migrator);
        EXECUTE format('ALTER DATABASE %I OWNER TO %I',db,owner_name);
    END IF;
    IF NOT finish THEN
        EXECUTE format('GRANT %I TO %I',owner_name,migrator);
    END IF;
    IF NOT pg_has_role(migrator::name,owner_name::name,'MEMBER')
       OR pg_has_role(service::name,owner_name::name,'MEMBER')
       OR pg_has_role(service::name,migrator::name,'MEMBER') THEN
        RAISE EXCEPTION 'Unexpected role inheritance';
    END IF;
    EXECUTE format('ALTER ROLE %I IN DATABASE %I SET role TO %I',migrator,db,owner_name);
    EXECUTE format('REVOKE ALL ON DATABASE %I FROM PUBLIC,%I',db,service);
    EXECUTE format('GRANT CONNECT ON DATABASE %I TO %I,%I',db,service,migrator);
    EXECUTE format('ALTER SCHEMA public OWNER TO %I',owner_name);
    EXECUTE format('REVOKE ALL ON SCHEMA public FROM PUBLIC,%I',service);
    EXECUTE format('GRANT USAGE ON SCHEMA public TO %I',service);
    EXECUTE format('ALTER DEFAULT PRIVILEGES FOR ROLE %I REVOKE EXECUTE ON FUNCTIONS FROM PUBLIC',owner_name);
    FOR obj IN SELECT oid,relname,relkind,pg_get_userbyid(relowner) AS holder FROM pg_class
        WHERE relnamespace='public'::regnamespace AND relkind NOT IN ('i','S')
    LOOP
        IF obj.holder<>prior OR obj.relkind<>'r' OR NOT obj.relname=ANY(allowed) THEN
            RAISE EXCEPTION 'Unexpected relation or owner %',obj.relname;
        END IF;
        EXECUTE format('ALTER TABLE public.%I OWNER TO %I',obj.relname,owner_name);
        EXECUTE format('REVOKE ALL ON public.%I FROM PUBLIC,%I',obj.relname,service);
        rights := CASE obj.relname WHEN 'billing_ledger_entries' THEN 'SELECT,INSERT'
            WHEN 'fax_contacts' THEN 'SELECT,INSERT,UPDATE(label),DELETE'
            WHEN 'migrations' THEN 'SELECT' WHEN 'billing_hold_coverage' THEN 'SELECT'
            WHEN 'billing_invoice_entries' THEN 'SELECT,INSERT'
            WHEN 'tariff_archives' THEN 'SELECT,INSERT,UPDATE(first_enabled_at)'
            WHEN 'invoice_credit_notes' THEN 'SELECT,INSERT'
            WHEN 'gateway_retail_windows' THEN 'SELECT,INSERT'
            WHEN 'plan_preview_events' THEN 'SELECT,INSERT'
            WHEN 'plan_preview_months' THEN 'SELECT,INSERT'
            WHEN 'billing_alert_receipts' THEN 'SELECT,INSERT,UPDATE(state,updated_at)'
            WHEN 'device_subscriptions' THEN 'SELECT,INSERT,UPDATE(enabled,updated_at)'
            WHEN 'device_outbox' THEN 'SELECT,INSERT,UPDATE(state,attempts,available_at,updated_at,notify_state,notify_id,notify_attempts,notify_due)'
            WHEN 'fax_mail_claims' THEN 'SELECT,INSERT'
            WHEN 'fax_usage' THEN 'SELECT,INSERT'
            WHEN 'bundle_preview_grants' THEN 'SELECT,INSERT,UPDATE(available_seconds)'
            WHEN 'bundle_preview_calls' THEN 'SELECT,INSERT,UPDATE(answered_seconds,used_seconds,overage,closed_at)'
            WHEN 'invoice_mail_outbox' THEN 'SELECT,INSERT,UPDATE(state,attempts,available_at,updated_at)'
            WHEN 'invoice_receipts' THEN 'SELECT,INSERT'
            WHEN 'billing_alerts' THEN 'SELECT,INSERT,UPDATE'
            WHEN 'extension_tariff_events' THEN 'SELECT,INSERT'
            WHEN 'cdr_settlement_conflicts' THEN 'SELECT,INSERT'
            WHEN 'cdr_settlement_reviews' THEN 'SELECT,INSERT'
            WHEN 'billing_hold_history' THEN 'SELECT,INSERT,UPDATE'
            WHEN 'call_charges' THEN 'SELECT,INSERT,UPDATE'
            WHEN 'call_financial_reconciliations' THEN 'SELECT,INSERT'
            WHEN 'invoices' THEN 'SELECT,INSERT,UPDATE'
            ELSE 'SELECT,INSERT,UPDATE,DELETE' END;
        EXECUTE format('GRANT %s ON public.%I TO %I',rights,obj.relname,service);
    END LOOP;
    FOR obj IN SELECT * FROM pg_class WHERE relnamespace='public'::regnamespace AND relkind='S' LOOP
        IF pg_get_userbyid(obj.relowner)<>owner_name OR NOT EXISTS (
            SELECT FROM pg_depend d JOIN pg_class t ON t.oid=d.refobjid
            WHERE d.classid='pg_class'::regclass AND d.objid=obj.oid AND d.deptype IN ('a','i')
              AND t.relnamespace='public'::regnamespace AND t.relname=ANY(allowed))
        THEN RAISE EXCEPTION 'Unexpected sequence'; END IF;
        EXECUTE format('REVOKE ALL ON SEQUENCE public.%I FROM PUBLIC,%I',obj.relname,service);
        IF obj.relname <> 'migrations_id_seq' THEN
            EXECUTE format('GRANT USAGE ON SEQUENCE public.%I TO %I',obj.relname,service);
        END IF;
    END LOOP;
    FOR obj IN SELECT * FROM pg_proc WHERE pronamespace='public'::regnamespace LOOP
        IF pg_get_userbyid(obj.proowner)<>prior OR obj.prosecdef OR obj.pronargs<>0 OR
           obj.prorettype<>'trigger'::regtype OR obj.prolang<>(SELECT oid FROM pg_language WHERE lanname='plpgsql')
           OR obj.proconfig IS NOT NULL OR (obj.proname,encode(sha256(convert_to(trim(obj.prosrc),'UTF8')),'hex')) NOT IN (
             ('reject_billing_ledger_change','58621b2b2b7cc75f6058c4d606dbb11f1511eff6df66f1e01aab551cc7ee03e0'),
             ('record_billing_hold','1660f4100aa94558328b71ac1752c6b4871ba5086002710dfe60eef4dcd45d6f'))
        THEN RAISE EXCEPTION 'Unexpected function'; END IF;
        EXECUTE format('ALTER FUNCTION public.%I() OWNER TO %I',obj.proname,owner_name);
        EXECUTE format('REVOKE ALL ON FUNCTION public.%I() FROM PUBLIC,%I',obj.proname,service);
    END LOOP;
    IF finish THEN
        IF NOT EXISTS (SELECT FROM pg_trigger WHERE tgrelid='public.billing_ledger_entries'::regclass
            AND tgname='protect_billing_ledger' AND tgenabled='A' AND tgtype=58
            AND tgfoid='public.reject_billing_ledger_change()'::regprocedure)
            OR has_any_column_privilege(service::name,'public.billing_ledger_entries','UPDATE')
            OR has_table_privilege(service::name,'public.billing_ledger_entries','DELETE,TRUNCATE,TRIGGER')
        THEN RAISE EXCEPTION 'Ledger guard not verified'; END IF;
        EXECUTE format('ALTER ROLE %I NOLOGIN PASSWORD NULL',migrator);
        EXECUTE format('REVOKE %I FROM %I',owner_name,migrator);
        EXECUTE format('ALTER ROLE %I LOGIN',service);
    ELSE
        EXECUTE format('ALTER ROLE %I NOLOGIN',service);
    END IF;
END
$policy$;
\if :prepare
SELECT format('ALTER ROLE %I LOGIN PASSWORD %L VALID UNTIL %L', current_database() || '_migrate',
              :'migration_password', now()+interval '10 minutes') \gexec
\if :compose
SELECT format('ALTER ROLE %I PASSWORD %L', :'runtime', :'runtime_password') \gexec
\endif
\endif
COMMIT;
