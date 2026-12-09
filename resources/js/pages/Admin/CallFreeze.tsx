import React, { useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Snowflake, Shield, AlertTriangle, Server, Building2, ChevronDown } from 'lucide-react';
import axios from 'axios';
import AppLayout from '@/layouts/AppLayout';
import DestructiveActionDialog from '@/components/DestructiveActionDialog';

interface FreezeRecord {
    id: string;
    scope: 'tenant' | 'gateway';
    reason: string;
    activated_at: string;
    deactivated_at: string | null;
    active: boolean;
    tenant?: { id: string; name: string };
    trunk?: { id: string; name: string; sip_host: string };
    activated_by_user?: { name: string };
    deactivated_by_user?: { name: string } | null;
}

interface Tenant { id: string; name: string }
interface Trunk  { id: string; name: string; sip_host: string; tenant_id: string }

interface Props {
    active_freezes: FreezeRecord[];
    history: { data: FreezeRecord[]; current_page: number; last_page: number };
    tenants: Tenant[];
    trunks: Trunk[];
    requires_mfa: boolean;
    policy_alerts: { id: string; reason: 'destination' | 'concurrency' | 'spending'; organization: string; created_at: string }[];
}

// ── Activate freeze form ──────────────────────────────────────────────────────

const ActivateForm: React.FC<{ tenants: Tenant[]; trunks: Trunk[] }> = ({ tenants, trunks }) => {
    const { t } = useTranslation();
    const [scope, setScope] = useState<'tenant' | 'gateway'>('tenant');

    const tenantForm  = useForm({ tenant_id: '', reason: '' });
    const gatewayForm = useForm({ trunk_id: '',  reason: '' });
    const [confirming, setConfirming] = useState(false);
    const [applying, setApplying] = useState(false);
    const [failure, setFailure] = useState<string>();
    const target = scope === 'tenant'
        ? tenants.find(tenant => tenant.id === tenantForm.data.tenant_id)?.name
        : trunks.find(trunk => trunk.id === gatewayForm.data.trunk_id)?.name;
    const action = t(scope === 'tenant' ? 'call_freeze.freeze_tenant' : 'call_freeze.freeze_gateway');

    function review(event: React.FormEvent) {
        event.preventDefault();
        setFailure(undefined);
        setConfirming(true);
    }

    async function applyFreeze() {
        if (applying) return;
        setApplying(true);
        setFailure(undefined);
        try {
            const fields = scope === 'tenant' ? tenantForm.data : gatewayForm.data;
            await axios.post('/admin/call-freeze/' + scope, fields, { headers: { Accept: 'application/json' } });
            setConfirming(false);
            if (scope === 'tenant') tenantForm.reset();
            else gatewayForm.reset();
            router.reload({ only: ['active_freezes', 'history', 'policy_alerts'] });
        } catch (error) {
            const response = axios.isAxiosError<{ errors?: Record<string, string[]> }>(error) ? error.response : undefined;
            const validation = Object.values(response?.data?.errors ?? {})[0]?.[0];
            setFailure(validation ?? t('call_freeze.apply_failed'));
        } finally {
            setApplying(false);
        }
    }


    return (
        <div className="nx-card p-6 space-y-5">
            <div className="flex items-center gap-2">
                <Snowflake className="w-4 h-4" style={{ color: 'var(--nx-pink)' }} />
                <h2 className="text-sm font-semibold text-nx-primary">{t('call_freeze.activate')}</h2>
            </div>

            <div
                className="p-4 rounded-xl flex gap-3"
                style={{ background: 'rgba(255,45,120,0.08)', border: '1px solid rgba(255,45,120,0.2)' }}
            >
                <AlertTriangle className="w-4 h-4 shrink-0 mt-0.5" style={{ color: 'var(--nx-pink)' }} />
                <p className="text-xs" style={{ color: 'var(--nx-text-secondary)' }}>
                    {t('call_freeze.switch_check')}
                </p>
            </div>

            <div className="flex flex-wrap gap-2">
                {(['tenant', 'gateway'] as const).map(s => (
                    <button
                        key={s}
                        type="button"
                        onClick={() => setScope(s)}
                        aria-pressed={scope === s}
                        className="px-4 py-2 rounded-lg text-sm font-medium transition-all border"
                        style={{
                            background:  scope === s ? 'var(--nx-pink-muted)' : 'var(--nx-bg-elevated)',
                            color:       scope === s ? 'var(--nx-pink-text)' : 'var(--nx-text-secondary)',
                            borderColor: scope === s ? 'var(--nx-pink)' : 'var(--nx-border)',
                        }}
                    >
                        {s === 'tenant' ? (
                            <span className="flex items-center gap-1.5"><Building2 className="w-3.5 h-3.5" /> {t('call_freeze.tenant')}</span>
                        ) : (
                            <span className="flex items-center gap-1.5"><Server className="w-3.5 h-3.5" /> {t('call_freeze.gateway')}</span>
                        )}
                    </button>
                ))}
            </div>

            {scope === 'tenant' ? (
                <form
                    className="space-y-3"
                    onSubmit={review}
                >
                    <label className="grid gap-1.5 text-sm">
                        {t('call_freeze.tenant')}
                        <select
                            className="nx-input"
                            value={tenantForm.data.tenant_id}
                            onChange={e => tenantForm.setData('tenant_id', e.target.value)}
                            required
                        >
                            <option value="">{t('call_freeze.select_tenant')}</option>
                            {tenants.map(t => <option key={t.id} value={t.id}>{t.name}</option>)}
                        </select>
                        {tenantForm.errors.tenant_id && <p className="nx-error">{tenantForm.errors.tenant_id}</p>}
                    </label>
                    <label className="grid gap-1.5 text-sm">
                        {t('call_freeze.reason_required')}
                        <textarea
                            className="nx-input"
                            rows={2}
                            value={tenantForm.data.reason}
                            onChange={e => tenantForm.setData('reason', e.target.value)}
                            required
                            maxLength={500}
                        />
                        {tenantForm.errors.reason && <p className="nx-error">{tenantForm.errors.reason}</p>}
                    </label>
                    <button type="submit" disabled={applying} className="nx-btn-primary text-sm"
                        style={{ background: 'var(--nx-pink-action)', color: '#fff' }}>
                        {t('call_freeze.freeze_tenant')}
                    </button>
                </form>
            ) : (
                <form
                    className="space-y-3"
                    onSubmit={review}
                >
                    <label className="grid gap-1.5 text-sm">
                        {t('call_freeze.sip_gateway')}
                        <select
                            className="nx-input"
                            value={gatewayForm.data.trunk_id}
                            onChange={e => gatewayForm.setData('trunk_id', e.target.value)}
                            required
                        >
                            <option value="">{t('call_freeze.select_gateway')}</option>
                            {trunks.map(t => (
                                <option key={t.id} value={t.id}>{t.name} — {t.sip_host}</option>
                            ))}
                        </select>
                        {gatewayForm.errors.trunk_id && <p className="nx-error">{gatewayForm.errors.trunk_id}</p>}
                    </label>
                    <label className="grid gap-1.5 text-sm">
                        {t('call_freeze.reason_required')}
                        <textarea
                            className="nx-input"
                            rows={2}
                            value={gatewayForm.data.reason}
                            onChange={e => gatewayForm.setData('reason', e.target.value)}
                            required
                            maxLength={500}
                        />
                        {gatewayForm.errors.reason && <p className="nx-error">{gatewayForm.errors.reason}</p>}
                    </label>
                    <button type="submit" disabled={applying} className="nx-btn-primary text-sm"
                        style={{ background: 'var(--nx-pink-action)', color: '#fff' }}>
                        {t('call_freeze.freeze_gateway')}
                    </button>
                </form>
            )}
            {confirming && <DestructiveActionDialog title={action}
                body={t('call_freeze.review_target', { name: target ?? '—' })}
                cancelLabel={t('common.cancel')} confirmLabel={action} workingLabel={t('common.loading')}
                retryLabel={t('common.confirm')} working={applying} error={failure}
                onCancel={() => setConfirming(false)} onConfirm={() => void applyFreeze()} />}
        </div>
    );
};

// ── Deactivate freeze form ────────────────────────────────────────────────────

const DeactivateRow: React.FC<{ freeze: FreezeRecord; requiresMfa: boolean }> = ({ freeze, requiresMfa }) => {
    const { t, i18n } = useTranslation();
    const [open, setOpen] = useState(false);
    const { data, setData, post, processing, errors } = useForm({ code: '' });

    return (
        <div className="nx-card overflow-hidden">
            <div className="flex flex-wrap items-center gap-3 p-4">
                <Snowflake className="w-4 h-4 shrink-0" style={{ color: 'var(--nx-pink)' }} />
                <div className="flex-1 min-w-0">
                    <p className="text-sm font-medium text-nx-primary">
                        {freeze.scope === 'tenant'
                            ? t('call_freeze.tenant_name', { name: freeze.tenant?.name ?? '—' })
                            : t('call_freeze.gateway_name', { name: freeze.trunk?.name ?? '—' })}
                    </p>
                    <p className="text-xs text-nx-muted truncate">{freeze.reason}</p>
                </div>
                <div className="text-xs text-nx-muted shrink-0">
                    {new Date(freeze.activated_at).toLocaleString(i18n.language)}
                </div>
                <button
                    type="button"
                    onClick={() => setOpen(v => !v)}
                    className="nx-btn-ghost text-xs px-2 py-1 flex items-center gap-1"
                    style={{ color: 'var(--nx-green)' }}
                >
                    {t('call_freeze.lift')}
                    <ChevronDown className={`w-3 h-3 transition-transform ${open ? 'rotate-180' : ''}`} />
                </button>
            </div>

            {open && (
                <div className="border-t p-4 space-y-3" style={{ borderColor: 'var(--nx-border)' }}>
                    <p className="text-xs text-nx-secondary">
                        {t(requiresMfa ? 'call_freeze.confirm_mfa' : 'call_freeze.confirm')}
                    </p>
                    <form
                        className="flex flex-wrap gap-3 items-end"
                        onSubmit={e => {
                            e.preventDefault();
                            post(`/admin/call-freeze/${freeze.id}/deactivate`);
                        }}
                    >
                        {requiresMfa && (
                            <label className="grid gap-1.5 text-sm flex-1">
                                {t('call_freeze.mfa_code')}
                                <input
                                    type="text"
                                    inputMode="numeric"
                                    className="nx-input"
                                    dir="ltr"
                                    value={data.code}
                                    onChange={e => setData('code', e.target.value)}
                                    required
                                    pattern="[0-9]{6}"
                                    maxLength={6}
                                    autoComplete="one-time-code"
                                />
                                {errors.code && <p className="nx-error">{errors.code}</p>}
                            </label>
                        )}
                        <button
                            type="submit"
                            disabled={processing}
                            className="nx-btn-primary text-sm"
                            style={{ background: 'var(--nx-green)', color: '#000' }}
                        >
                            {t('call_freeze.lift')}
                        </button>
                    </form>
                </div>
            )}
        </div>
    );
};

// ── Main Page ─────────────────────────────────────────────────────────────────

export default function CallFreezePage({ active_freezes, history, tenants, trunks, requires_mfa, policy_alerts }: Props) {
    const { t, i18n } = useTranslation();
    return (
        <AppLayout title={t('call_freeze.title')}>
            <Head title={t('call_freeze.title')} />

            <div className="nx-page-header">
                <h1 className="nx-page-title flex items-center gap-2">
                    <Shield className="w-5 h-5" style={{ color: 'var(--nx-pink)' }} />
                    {t('call_freeze.title')}
                </h1>
                <p className="nx-page-subtitle">
                    {t('call_freeze.subtitle')}
                </p>
            </div>

            <div className="p-4 sm:p-6 space-y-6 nx-animate-in">

                {/* Active freezes */}
                {active_freezes.length > 0 && (
                    <div className="space-y-3">
                        <h2 className="text-sm font-semibold flex items-center gap-2" style={{ color: 'var(--nx-pink)' }}>
                            <Snowflake className="w-4 h-4" />
                            {t('call_freeze.active_count', { count: active_freezes.length })}
                        </h2>
                        {active_freezes.map(f => (
                            <DeactivateRow key={f.id} freeze={f} requiresMfa={requires_mfa} />
                        ))}
                    </div>
                )}

                {active_freezes.length === 0 && (
                    <div className="nx-card p-5 flex items-center gap-3" style={{ borderColor: 'var(--nx-green)', borderLeftWidth: '3px' }}>
                        <Shield className="w-4 h-4" style={{ color: 'var(--nx-green)' }} />
                        <p className="text-sm text-nx-secondary">{t('call_freeze.empty')}</p>
                    </div>
                )}

                {/* Activate form */}
                <section className="nx-card space-y-3 p-6" aria-labelledby="outbound-policy-alerts">
                    <h2 id="outbound-policy-alerts" className="text-sm font-semibold text-nx-primary">{t('call_freeze.policy_alerts')}</h2>
                    {policy_alerts.length === 0 ? (
                        <p className="text-sm text-nx-secondary">{t('call_freeze.policy_alerts_empty')}</p>
                    ) : (
                        <ul className="divide-y divide-white/5">
                            {policy_alerts.map(alert => (
                                <li key={alert.id} className="flex flex-wrap items-baseline justify-between gap-2 py-2 text-sm">
                                    <span>{t('call_freeze.policy_denial_' + alert.reason)} · {alert.organization}</span>
                                    <time dateTime={alert.created_at} className="text-nx-secondary">
                                        {new Date(alert.created_at).toLocaleString(i18n.language)}
                                    </time>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
                <ActivateForm tenants={tenants} trunks={trunks} />

                {/* History */}
                {history.data.length > 0 && (
                    <div className="nx-card overflow-hidden">
                        <div className="px-5 py-4 border-b" style={{ borderColor: 'var(--nx-border)' }}>
                            <h2 className="text-sm font-semibold text-nx-primary">{t('call_freeze.history')}</h2>
                        </div>
                        <table className="nx-table">
                            <thead>
                                <tr>
                                    <th>{t('call_freeze.scope')}</th>
                                    <th>{t('call_freeze.reason')}</th>
                                    <th>{t('call_freeze.activated_by')}</th>
                                    <th>{t('call_freeze.activated_at')}</th>
                                    <th>{t('call_freeze.status')}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {history.data.map(f => (
                                    <tr key={f.id}>
                                        <td className="text-sm">
                                            {f.scope === 'tenant'
                                                ? t('call_freeze.tenant_name', { name: f.tenant?.name ?? '—' })
                                                : t('call_freeze.gateway_name', { name: f.trunk?.name ?? '—' })}
                                        </td>
                                        <td className="text-xs text-nx-muted max-w-xs truncate">{f.reason}</td>
                                        <td className="text-xs">{f.activated_by_user?.name ?? '—'}</td>
                                        <td className="text-xs">{new Date(f.activated_at).toLocaleString(i18n.language)}</td>
                                        <td>
                                            <span className={`nx-badge ${f.active ? 'nx-badge-red' : 'nx-badge-green'} text-xs`}>
                                                {t(f.active ? 'call_freeze.active' : 'call_freeze.lifted')}
                                            </span>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
