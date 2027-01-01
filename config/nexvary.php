<?php

return [
    'recording_lab' => ['user' => env('CX_MINIO_LAB_USER'), 'password' => env('CX_MINIO_LAB_PASSWORD')],
    // ── Installation State ────────────────────────────────────────────────
    'installed' => env('NEXVARY_INSTALLED', false),
    'phone_tenant' => env('NEXVARY_PHONE_TENANT_ID'),
    'verify_email' => env('NEXVARY_VERIFY_EMAIL', false),
    'developer_contact_email' => env('NEXVARY_DEVELOPER_CONTACT_EMAIL'),
    'native_owner_setup' => env('NEXVARY_NATIVE_OWNER_SETUP', false),
    'install_secret' => env('NEXVARY_INSTALL_SECRET'),
    'fusionpbx_preconfigured_setup' => env('NEXVARY_FUSIONPBX_PRECONFIGURED_SETUP', false),
    'engineering_mfa_lease' => env('NEXVARY_ENGINEERING_MFA_LEASE', false),
    'bundle_lab' => env('CX_BUNDLE_LAB'),
    'subscription_lab' => env('CX_SUBSCRIPTION_LAB'),
    'invoice_lab_port' => env('CX_INVOICE_LAB_PORT'),
    'smtp_admin_hosts' => env('NEXVARY_SMTP_ADMIN_HOSTS', ''),
    'version' => env('NEXVARY_VERSION', '1.0.0'),

    // ── FreeSWITCH ────────────────────────────────────────────────────────
    'freeswitch' => [
        'fusionpbx'    => env('FREESWITCH_FUSIONPBX', false),
        'fusionpbx_admin_url' => env('FUSIONPBX_ADMIN_URL'),
        'host'         => env('FREESWITCH_HOST', '127.0.0.1'),
        'esl_port'     => (int) env('FREESWITCH_ESL_PORT', 8021),
        'esl_password' => env('FREESWITCH_ESL_PASSWORD', ''),
        'sip_host'     => env('FREESWITCH_SIP_HOST', '127.0.0.1'),
        'sip_port'     => (int) env('FREESWITCH_SIP_PORT', 5060),
        'tls_port'     => (int) env('FREESWITCH_TLS_PORT', 5061),
        'conf_dir'     => env('FREESWITCH_CONF_DIR', '/etc/freeswitch'),
        'manage_tenant_xml' => env('FREESWITCH_MANAGE_TENANT_XML', false),
        'log_dir'      => env('FREESWITCH_LOG_DIR', '/var/log/freeswitch'),
        'recordings_dir' => env('FREESWITCH_RECORDINGS_DIR',
            env('FREESWITCH_CONF_DIR') === '/usr/local/freeswitch/conf'
                ? '/usr/local/freeswitch/recordings' : '/var/lib/freeswitch/recordings'),
        'voicemail_dir' => env('FREESWITCH_VOICEMAIL_DIR',
            env('FREESWITCH_CONF_DIR') === '/usr/local/freeswitch/conf'
                ? '/usr/local/freeswitch/storage/voicemail/default' : '/var/lib/freeswitch/storage/voicemail/default'),
        // Match the native default profile's max-record-len. Unset preserves legacy media.
        'voicemail_max_seconds' => env('NEXVARY_VOICEMAIL_MAX_SECONDS'),
        'voicemail_email' => env('NEXVARY_VOICEMAIL_EMAIL', false),
        'announcements_dir' => env('FREESWITCH_ANNOUNCEMENTS_DIR'),
        'fax_dir' => env('FREESWITCH_FAX_DIR'),
        'fax_pdf_binary' => env('NEXVARY_FAX_PDF_BINARY'),
        'fax_pdf_renderer' => env('NEXVARY_FAX_PDF_RENDERER'),
        'fax_outbox_enabled' => env('NEXVARY_FAX_OUTBOX_ENABLED', false),
        'fax_mail_binding' => env('NEXVARY_FAX_MAIL_BINDING'),
        'fax_internal_retry' => env('NEXVARY_FAX_INTERNAL_RETRY', false),
        'fax_external_enabled' => env('NEXVARY_FAX_EXTERNAL_ENABLED', false),
        'fax_email_enabled' => env('NEXVARY_FAX_EMAIL_ENABLED', false),
        // Shared secret for the CDR webhook (mod_xml_cdr → POST /webhooks/freeswitch/cdr)
        'cdr_secret'   => env('NEXVARY_CDR_SECRET'),
        'admission_secret' => env('NEXVARY_OUTBOUND_ADMISSION_SECRET'),
        'admission_url' => env('NEXVARY_OUTBOUND_ADMISSION_URL'),
    ],

    'web_health_url' => env('NEXVARY_WEB_HEALTH_URL'),
    'fraud_alert_recipient' => env('NEXVARY_FRAUD_ALERT_RECIPIENT'),

    'billing' => [
        'enforce_outbound_limits' => env('NEXVARY_BILLING_OUTBOUND_LIMITS', false),
        // Optional private local file; supplier costs are reported only when a contract is configured.
        'supplier_tariffs' => env('NEXVARY_SUPPLIER_TARIFFS', storage_path('app/private/supplier-tariffs.csv')),
    ],

    // ── WebRTC Bridge ─────────────────────────────────────────────────────
    'webrtc' => [
        'call_quality' => env('NEXVARY_CALL_QUALITY', false),
        'browser_registration' => in_array(env('RTC_BROWSER_REGISTRATION'), [true, 'outbound', 'calling'], true),
        'browser_calling' => in_array(env('RTC_BROWSER_REGISTRATION'), ['outbound', 'calling'], true),
        'browser_receiving' => env('RTC_BROWSER_REGISTRATION') === 'calling',
        'registration_signing_key' => env('RTC_REGISTRATION_SIGNING_KEY'),
        'turn_rest_secret' => env('RTC_TURN_REST_SECRET'),
        'bridge_url'  => env('RTC_BRIDGE_URL', 'ws://127.0.0.1:3000'),
        'bridge_token'=> env('RTC_BRIDGE_TOKEN'),
        'stun'        => env('STUN_SERVER', 'stun:stun.l.google.com:19302'),
        'turn'        => env('TURN_SERVER'),
        'turn_user'   => env('TURN_USER'),
        'turn_cred'   => env('TURN_CREDENTIAL'),
    ],

    // ── Telnyx ────────────────────────────────────────────────────────────
    'telnyx' => [
        'api_key'              => env('TELNYX_API_KEY'),
        'public_key'           => env('TELNYX_PUBLIC_KEY'),
        'webhook_public_key'   => env('TELNYX_WEBHOOK_PUBLIC_KEY'),
        'messaging_profile_id' => env('TELNYX_MESSAGING_PROFILE_ID'),
        'webhook_secret'       => env('TELNYX_WEBHOOK_SECRET'),
        'sip_trunk_id'         => env('TELNYX_SIP_TRUNK_ID'),
        'sms_per_tenant_minute' => (int) env('TELNYX_SMS_PER_TENANT_MINUTE', 60),
    ],

    // ── Voice AI ──────────────────────────────────────────────────────────
    'ai' => [
        'enabled'       => env('VOICE_AI_ENABLED', false),
        'provider'      => env('AI_PROVIDER', 'openai'),
        'openai_key'    => env('OPENAI_API_KEY'),
        'default_model' => env('OPENAI_DEFAULT_MODEL', 'gpt-4o'),
        'tts_engine'    => env('TTS_ENGINE', 'openai'),
        'stt_engine'    => env('STT_ENGINE', 'openai'),
    ],

    // ── Security ──────────────────────────────────────────────────────────
    'security' => [
        'mfa_enabled'          => env('MFA_ENABLED', true),
        'max_login_attempts'   => env('SESSION_MAX_ATTEMPTS', 5),
        'admin_network_allow'  => env('ADMIN_NETWORK_ALLOW'),
        'toll_fraud_protection'=> env('TOLL_FRAUD_PROTECTION', true),
        'max_concurrent_calls' => (int) env('MAX_CONCURRENT_CALLS', 50),
        'max_international_calls' => (int) env('MAX_INTERNATIONAL_CALLS', 10),
    ],

    // ── Recordings ────────────────────────────────────────────────────────
    'recordings' => [
        'storage'        => env('RECORDING_STORAGE', 'local'),
        'retention_days' => (int) env('RECORDING_RETENTION_DAYS', 90),
    ],
];
