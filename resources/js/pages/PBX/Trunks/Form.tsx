import { ProviderIcon } from '@/components/icons/ProviderIcon';
import { useTranslation } from 'react-i18next';
import React, { useState } from 'react';
import { Head, useForm, Link } from '@inertiajs/react';
import { ArrowLeft, ExternalLink, Info } from 'lucide-react';
import { Save } from '@/components/icons/ProductIcon';
import AppLayout from '@/layouts/AppLayout';

// ── Types ─────────────────────────────────────────────────────────────────────

interface PresetDefaults {
    sip_host?: string;
    sip_port?: number;
    transport?: string;
    realm?: string;
    proxy?: string;
    register?: boolean;
    caller_id_in_from?: boolean;
    auth_mode?: string;
}

interface Preset {
    key: string;
    label: string;
    version: string;
    docs_url: string | null;
    auth_modes: string[];
    defaults: Record<string, PresetDefaults>;
    preset_fields: string[];
    required_fields: string[];
    instructions: { en: string; ar: string };
}

interface Trunk {
    id?: string;
    name?: string;
    preset_key?: string;
    auth_mode?: string;
    sip_host?: string;
    sip_port?: number;
    transport?: string;
    proxy?: string;
    username?: string;
    realm?: string;
    caller_id_name?: string;
    caller_id_number?: string;
    caller_id_in_from?: boolean;
    register?: boolean;
    enabled?: boolean;
    preset_version?: string;
}

interface Props {
    trunk?: Trunk;
    presets: Record<string, Preset>;
    initialPresetKey?: string | null;
}

// ── Main Form ─────────────────────────────────────────────────────────────────

const TrunkForm: React.FC<Props> = ({ trunk, presets, initialPresetKey }) => {
    const { t, i18n } = useTranslation();
    const isEdit     = Boolean(trunk?.id);
    const initialPreset = !isEdit && initialPresetKey ? presets[initialPresetKey] : undefined;
    const initialMode = initialPreset?.auth_modes[0] ?? 'credential';
    const initialDefaults = initialPreset?.defaults[initialMode];
    const savedSpace = trunk?.preset_key === 'signalwire'
        ? trunk.sip_host?.match(/^([a-z0-9](?:[a-z0-9-]*[a-z0-9])?)\.sip\.signalwire\.com$/i)?.[1]
        : undefined;
    const [providerSearch, setProviderSearch] = useState('');

    const { data, setData, transform, post, patch, processing, errors } = useForm({
        name:               trunk?.name ?? '',
        preset_key:         trunk?.preset_key ?? initialPreset?.key ?? '',
        auth_mode:          trunk?.auth_mode ?? initialMode,
        sip_host:           trunk?.sip_host ?? initialDefaults?.sip_host ?? '',
        sip_port:           trunk?.sip_port ?? initialDefaults?.sip_port ?? 5060,
        transport:          trunk?.transport ?? initialDefaults?.transport ?? 'udp',
        proxy:              trunk?.proxy ?? initialDefaults?.proxy ?? '',
        username:           trunk?.username ?? '',
        sip_password:       '',
        realm:              trunk?.realm ?? initialDefaults?.realm ?? '',
        caller_id_name:     trunk?.caller_id_name ?? '',
        caller_id_number:   trunk?.caller_id_number ?? '',
        caller_id_in_from:  trunk?.caller_id_in_from ?? initialDefaults?.caller_id_in_from ?? true,
        register:           trunk?.register ?? initialDefaults?.register ?? true,
        enabled:            trunk?.enabled ?? false,
        preset_version:     trunk?.preset_version ?? initialPreset?.version ?? '',
        // SignalWire space derivation
        space_name:         savedSpace ?? '',
    });

    const [showUnlockWarning, setShowUnlockWarning] = useState(false);
    const [fieldsUnlocked, setFieldsUnlocked] = useState(false);

    const selectedPreset   = data.preset_key ? presets[data.preset_key] : null;
    const isSignalWire = data.preset_key === 'signalwire';
    const spaceError = errors.space_name ?? (errors.sip_host && !data.sip_host
        ? t('gateway_editor.space_required')
        : errors.sip_host);
    const providerQuery = providerSearch.trim().toLowerCase();
    const matchingPresets = Object.values(presets).filter(preset => preset.key === data.preset_key
        || preset.label.toLowerCase().includes(providerQuery) || preset.key.includes(providerQuery));
    const authModes = selectedPreset?.auth_modes ?? ['credential', 'ip_acl'];
    const ipAuthentication = data.auth_mode === 'ip_acl';
    const presetFieldsLocked = fieldsUnlocked ? [] : (selectedPreset?.preset_fields ?? []);
    const presetInstructions = (i18n.resolvedLanguage === 'ar' ? selectedPreset?.instructions.ar : selectedPreset?.instructions.en) ?? '';
    const docsUrl            = selectedPreset?.docs_url ?? null;

    const applyPresetDefaults = (key: string, mode: string) => {
        const preset = presets[key];
        const defaults = preset?.defaults[mode] ?? {};
        setData(previous => {
            const sameProvider = key === previous.preset_key;
            return {
                ...previous,
                preset_key: key,
                auth_mode: mode,
                space_name: sameProvider ? previous.space_name : '',
                sip_host: defaults.sip_host ?? (sameProvider ? previous.sip_host : ''),
                sip_port: defaults.sip_port ?? (sameProvider ? previous.sip_port : 5060),
                transport: defaults.transport ?? (sameProvider ? previous.transport : 'udp'),
                realm: defaults.realm ?? (sameProvider ? previous.realm : ''),
                proxy: defaults.proxy ?? (sameProvider ? previous.proxy : ''),
                username: sameProvider ? previous.username : '',
                sip_password: sameProvider ? previous.sip_password : '',
                register: defaults.register ?? mode === 'credential',
                caller_id_in_from: defaults.caller_id_in_from ?? (sameProvider ? previous.caller_id_in_from : true),
                preset_version: preset?.version ?? '',
            };
        });
    };

    const selectProvider = (key: string) => {
        applyPresetDefaults(key, presets[key].auth_modes[0]);
        setProviderSearch('');
        setShowUnlockWarning(false);
        setFieldsUnlocked(false);
    };

    const handleSpaceNameChange = (spaceName: string) => {
        setData(prev => ({
            ...prev,
            space_name: spaceName,
            sip_host: spaceName ? `${spaceName}.sip.signalwire.com` : (trunk?.sip_host ?? ''),
            realm:    spaceName ? `${spaceName}.sip.signalwire.com` : (trunk?.realm ?? ''),
        }));
    };

    const isPresetLocked = (field: string) =>
        presetFieldsLocked.includes(field);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        transform(({ space_name, ...fields }) => ({
            ...fields,
            ...(ipAuthentication ? { username: '', sip_password: '', register: false } : {}),
            ...(!isEdit && isSignalWire && space_name ? { space_name } : {}),
        }));
        if (isEdit) {
            patch(`/pbx/trunks/${trunk!.id}`);
        } else {
            post('/pbx/trunks');
        }
    };

    const fieldClass = (field: string, extra = '') =>
        `nx-input ${isPresetLocked(field) ? 'opacity-60 cursor-not-allowed' : ''} ${extra}`;

    return (
        <AppLayout title={isEdit ? t('gateway_editor.edit') : t('gateway_editor.new')}>
            <Head title={isEdit ? t('gateway_editor.edit') : t('gateway_editor.new')} />

            <div className="nx-page-header flex items-center gap-3">
                <Link href="/pbx/trunks" className="nx-btn-ghost p-1.5" aria-label={t('common.back')}>
                    <ArrowLeft aria-hidden="true" className="size-4 rtl:rotate-180" />
                </Link>
                <div>
                    <h1 className="nx-page-title">{isEdit ? t('gateway_editor.edit') : t('gateway_editor.new')}</h1>
                    <p className="nx-page-subtitle">{t('gateway_editor.intro')}</p>
                </div>
            </div>

            <div className="p-4 sm:p-6 max-w-3xl nx-animate-in">
                <form onSubmit={submit} className="space-y-6">

                    {/* ── Provider selection ─────────────────────────────────── */}
                    <div className="nx-card p-4 sm:p-6 space-y-4">
                        <h2 className="text-sm font-semibold text-nx-primary">{t('gateway_editor.provider')}</h2>
                        {!isEdit ? (
                            <div className="space-y-2">
                                <label htmlFor="provider-search" className="nx-label">{t('gateway_editor.provider_search')}</label>
                                <input id="provider-search" type="search" className="nx-input" value={providerSearch}
                                    onChange={event => setProviderSearch(event.target.value)} />
                                <label htmlFor="gateway-provider" className="nx-label">{t('gateway_editor.provider_select')}</label>
                                <select id="gateway-provider" className="nx-input" value={data.preset_key}
                                    onChange={event => selectProvider(event.target.value)}>
                                    <option value="" disabled>{t('gateway_editor.provider_select')}</option>
                                    {matchingPresets.map(preset => (
                                        <option key={preset.key} value={preset.key}>{preset.label}</option>
                                    ))}
                                </select>
                            </div>
                        ) : null}
                        {selectedPreset && (
                            <p className="flex items-center gap-2 text-sm">
                                <ProviderIcon provider={selectedPreset.key} />
                                {selectedPreset.label}
                            </p>
                        )}

                        {selectedPreset && presetInstructions && (
                            <div
                                className="flex gap-3 p-4 rounded-xl text-sm"
                                style={{ background: 'var(--nx-blue-muted)', borderInlineStart: '3px solid var(--nx-blue)' }}
                            >
                                <Info className="w-4 h-4 shrink-0 mt-0.5" style={{ color: 'var(--nx-blue)' }} />
                                <div>
                                    <p style={{ color: 'var(--nx-text-primary)' }}>{presetInstructions}</p>
                                    {docsUrl && (
                                        <a
                                            href={docsUrl}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            className="inline-flex items-center gap-1 mt-2 text-xs"
                                            style={{ color: 'var(--nx-text-primary)' }}
                                        >
                                            {t('gateway_editor.docs')}
                                            <ExternalLink className="w-3 h-3" />
                                        </a>
                                    )}
                                </div>
                            </div>
                        )}

                        {/* Auth mode selector — shown when provider supports multiple modes */}
                        {authModes.length > 1 && (
                            <div className="space-y-1.5">
                                <label className="text-xs font-medium text-nx-secondary uppercase tracking-wide">
                                    {t('gateway_editor.authentication')}
                                </label>
                                <div className="flex flex-wrap gap-2">
                                    {authModes.map(mode => (
                                        <button
                                            key={mode}
                                            type="button"
                                            onClick={() => applyPresetDefaults(data.preset_key, mode)}
                                            aria-pressed={data.auth_mode === mode}
                                            className="px-3 py-1.5 rounded-lg text-xs font-medium transition-all border"
                                            style={{
                                                background:  data.auth_mode === mode ? 'var(--nx-green)' : 'var(--nx-bg-elevated)',
                                                color:       data.auth_mode === mode ? '#000' : 'var(--nx-text-secondary)',
                                                borderColor: data.auth_mode === mode ? 'var(--nx-green)' : 'var(--nx-border)',
                                            }}
                                        >
                                            {mode === 'credential' ? t('gateway_editor.credential') : t('gateway_editor.ip')}
                                        </button>
                                    ))}
                                </div>
                            </div>
                        )}
                    </div>

                    {/* ── Gateway identity ───────────────────────────────────── */}
                    <div className="nx-card p-4 sm:p-6 space-y-4">
                        <h2 className="text-sm font-semibold text-nx-primary">{t('gateway_editor.identity')}</h2>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <label className="sm:col-span-2 grid gap-1.5 text-sm">
                                {t('gateway_editor.name')}
                                <input
                                    className="nx-input"
                                    value={data.name}
                                    onChange={e => setData('name', e.target.value)}
                                    required
                                    placeholder="e.g. Telnyx-Primary"
                                />
                                {errors.name && <p role="alert" className="nx-error">{errors.name}</p>}
                            </label>

                            {/* SignalWire space name helper */}
                            {isSignalWire && (
                                <div className="sm:col-span-2 grid gap-1.5 text-sm">
                                    <label htmlFor="signalwire-space">{t('gateway_editor.space')}</label>
                                    <input
                                        id="signalwire-space"
                                        className="nx-input"
                                        value={data.space_name}
                                        onChange={e => handleSpaceNameChange(e.target.value)}
                                        placeholder="mycompany"
                                        aria-required={!isEdit}
                                        aria-invalid={Boolean(spaceError)}
                                        aria-describedby={spaceError ? 'signalwire-host signalwire-space-error' : 'signalwire-host'}
                                    />
                                    <span id="signalwire-host" className="text-xs text-nx-muted">
                                        {t('gateway_editor.host')} <bdi>{data.sip_host || '<space>.sip.signalwire.com'}</bdi>
                                    </span>
                                    {spaceError && <p id="signalwire-space-error" role="alert" className="nx-error">{spaceError}</p>}
                                </div>
                            )}

                            {/* SIP Host */}
                            {!isSignalWire && (
                                <label className="sm:col-span-2 grid gap-1.5 text-sm">
                                    SIP Host
                                    {isPresetLocked('sip_host') && (
                                        <PresetBadge onOverride={() => setShowUnlockWarning(true)} />
                                    )}
                                    <input
                                        className={fieldClass('sip_host')}
                                        value={data.sip_host}
                                        onChange={e => setData('sip_host', e.target.value)}
                                        readOnly={isPresetLocked('sip_host')}
                                        required
                                        dir="ltr"
                                        placeholder="sip.example.com"
                                    />
                                    {errors.sip_host && <p role="alert" className="nx-error">{errors.sip_host}</p>}
                                </label>
                            )}

                            <label className="grid gap-1.5 text-sm">
                                Port
                                {isPresetLocked('sip_port') && <PresetBadge onOverride={() => setShowUnlockWarning(true)} />}
                                <input
                                    type="number"
                                    className={fieldClass('sip_port')}
                                    value={data.sip_port}
                                    onChange={e => setData('sip_port', Number(e.target.value))}
                                    readOnly={isPresetLocked('sip_port')}
                                    min={1} max={65535} dir="ltr"
                                />
                            </label>

                            <label className="grid gap-1.5 text-sm">
                                Transport
                                {isPresetLocked('transport') && <PresetBadge onOverride={() => setShowUnlockWarning(true)} />}
                                <select
                                    className="nx-input"
                                    value={data.transport}
                                    onChange={e => setData('transport', e.target.value)}
                                    disabled={isPresetLocked('transport')}
                                >
                                    <option value="udp">UDP</option>
                                    <option value="tcp">TCP</option>
                                    <option value="tls">{t('gateway_editor.tls')}</option>
                                </select>
                            </label>

                            <label className="grid gap-1.5 text-sm">
                                {t('gateway_editor.proxy')}
                                <input
                                    className="nx-input"
                                    value={data.proxy}
                                    onChange={e => setData('proxy', e.target.value)}
                                    dir="ltr"
                                    placeholder="optional"
                                />
                            </label>

                            <label className="grid gap-1.5 text-sm">
                                Realm
                                {isPresetLocked('realm') && <PresetBadge onOverride={() => setShowUnlockWarning(true)} />}
                                <input
                                    className={fieldClass('realm')}
                                    value={data.realm}
                                    onChange={e => setData('realm', e.target.value)}
                                    readOnly={isPresetLocked('realm')}
                                    dir="ltr"
                                    placeholder="optional — defaults to SIP host"
                                />
                            </label>
                        </div>
                    </div>

                    {/* ── Credentials (credential mode only) ────────────────── */}
                    {data.auth_mode === 'credential' && (
                        <div className="nx-card p-4 sm:p-6 space-y-4">
                            <h2 className="text-sm font-semibold text-nx-primary">{t('gateway_editor.credential')}</h2>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <label className="grid gap-1.5 text-sm">
                                    {t('gateway_editor.username')}
                                    <input
                                        className="nx-input"
                                        value={data.username}
                                        onChange={e => setData('username', e.target.value)}
                                        required={data.auth_mode === 'credential'}
                                        dir="ltr"
                                        autoComplete="off"
                                    />
                                    {errors.username && <p role="alert" className="nx-error">{errors.username}</p>}
                                </label>

                                <label className="grid gap-1.5 text-sm">
                                    {t('gateway_editor.password')}
                                    <input
                                        type="password"
                                        className="nx-input"
                                        value={data.sip_password}
                                        onChange={e => setData('sip_password', e.target.value)}
                                        placeholder={isEdit ? t('gateway_editor.password_unchanged') : ''}
                                        dir="ltr"
                                        autoComplete="new-password"
                                    />
                                    {errors.sip_password && <p role="alert" className="nx-error">{errors.sip_password}</p>}
                                </label>
                            </div>
                        </div>
                    )}

                    {/* IP ACL info banner */}
                    {data.auth_mode === 'ip_acl' && (
                        <div
                            className="nx-card p-4 flex flex-wrap gap-3 items-start"
                            style={{ borderColor: 'var(--nx-warning)', borderInlineStartWidth: '3px' }}
                        >
                            <Info className="w-4 h-4 shrink-0 mt-0.5" style={{ color: 'var(--nx-warning)' }} />
                            <p className="text-sm" style={{ color: 'var(--nx-text-secondary)' }}>
                                {t('gateway_editor.ip_help')}
                            </p>
                        </div>
                    )}

                    {/* ── Caller ID & routing ────────────────────────────────── */}
                    <div className="nx-card p-4 sm:p-6 space-y-4">
                        <h2 className="text-sm font-semibold text-nx-primary">
                            {t('gateway_editor.caller_routing')}
                        </h2>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <label className="grid gap-1.5 text-sm">
                                {t('gateway_editor.caller_name')}
                                <input
                                    className="nx-input"
                                    value={data.caller_id_name}
                                    onChange={e => setData('caller_id_name', e.target.value)}
                                    dir="ltr"
                                />
                            </label>
                            <label className="grid gap-1.5 text-sm">
                                {t('gateway_editor.caller_number')}
                                <input
                                    className="nx-input"
                                    value={data.caller_id_number}
                                    onChange={e => setData('caller_id_number', e.target.value)}
                                    dir="ltr"
                                    placeholder="+1XXXXXXXXXX"
                                />
                            </label>

                            <label className="sm:col-span-2 flex items-center gap-3 p-3 rounded-xl cursor-pointer"
                                style={{ background: 'var(--nx-bg-elevated)' }}>
                                <input
                                    type="checkbox"
                                    checked={data.caller_id_in_from}
                                    onChange={e => setData('caller_id_in_from', e.target.checked)}
                                    className="w-4 h-4"
                                />
                                <div>
                                    <p className="text-sm text-nx-primary font-medium">{t('gateway_editor.from_header')}</p>
                                    <p className="text-xs text-nx-muted">
                                        {t('gateway_editor.from_help')}
                                    </p>
                                </div>
                            </label>

                            <label className="flex items-center gap-3 p-3 rounded-xl cursor-pointer"
                                style={{ background: 'var(--nx-bg-elevated)' }}>
                                <input
                                    type="checkbox"
                                    checked={!ipAuthentication && data.register}
                                    onChange={e => setData('register', e.target.checked)}
                                    disabled={ipAuthentication || isPresetLocked('register')}
                                    className="w-4 h-4"
                                />
                                <div>
                                    <p className="text-sm text-nx-primary font-medium">{t('gateway_editor.registration')}</p>
                                    <p className="text-xs text-nx-muted">{t('gateway_editor.registration_help')}</p>
                                </div>
                            </label>

                            {isEdit && (
                                <label className="flex items-center gap-3 p-3 rounded-xl cursor-pointer"
                                    style={{ background: 'var(--nx-bg-elevated)' }}>
                                    <input
                                        type="checkbox"
                                        checked={data.enabled}
                                        onChange={e => setData('enabled', e.target.checked)}
                                        className="w-4 h-4"
                                    />
                                    <div>
                                        <p className="text-sm text-nx-primary font-medium">{t('common.enabled')}</p>
                                        <p className="text-xs text-nx-muted">{t('gateway_editor.enable_help')}</p>
                                    </div>
                                </label>
                            )}
                        </div>
                    </div>

                    {/* Preset override warning */}
                    {showUnlockWarning && (
                        <div
                            className="nx-card p-4 flex flex-wrap gap-3 items-start"
                            style={{ borderColor: 'var(--nx-warning)', borderInlineStartWidth: '3px' }}
                        >
                            <Info className="w-4 h-4 shrink-0 mt-0.5" style={{ color: 'var(--nx-warning)' }} />
                            <p className="text-sm" style={{ color: 'var(--nx-text-secondary)' }}>
                                {t('gateway_editor.override_help')}
                            </p>
                            <button
                                type="button"
                                className="text-xs underline ms-auto shrink-0"
                                onClick={() => { setFieldsUnlocked(true); setShowUnlockWarning(false); }}
                                style={{ color: 'var(--nx-warning)' }}
                            >
                                {t('gateway_editor.unlock')}
                            </button>
                        </div>
                    )}

                    {Object.entries(errors).filter(([field]) => !['name', 'sip_host', 'username'].includes(field) && !(isSignalWire && field === 'space_name')).map(([field, error]) =>
                        <p key={field} role="alert" className="nx-error">{error}</p>)}
                    <div className="flex flex-wrap gap-3">
                        <button type="submit" disabled={processing} className="nx-btn-primary flex items-center gap-2">
                            <Save className="w-4 h-4" />
                            {processing ? t('common.loading') : isEdit ? t('common.save') : t('gateway_editor.create')}
                        </button>
                        <Link href="/pbx/trunks" className="nx-btn-ghost">{t('common.cancel')}</Link>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
};

const PresetBadge: React.FC<{ onOverride: () => void }> = ({ onOverride }) => {
    const { t } = useTranslation();
    return (
    <span className="inline-flex items-center gap-1 text-xs" style={{ color: 'var(--nx-blue)' }}>
        {t('gateway_editor.preset')}
        <button type="button" onClick={onOverride} className="underline hover:opacity-70">
            {t('gateway_editor.override')}
        </button>
    </span>
    );
};

export default TrunkForm;
