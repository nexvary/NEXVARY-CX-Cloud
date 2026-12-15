import React, { useEffect, useState } from 'react';
import axios from 'axios';
import { useTranslation } from 'react-i18next';
import { Head, router } from '@inertiajs/react';
import { Smartphone, Copy, CheckCircle, AlertTriangle } from 'lucide-react';
import { RefreshCw } from '@/components/icons/ProductIcon';
import PbxDeleteDialog from '@/components/PbxDeleteDialog';
import AppLayout from '@/layouts/AppLayout';

interface Props {
    qr_data_uri: string | null;
    payload: string;
    expires_at: string;
    phone?: { current: string | null; fixed: boolean; options: { id: string; name: string }[] } | null;
    console_scopes?: string[];
    can_pair_organizations?: boolean;
    can_pair_sms?: boolean;
    can_pair_billing?: boolean;
    can_pair_call_flows?: boolean;
    can_pair_fax?: boolean;
    can_pair_queues?: boolean;
    can_pair_voicemail?: boolean;
    can_pair_ring_groups?: boolean;
    can_pair_ivr?: boolean;
    can_pair_pbx_provisioning?: boolean;
}

interface PairedDevice {
    renewable?: boolean;
    id: number;
    label: string;
    last_used_at: string | null;
    expires_at: string | null;
}

function DeviceInventory() {
    const { t, i18n } = useTranslation();
    const [devices, setDevices] = useState<PairedDevice[] | null>(null);
    const [revision, setRevision] = useState(0);
    const [renewing, setRenewing] = useState<PairedDevice>();
    const [saving, setSaving] = useState(false);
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

    async function renew(event: React.FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!renewing || saving) return;
        const form = event.currentTarget;
        const data = new FormData(form);
        setSaving(true);
        setMessage(undefined);
        try {
            await axios.post('/settings/devices/' + renewing.id + '/renew', {
                current_password: data.get('current_password'), code: data.get('code'),
            });
            setRenewing(undefined);
            setRevision(value => value + 1);
            setMessage({ error: false, text: 'device_inventory.renewed' });
        } catch {
            setMessage({ error: true, text: 'device_inventory.renew_failed' });
        } finally {
            form.reset();
            setSaving(false);
        }
    }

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
                <button type="button" className="nx-btn-ghost" disabled={Boolean(revoking || renewing)} onClick={() => {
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
                            {device.renewable && <button type="button" className="nx-btn-ghost"
                                disabled={Boolean(revoking || renewing)} onClick={() => { setMessage(undefined); setRenewing(device); }}>
                                {t('device_inventory.renew')}
                            </button>}
                            {renewing?.id === device.id && <form onSubmit={renew} className="space-y-2">
                                <label className="block">{t('mobile_pair_password')}
                                    <input className="nx-input" type="password" name="current_password" autoComplete="current-password" required />
                                </label>
                                <label className="block">{t('device_inventory.factor')}
                                    <input className="nx-input" name="code" autoComplete="one-time-code" maxLength={30} required />
                                </label>
                                <button className="nx-btn-primary" disabled={saving}>{t('device_inventory.renew')}</button>
                                <button className="nx-btn-ghost" type="button" disabled={saving} onClick={() => setRenewing(undefined)}>
                                    {t('common.cancel')}
                                </button>
                            </form>}
                        </div>
                        <button type="button" className="nx-btn-ghost text-red-400" disabled={Boolean(revoking || renewing)} onClick={() => { setMessage(undefined); setRevoking(device); }}>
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


function PhoneOrganization({ phone, ar }: { phone: NonNullable<Props['phone']>; ar: boolean }) {
    const [busy, setBusy] = useState(false);
    const [status, setStatus] = useState('');
    const [current, setCurrent] = useState(phone.current ?? '');
    const [selected, setSelected] = useState(current);
    const name = phone.options.find(item => item.id === current)?.name;
    async function save(event: React.FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const form = event.currentTarget;
        const data = new FormData(form);
        setBusy(true);
        setStatus('');
        try {
            await axios.put('/settings/devices/phone-organization', {
                organization: selected || null, password: data.get('password'), code: data.get('code'),
            });
            setCurrent(selected);
            setStatus(ar ? 'تم حفظ إعداد الهاتف.' : 'Phone settings saved.');
        } catch (error) {
            setStatus(axios.isAxiosError(error) && error.response?.status === 422
                ? (ar ? 'تحقق من كلمة المرور والرمز والمؤسسة.' : 'Check the password, code and organization.')
                : (ar ? 'تعذر الحفظ. راجع حالة الخادم.' : 'Could not save. Check server status.'));
        } finally {
            form.reset();
            setBusy(false);
        }
    }
    return <section className="nx-card p-4 mt-5 space-y-3">
        <h2 className="font-bold">{ar ? 'تسجيل خطوط الهاتف' : 'Extension sign-in'}</h2>
        <p>{name ?? (ar ? 'لا توجد مؤسسة نشطة محددة لتسجيل الخطوط.' : 'No active organization selected for phone sign-in.')}</p>
        {phone.fixed ? <p dir="ltr">NEXVARY_PHONE_TENANT_ID</p> :
            <form className="space-y-3" onSubmit={save}>
                <label>{ar ? 'مؤسسة خطوط الهاتف' : 'Phone organization'}
                    <select className="nx-input" value={selected} disabled={busy} onChange={e => setSelected(e.target.value)}>
                        <option value="">{ar ? 'إيقاف تسجيل الخطوط' : 'Disable phone sign-in'}</option>
                        {phone.options.map(item => <option key={item.id} value={item.id}>{item.name}</option>)}
                    </select>
                </label>
                {selected !== current && <>
                    <label>{ar ? 'كلمة مرور المالك' : 'Owner password'}
                        <input name="password" className="nx-input" type="password" required autoComplete="current-password" /></label>
                    <label>{ar ? 'رمز التطبيق أو رمز استرداد' : 'Authenticator or recovery code'}
                        <input name="code" className="nx-input" required dir="ltr" autoComplete="one-time-code" maxLength={30} /></label>
                    <button disabled={busy} className="nx-btn-primary">{ar ? 'حفظ إعداد الهاتف' : 'Save phone settings'}</button>
                </>}
            </form>}
        <p role="status">{status}</p>
    </section>;
}

export default function MobilePairing(standard: Props) {
    const { t, i18n } = useTranslation();
    const ar = i18n.language.startsWith('ar');
    const [duration, setDuration] = useState(168);
    const durations = new Map([[1, ar ? 'ساعة' : '1 hour'], [24, ar ? 'يوم' : '1 day'],
        [168, ar ? '7 أيام' : '7 days'], [720, ar ? '30 يومًا' : '30 days']]);
    const combined = Boolean(standard.console_scopes?.length);
    const [elevated, setElevated] = useState<Props | null>(null);
    const [password, setPassword] = useState('');
    const [error, setError] = useState('');
    const [pending, setPending] = useState(false);
    const { qr_data_uri, payload, expires_at } = elevated ?? standard;
    const [copyResult, setCopyResult] = useState<'copied' | 'copy_error'>();
    const [refreshing, setRefreshing] = useState(false);
    const [refreshFailed, setRefreshFailed] = useState(false);
    const organizations = i18n.language.startsWith('ar') ? 'إدارة المؤسسات' : 'Organization management';
    const consoleTitle = t(standard.can_pair_organizations ? 'mobile_pair_console_owner' : 'mobile_pair_console_tenant');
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
            const { data } = await axios.post<Props>('/settings/devices/pair/console', {
                duration_hours: duration,
                current_password: password,
            }, { headers: { Accept: 'application/json' } });
            setCopyResult(undefined);
            setElevated(data);
        } catch (failure) {
            const response = axios.isAxiosError<{ message?: string }>(failure) ? failure.response : undefined;
            setError(response?.data.message ?? t('mobile_pair_admin_failed'));
        } finally {
            setPassword('');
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

                {combined && !elevated && (
                    <form className="nx-card p-4 space-y-3" onSubmit={createManagementPairing}>
                        <strong>{consoleTitle}</strong>
                        <p>{t('mobile_pair_admin_hint')}</p>
                        {standard.can_pair_organizations && <p>{t('mobile_pair_owner_tools')}</p>}
                        <label className="block">
                            <span className="nx-label">{ar ? 'مدة إدارة الجهاز بعد الربط' : 'Device access after pairing'}</span>
                            <select className="nx-input" value={duration} disabled={pending}
                                onChange={event => setDuration(Number(event.target.value))}>
                                {[...durations].map(([hours, label]) => <option key={hours} value={hours}>{label}</option>)}
                            </select>
                        </label>
                        <p>{t('mobile_pair_console_detail')}</p>
                        <p>{standard.console_scopes?.map(key => key === 'organizations' ? organizations :
                            t('mobile_pair_' + key.replaceAll('-', '_'))).join(ar ? '، ' : ', ')}</p>
                        <label className="block">
                            <span className="nx-label">{t('mobile_pair_password')}</span>
                            <input className="nx-input" type="password" autoComplete="current-password"
                                value={password} onChange={event => setPassword(event.target.value)} required />
                        </label>
                        {error && <p role="alert" className="text-sm text-red-400">{error}</p>}
                        <button type="submit" disabled={pending} className="nx-btn-primary">
                            {pending ? t('common.loading') : t('mobile_pair_console_action')}
                        </button>
                    </form>
                )}

                {(!combined || elevated) && <>
                {/* QR card */}
                <div
                    className="rounded-2xl p-4 sm:p-6 flex flex-col items-center gap-4"
                    style={{ background: 'var(--nx-card)' }}
                >
                    {elevated ? <strong>{consoleTitle + ' · ' + durations.get(duration)}</strong> : <p className="text-sm text-nx-secondary">{t('mobile_pair_standard_duration')}</p>}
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
                </>}
                {refreshFailed && <p className="nx-error mt-3" role="alert">{t('pairing_view.refresh_error')}</p>}
                {standard.phone && <PhoneOrganization phone={standard.phone} ar={ar} />}
                <DeviceInventory />
            </div>
        </AppLayout>
    );
}
