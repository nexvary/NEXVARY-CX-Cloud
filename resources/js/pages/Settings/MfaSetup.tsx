import React, { useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Shield, QrCode, KeyRound, Eye, EyeOff, CheckCircle2 } from 'lucide-react';
import AppLayout from '@/layouts/AppLayout';

interface Props {
    qr_data_uri: string | null;
    secret: string | null;
    enrolled: boolean;
    replacing: boolean;
    can_replace: boolean;
    can_disable: boolean;
}

export default function MfaSetup({ qr_data_uri, secret, enrolled, replacing, can_replace, can_disable }: Props) {
    const { t, i18n } = useTranslation();
    const ar = i18n.resolvedLanguage === 'ar';
    const [showSecret, setShowSecret] = useState(false);
    const { data, setData, post, processing, errors } = useForm({ code: '' });

    const handleEnable = (e: React.FormEvent) => {
        e.preventDefault();
        post('/settings/mfa/enroll');
    };

    const devices = useForm({});
    const disableForm = useForm({ password: '', code: '' });
    const handleDisable = (e: React.FormEvent) => {
        e.preventDefault();
        disableForm.post('/settings/mfa/disable');
    };

    return (
        <AppLayout title={t('mfa_settings.title')}>
            <Head title={t('mfa_settings.title')} />

            <div className="nx-page-header">
                <h1 className="nx-page-title flex items-center gap-2">
                    <Shield className="w-5 h-5" style={{ color: 'var(--nx-green)' }} />
                    {t('mfa_settings.title')}
                </h1>
                <p className="nx-page-subtitle">{t('mfa_settings.subtitle')}</p>
            </div>

            <div className="p-6 max-w-xl space-y-6 nx-animate-in">

                {enrolled && !replacing ? (
                    /* ── MFA already enabled ─────────────────────────────── */
                    <>
                        <div
                            className="nx-card p-5 flex items-center gap-4"
                            style={{ borderColor: 'var(--nx-green)', borderLeftWidth: '3px' }}
                        >
                            <CheckCircle2 className="w-6 h-6 shrink-0" style={{ color: 'var(--nx-green)' }} />
                            <div>
                                <p className="text-sm font-semibold text-nx-primary">{t('mfa_settings.enabled')}</p>
                                <p className="text-xs text-nx-muted">{t('mfa_settings.enabled_help')}</p>
                            </div>
                        </div>

                        <div className="nx-card p-6 space-y-4">
                            <h2 className="text-sm font-semibold text-nx-primary">{t('mfa_settings.recovery')}</h2>
                            <p className="text-sm text-nx-secondary">
                                {t('mfa_settings.recovery_help')}
                            </p>
                            <a
                                href="/settings/mfa/recovery"
                                className="nx-btn-ghost inline-flex items-center gap-2 text-sm"
                            >
                                <KeyRound className="w-4 h-4" />
                                {t('mfa_settings.view_codes')}
                            </a>
                            {can_replace && (
                                <Link href="/settings/mfa/enroll?replace=1" className="nx-btn-ghost inline-flex items-center">
                                    {t('mfa_replacement.action')}
                                </Link>
                            )}
                        </div>

                        <div className="nx-card p-6 space-y-3">
                            <p className="text-sm">{ar ? 'اطلب رمز المصادقة من جديد على كل المتصفحات التي تذكّرتها.' : 'Require an authenticator code again on all remembered browsers.'}</p>
                            <button type="button" className="nx-btn-secondary" disabled={devices.processing}
                                onClick={() => devices.post('/settings/mfa/forget-devices', { preserveScroll: true })}>
                                {ar ? 'إلغاء تذكّر جميع الأجهزة' : 'Forget all devices'}
                            </button>
                            {devices.recentlySuccessful && <p role="status">{ar ? 'أُلغِي تذكّر الأجهزة.' : 'All devices forgotten.'}</p>}
                        </div>

                        {can_disable ? <div className="nx-card p-6 space-y-4">
                            <h2 className="text-sm font-semibold" style={{ color: 'var(--nx-error)' }}>{t('mfa_settings.disable')}</h2>
                            <p className="text-sm text-nx-secondary">
                                {t('mfa_settings.disable_help')}
                            </p>
                            <form onSubmit={handleDisable} className="space-y-3">
                                <label className="grid gap-1.5 text-sm">
                                    {t('mfa_settings.password')}
                                    <input
                                        type="password"
                                        className="nx-input"
                                        dir="ltr"
                                        value={disableForm.data.password}
                                        onChange={e => disableForm.setData('password', e.target.value)}
                                        required
                                        autoComplete="current-password"
                                    />
                                    {disableForm.errors.password && (
                                        <p className="nx-notice nx-notice-error">{disableForm.errors.password}</p>
                                    )}
                                </label>
                                <label className="grid gap-1.5 text-sm">
                                    {t('mfa_settings.code')}
                                    <input
                                        type="text"
                                        inputMode="numeric"
                                        className="nx-input"
                                        dir="ltr"
                                        value={disableForm.data.code}
                                        onChange={e => disableForm.setData('code', e.target.value)}
                                        required
                                        pattern="[0-9]{6}"
                                        maxLength={6}
                                        autoComplete="one-time-code"
                                    />
                                    {disableForm.errors.code && (
                                        <p className="nx-notice nx-notice-error">{disableForm.errors.code}</p>
                                    )}
                                </label>
                                <button
                                    type="submit"
                                    disabled={disableForm.processing}
                                    className="nx-btn-ghost text-sm"
                                    style={{ color: 'var(--nx-error)', borderColor: 'var(--nx-error)' }}
                                >
                                    {t('mfa_settings.disable')}
                                </button>
                            </form>
                        </div> : <p className="nx-card p-4 text-sm text-nx-secondary">{ar
                            ? 'المصادقة الثنائية إلزامية لحسابات إدارة المنصة. استخدم رمز الاسترداد لاستبدال تطبيق المصادقة عند الحاجة.'
                            : 'Two-factor authentication is required for platform administrators. Use a recovery code to replace your authenticator if needed.'}</p>}
                    </>
                ) : (
                    /* ── Enrollment flow ────────────────────────────────── */
                    <>
                        {replacing && <p className="nx-card p-4">{t('mfa_replacement.help')}</p>}
                        <div className="nx-card p-6 space-y-5">
                            <div className="flex items-center gap-2 mb-1">
                                <QrCode className="w-4 h-4" style={{ color: 'var(--nx-blue)' }} />
                                <h2 className="text-sm font-semibold text-nx-primary">{t('mfa_settings.scan')}</h2>
                            </div>
                            <p className="text-sm text-nx-secondary">
                                {t('mfa_settings.scan_help')}
                            </p>

                            {qr_data_uri && (
                                <div className="flex justify-center p-4 rounded-xl bg-white">
                                    <img src={qr_data_uri} alt={t('mfa_replacement.qr_alt')} className="w-48 h-48" />
                                </div>
                            )}

                            <div>
                                <p className="text-xs text-nx-muted mb-1">{t('mfa_settings.manual_key')}</p>
                                <div
                                    className="flex items-center gap-2 p-3 rounded-xl font-mono text-sm"
                                    style={{ background: 'var(--nx-bg-elevated)' }}
                                >
                                    <span dir="ltr" className={showSecret ? '' : 'blur-sm select-none'}>
                                        {secret}
                                    </span>
                                    <button
                                        type="button"
                                        aria-label={t(showSecret ? 'mfa_settings.hide_key' : 'mfa_settings.show_key')}
                                        onClick={() => setShowSecret(v => !v)}
                                        className="ms-auto"
                                    >
                                        {showSecret
                                            ? <EyeOff className="w-4 h-4 text-nx-muted" />
                                            : <Eye className="w-4 h-4 text-nx-muted" />}
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div className="nx-card p-6 space-y-4">
                            <h2 className="text-sm font-semibold text-nx-primary">{t('mfa_settings.confirm')}</h2>
                            <p className="text-sm text-nx-secondary">
                                {t('mfa_settings.confirm_help')}
                            </p>
                            <form onSubmit={handleEnable} className="space-y-3">
                                <label className="grid gap-1.5 text-sm">
                                    {t('mfa_settings.code')}
                                    <input
                                        type="text"
                                        inputMode="numeric"
                                        className="nx-input text-center tracking-widest text-lg"
                                        dir="ltr"
                                        value={data.code}
                                        onChange={e => setData('code', e.target.value)}
                                        required
                                        pattern="[0-9]{6}"
                                        maxLength={6}
                                        autoComplete="one-time-code"
                                        autoFocus
                                    />
                                    {errors.code && (
                                        <p role="alert" className="nx-notice nx-notice-error">{errors.code}</p>
                                    )}
                                </label>
                                <button type="submit" disabled={processing} className="nx-btn-primary w-full">
                                    {replacing ? t('mfa_replacement.action') : t('mfa_settings.activate')}
                                </button>
                            </form>
                        </div>
                    </>
                )}
            </div>
        </AppLayout>
    );
}
