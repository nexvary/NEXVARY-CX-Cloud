import React, { useEffect, useState } from 'react';
import axios from 'axios';
import { useTranslation } from 'react-i18next';
import { Head, router, usePage } from '@inertiajs/react';
import { Smartphone, Copy, CheckCircle, AlertTriangle } from 'lucide-react';
import { RefreshCw } from '@/components/icons/ProductIcon';
import PbxDeleteDialog from '@/components/PbxDeleteDialog';
import AppLayout from '@/layouts/AppLayout';

interface Props {
    qr_data_uri: string | null;
    payload: string;
    expires_at: string;
    console_scopes?: string[];
    can_pair_organizations?: boolean;
    can_pair_sms?: boolean;
    can_pair_billing?: boolean;
    can_pair_call_flows?: boolean;
    can_pair_voicemail?: boolean;
    can_pair_ring_groups?: boolean;
    can_pair_ivr?: boolean;
    can_pair_pbx_provisioning?: boolean;
}

interface PairedDevice {
    id: number;
    label: string;
    last_used_at: string | null;
    expires_at: string | null;
}

function DeviceInventory() {
    const { t, i18n } = useTranslation();
    const [devices, setDevices] = useState<PairedDevice[] | null>(null);
    const [revision, setRevision] = useState(0);
    const [revoking, setRevoking] = useState<PairedDevice>();
    const [message, setMessage] = useState<{ error: boolean; text: string }>();

    useEffect(() => {
        const controller = new AbortController();
        axios.get<{ data: PairedDevice[] }>('/settings/devices/inventory', { signal: controller.signal })
            .then(({ data }) => setDevices(data.data))
            .catch(error => {
                if (!axios.isCancel(error)) setMessage({ error: true, text: 'device_inventory.load_failed' });
            });

        return () => controller.abort();
    }, [revision]);

    function revoked(device: PairedDevice) {
        setRevoking(undefined);
        setDevices(current => current?.filter(item => item.id !== device.id) ?? null);
        setMessage({ error: false, text: 'device_inventory.revoked' });
    }

    const formatDate = (value: string) => new Date(value).toLocaleString(i18n.language);

    return (
        <section className="nx-card mt-5 p-4 space-y-3">
            <div className="flex items-center justify-between gap-3">
                <h2 className="text-base font-semibold text-nx-primary">{t('device_inventory.title')}</h2>
                <button type="button" className="nx-btn-ghost" disabled={Boolean(revoking)} onClick={() => {
                    setMessage(undefined);
                    setDevices(null);
                    setRevision(current => current + 1);
                }}>{t('device_inventory.refresh')}</button>
            </div>
            {message && <p role={message.error ? 'alert' : 'status'} className={message.error ? 'text-sm text-red-400' : 'text-sm text-nx-secondary'}>{t(message.text)}</p>}
            {devices === null && !message && <p role="status" className="text-sm text-nx-muted">{t('device_inventory.loading')}</p>}
            {devices?.length === 0 && <p className="text-sm text-nx-muted">{t('device_inventory.empty')}</p>}
            <ul className="divide-y divide-nx">
                {devices?.map(device => (
                    <li key={device.id} className="flex items-start justify-between gap-3 py-3">
                        <div className="min-w-0">
                            <p className="break-words text-sm font-medium text-nx-primary">{device.label}</p>
                            <p className="text-xs text-nx-muted">{device.last_used_at
                                ? t('device_inventory.last_seen', { date: formatDate(device.last_used_at) })
                                : t('device_inventory.never_used')}</p>
                            {device.expires_at && <p className="text-xs text-nx-muted">{t('device_inventory.expires', { date: formatDate(device.expires_at) })}</p>}
                        </div>
                        <button type="button" className="nx-btn-ghost text-red-400" disabled={Boolean(revoking)} onClick={() => { setMessage(undefined); setRevoking(device); }}>
                            {t('device_inventory.revoke')}
                        </button>
                    </li>
                ))}
            </ul>
            {revoking && <PbxDeleteDialog url={`/settings/devices/${revoking.id}`}
                title={t('device_inventory.revoke')} body={t('device_inventory.confirm', { name: revoking.label })}
                confirmLabel={t('device_inventory.revoke')} onCancel={() => setRevoking(undefined)}
                onDeleted={() => revoked(revoking)} />}
        </section>
    );
}

export default function MobilePairing(standard: Props) {
    const { t, i18n } = useTranslation();
    const { fusionPbx } = usePage<{ fusionPbx: boolean }>().props;
    const [elevated, setElevated] = useState<Props | null>(null);
    const [scope, setScope] = useState(fusionPbx ? 'devices' : 'extensions');
    const [issuedScope, setIssuedScope] = useState('extensions');
    const [password, setPassword] = useState('');
    const [code, setCode] = useState('');
    const [error, setError] = useState('');
    const [pending, setPending] = useState(false);
    const { qr_data_uri, payload, expires_at } = elevated ?? standard;
    const [copyResult, setCopyResult] = useState<'copied' | 'copy_error'>();
    const [refreshing, setRefreshing] = useState(false);
    const [refreshFailed, setRefreshFailed] = useState(false);
    const organizations = i18n.language.startsWith('ar') ? 'إدارة المؤسسات' : 'Organization management';
    const consoleTitle = t(standard.can_pair_organizations ? 'mobile_pair_console_owner' : 'mobile_pair_console_tenant');
    const scopeTitles: Record<string, string> = {
        console: consoleTitle,
        extensions: t('mobile_pair_admin_active'),
        trunks: t('mobile_pair_trunks_active'),
        devices: t('mobile_pair_devices_active'),
        organizations,
        'ring-groups': t('mobile_pair_ring_groups_active'),
        ivr: t('mobile_pair_ivr_active'),
        'sip-profiles': t('mobile_pair_sip_profiles_active'),
        provisioning: t('mobile_pair_provisioning_active'),
        calls: t('mobile_pair_calls_active'),
        recordings: t('mobile_pair_recordings_active'),
        sms: t('mobile_pair_sms_active'),
        billing: t('mobile_pair_billing_active'),
        'call-flows': t('mobile_pair_call_flows_active'),
        voicemail: t('mobile_pair_voicemail_active'),
    };
    const scopeActions: Record<string, string> = {
        console: t('mobile_pair_console_action'),
        extensions: t('mobile_pair_admin'),
        trunks: t('mobile_pair_trunks_button'),
        devices: t('mobile_pair_devices'),
        organizations,
        'ring-groups': t('mobile_pair_ring_groups'),
        ivr: t('mobile_pair_ivr'),
        'sip-profiles': t('mobile_pair_sip_profiles'),
        provisioning: t('mobile_pair_provisioning'),
        calls: t('mobile_pair_calls'),
        recordings: t('mobile_pair_recordings'),
        sms: t('mobile_pair_sms'),
        billing: t('mobile_pair_billing'),
        'call-flows': t('mobile_pair_call_flows'),
        voicemail: t('mobile_pair_voicemail'),
    };

    const expiryLabel = new Date(expires_at).toLocaleTimeString(i18n.resolvedLanguage, {
        hour: '2-digit',
        minute: '2-digit',
    });

    function refresh() {
        setElevated(null);
        setCopyResult(undefined);
        setRefreshFailed(false);
        router.reload({
            only: ['qr_data_uri', 'payload', 'expires_at'],
            onStart: () => setRefreshing(true),
            onFinish: () => setRefreshing(false),
            onError: () => setRefreshFailed(true),
        });
    }

    async function createManagementPairing(event: React.FormEvent) {
        event.preventDefault();
        setPending(true);
        setError('');
        setElevated(null);
        try {
            const { data } = await axios.post<Props>(`/settings/devices/pair/${scope}`, {
                current_password: password,
                code,
            }, { headers: { Accept: 'application/json' } });
            setIssuedScope(scope);
            setElevated(data);
        } catch (failure) {
            const response = axios.isAxiosError<{ message?: string }>(failure) ? failure.response : undefined;
            setError(response?.data.message ?? t('mobile_pair_admin_failed'));
        } finally {
            setPassword('');
            setCode('');
            setPending(false);
        }
    }

    async function copyPayload() {
        try {
            await navigator.clipboard.writeText(payload);
            setCopyResult('copied');
        } catch {
            setCopyResult('copy_error');
        }
    }

    return (
        <AppLayout>
            <Head title={t('pairing_view.title')} />

            <div className="max-w-lg mx-auto px-4 py-8">
                {/* Header */}
                <div className="flex items-center gap-3 mb-6">
                    <div className="p-2 rounded-xl" style={{ background: 'var(--nx-blue-muted)' }}>
                        <Smartphone className="w-6 h-6" style={{ color: 'var(--nx-blue)' }} />
                    </div>
                    <div>
                        <h1 className="text-lg font-semibold" style={{ color: 'var(--nx-text-primary)' }}>
                            {t('pairing_view.title')}
                        </h1>
                        <p className="text-sm" style={{ color: 'var(--nx-text-muted)' }}>
                            {t('pairing_view.intro')}
                        </p>
                    </div>
                </div>

                {/* QR card */}
                <div
                    className="rounded-2xl p-4 sm:p-6 flex flex-col items-center gap-4"
                    style={{ background: 'var(--nx-card)' }}
                >
                    {elevated ? <strong>{scopeTitles[issuedScope]}</strong> : <p className="text-sm text-nx-secondary">{t('mobile_pair_standard_duration')}</p>}
                    {qr_data_uri ? (
                        <img
                            src={qr_data_uri}
                            alt={t('pairing_view.qr')}
                            className="w-64 max-w-full aspect-square rounded-xl"
                            style={{ background: '#fff', padding: '8px' }}
                        />
                    ) : (
                        <div
                            className="w-64 max-w-full aspect-square rounded-xl flex items-center justify-center gap-2 flex-col"
                            style={{ background: 'var(--nx-bg)', color: 'var(--nx-muted)' }}
                        >
                            <AlertTriangle className="w-8 h-8" />
                            <span className="text-sm text-center px-4">
                                {t('pairing_view.qr_unavailable')}
                            </span>
                        </div>
                    )}

                    {/* Expiry + refresh */}
                    <div className="flex items-center gap-2 text-sm" style={{ color: 'var(--nx-text-muted)' }}>
                        <span>{t('pairing_view.expires', { time: expiryLabel })}</span>
                        <button
                            type="button" onClick={refresh} disabled={refreshing || pending}
                            className="flex items-center gap-1 hover:opacity-80 transition-opacity"
                            aria-label={t('pairing_view.refresh')}
                        >
                            <RefreshCw className="w-3.5 h-3.5" />
                            <span>{t(refreshing ? 'common.loading' : 'pairing_view.refresh')}</span>
                        </button>
                    </div>
                </div>

                {(!fusionPbx || standard.can_pair_organizations || standard.can_pair_billing || scope === 'devices') && (
                    <form className="nx-card mt-5 p-4 space-y-3" onSubmit={createManagementPairing}>
                        <p className="text-sm text-nx-muted">{t('mobile_pair_admin_hint')}</p>
                        <label className="block">
                            <span className="nx-label">{t('mobile_pair_scope')}</span>
                            <select className="nx-input" value={scope} disabled={pending || refreshing} onChange={event => {
                                setScope(event.target.value);
                                setElevated(null);
                                setError('');
                                setPassword('');
                                setCode('');
                                setCopyResult(undefined);
                            }}>
                                {!!standard.console_scopes?.length && <option value="console">{consoleTitle}</option>}
                                {!fusionPbx && <option value="extensions">{t('mobile_pair_extensions')}</option>}
                                {!fusionPbx && <option value="trunks">{t('mobile_pair_trunks')}</option>}
                                {standard.can_pair_ring_groups && <option value="ring-groups">{t('mobile_pair_ring_groups')}</option>}
                                {standard.can_pair_ivr && <option value="ivr">{t('mobile_pair_ivr')}</option>}
                                {standard.can_pair_pbx_provisioning && <option value="sip-profiles">{t('mobile_pair_sip_profiles')}</option>}
                                {standard.can_pair_pbx_provisioning && <option value="provisioning">{t('mobile_pair_provisioning')}</option>}
                                {standard.can_pair_pbx_provisioning && <option value="calls">{t('mobile_pair_calls')}</option>}
                                {standard.can_pair_pbx_provisioning && <option value="recordings">{t('mobile_pair_recordings')}</option>}
                                {standard.can_pair_voicemail && <option value="voicemail">{t('mobile_pair_voicemail')}</option>}
                                {standard.can_pair_call_flows && <option value="call-flows">{t('mobile_pair_call_flows')}</option>}
                                {standard.can_pair_sms && <option value="sms">{t('mobile_pair_sms')}</option>}
                                {standard.can_pair_billing && <option value="billing">{t('mobile_pair_billing')}</option>}
                                <option value="devices">{t('mobile_pair_devices')}</option>
                                {standard.can_pair_organizations && <option value="organizations">{organizations}</option>}
                            </select>
                        </label>
                        {scope === 'console' && <div className="text-sm text-nx-secondary space-y-2">
                            {standard.can_pair_organizations && <p>{t('mobile_pair_owner_tools')}</p>}
                            <p>{t('mobile_pair_console_detail')}</p>
                            <p>{standard.console_scopes?.map(key => key === 'organizations' ? organizations :
                                t('mobile_pair_' + key.replaceAll('-', '_'))).join(i18n.language.startsWith('ar') ? '، ' : ', ')}</p>
                        </div>}
                        <label className="block">
                            <span className="nx-label">{t('mobile_pair_password')}</span>
                            <input className="nx-input" type="password" autoComplete="current-password"
                                value={password} onChange={event => setPassword(event.target.value)} required />
                        </label>
                        <label className="block">
                            <span className="nx-label">{t('mobile_pair_code')}</span>
                            <input className="nx-input" inputMode="numeric" autoComplete="one-time-code" pattern="[0-9]{6}"
                                value={code} onChange={event => setCode(event.target.value)} required />
                        </label>
                        {error && <p role="alert" className="text-sm text-red-400">{error}</p>}
                        <button type="submit" disabled={pending} className="nx-btn-primary">
                            {pending ? t('common.loading') : scopeActions[scope]}
                        </button>
                    </form>
                )}

                {refreshFailed && <p className="nx-error mt-3" role="alert">{t('pairing_view.refresh_error')}</p>}

                <ol className="mt-5 list-decimal space-y-2 ps-5 text-sm text-nx-secondary">
                    {(['step_server', 'step_scan', 'step_confirm'] as const).map(step =>
                        <li key={step}>{t(`pairing_view.${step}`)}</li>)}
                </ol>

                {/* Manual paste fallback */}
                <div className="mt-6">
                    <p className="text-xs mb-2" style={{ color: 'var(--nx-text-muted)' }}>
                        {t('pairing_view.manual')}
                    </p>
                    <div
                        className="rounded-xl p-3 flex items-center gap-3"
                        style={{ background: 'var(--nx-bg)' }}
                    >
                        <code
                            className="flex-1 text-xs break-all select-all"
                            style={{ color: 'var(--nx-text-primary)' }}
                        >
                            {payload}
                        </code>
                        <button
                            onClick={copyPayload}
                            className="shrink-0 p-2 rounded-lg hover:opacity-80 transition-opacity"
                            style={{ background: 'var(--nx-blue-muted)' }}
                            aria-label={t('pairing_view.copy')}
                        >
                            {copyResult === 'copied'
                                ? <CheckCircle className="w-4 h-4" style={{ color: 'var(--nx-green)' }} />
                                : <Copy className="w-4 h-4" style={{ color: 'var(--nx-blue)' }} />
                            }
                        </button>
                    </div>
                </div>
                {copyResult && <p role={copyResult === 'copied' ? 'status' : 'alert'} className="mt-2 text-sm text-nx-secondary">
                    {t(`pairing_view.${copyResult}`)}
                </p>}
                <DeviceInventory />
            </div>
        </AppLayout>
    );
}
