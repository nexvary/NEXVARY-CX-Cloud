import { Head, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';

export default function Mfa({ canTrustEngineering = false, canRememberDevice = false }: { canTrustEngineering?: boolean; canRememberDevice?: boolean }) {
    const { t, i18n } = useTranslation();
    const form = useForm({ code: '', trust_engineering: false, remember_device: false });

    return <main className="nx-setup-shell">
        <Head title={t('auth.mfa_code')} />
        <form className="nx-card nx-setup-card mx-auto grid max-w-md gap-4 p-5 sm:p-8" onSubmit={event => {
            event.preventDefault();
            form.post('/mfa');
        }}>
            <h1 className="text-2xl font-semibold">{t('auth.mfa_code')}</h1>
            <label className="grid gap-1.5 text-sm">
                {t('auth.mfa_code')}
                <input className="nx-input" dir="ltr" name="code" autoComplete="one-time-code"
                    required value={form.data.code} onChange={event => form.setData('code', event.target.value)}
                    placeholder={t('mfa_settings.challenge_example')} />
                <span className="text-xs" style={{ color: 'var(--nx-text-muted)' }}>
                    {t('mfa_settings.challenge_help')}
                </span>
            </label>
            {canRememberDevice && <div className="grid gap-1">
                <label className="flex items-center gap-2 text-sm">
                    <input type="checkbox" name="remember_device" checked={form.data.remember_device}
                        onChange={event => form.setData('remember_device', event.target.checked)} />
                    {i18n.resolvedLanguage === 'ar' ? 'تذكّر هذا الجهاز لمدة 30 يومًا' : 'Remember this device for 30 days'}
                </label>
                <p className="text-xs text-nx-muted">{i18n.resolvedLanguage === 'ar'
                    ? 'استخدمه على جهازك الشخصي فقط. يتطلب رمز تطبيق المصادقة وستظل كلمة المرور مطلوبة.'
                    : 'Use only on a private device with an authenticator code. Your password is still required.'}</p>
            </div>}
            {canTrustEngineering && <label className="flex items-center gap-2 text-sm">
                <input type="checkbox" checked={form.data.trust_engineering}
                    onChange={event => form.setData('trust_engineering', event.target.checked)} />
                {i18n.language === 'ar' ? 'ثق بهذا المتصفح المحلي لمدة 10 دقائق بعد التحقق' : 'Trust this local browser for 10 minutes after verification'}
            </label>}
            {form.errors.code && <p role="alert" className="nx-notice nx-notice-error">{form.errors.code}</p>}
            <button className="nx-btn-primary" disabled={form.processing}>{t('auth.login_button')}</button>
        </form>
    </main>;
}
