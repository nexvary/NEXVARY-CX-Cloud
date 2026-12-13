import { Head, Link, router, useForm } from '@inertiajs/react';
import axios from 'axios';
import { useRef } from 'react';
import { useTranslation } from 'react-i18next';
import { AccountSecurity, type RoleDefinition, type SecurityRecord } from '@/components/design/AccountSecurity';
import { ProductIcon } from '@/components/icons/ProductIcon';
import AppLayout from '@/layouts/AppLayout';

export default function Profile({ identity, avatarUrl, sessions, roles, mfaEnabled, sessionPolicy }: {
    identity: { name: string; email: string | null; ownerLogin?: string | null; locale: string; timezone: string | null };
    avatarUrl: string | null;
    sessions: SecurityRecord[];
    roles: RoleDefinition[];
    mfaEnabled: boolean;
    sessionPolicy: { minutes: number; options: number[] } | null;
}) {
    const { i18n, t } = useTranslation();
    const ar = i18n.resolvedLanguage === 'ar';
    const title = t('nav.profile');
    const profile = useForm({
        name: identity.name,
        locale: identity.locale,
        timezone: identity.timezone ?? 'UTC',
    });
    const password = useForm({ current_password: '', password: '', password_confirmation: '', code: '' });
    const idle = useForm({ minutes: sessionPolicy?.minutes ?? 0, password: '', code: '' });
    const avatar = useForm<{ avatar: File | null }>({ avatar: null });
    const avatarInput = useRef<HTMLInputElement>(null);
    const timeZones = [...new Set([identity.timezone ?? 'UTC', 'UTC', 'Africa/Cairo',
        ...(Intl.supportedValuesOf?.('timeZone') ?? [])])];


    async function revoke(id: string) {
        await axios.delete('/profile/sessions/' + encodeURIComponent(id));
        router.reload({ only: ['sessions'] });
    }

    return (
        <AppLayout title={title}>
            <Head title={title} />
            <header className="nx-page-header"><h1 className="nx-page-title">{title}</h1></header>
            <div className="nx-design-operations space-y-5 p-4 sm:p-6">
                <section className="nx-card space-y-3 p-5">
                    <h2 className="flex items-center gap-2 font-semibold">
                        {avatarUrl ? <img src={avatarUrl} alt="" className="size-12 rounded-full object-cover" /> : <ProductIcon name="user" size={24} />}
                        <bdi>{identity.name}</bdi>
                    </h2>
                    <p dir="ltr" className="break-all text-start text-nx-secondary">{identity.ownerLogin ?? identity.email}</p>
                    <div className="flex flex-wrap items-center gap-3">
                        <span>{ar ? 'المصادقة الثنائية' : 'Two-factor authentication'} · {mfaEnabled ? (ar ? 'مفعّلة' : 'Enabled') : (ar ? 'غير مفعّلة' : 'Disabled')}</span>
                        <Link href="/settings/mfa/enroll" className="nx-btn-secondary">
                            <ProductIcon name="mfa" size={16} />{ar ? 'إدارة المصادقة الثنائية' : 'Manage two-factor authentication'}
                        </Link>
                    </div>
                </section>
                <form className="nx-card grid gap-4 p-5" onSubmit={event => { event.preventDefault(); profile.patch('/profile'); }}>
                    <h2 className="font-semibold">{ar ? 'بيانات الحساب' : 'Account details'}</h2>
                    <label className="grid gap-1">
                        {ar ? 'اسم العرض' : 'Display name'}
                        <input className="nx-input" value={profile.data.name} onChange={event => profile.setData('name', event.target.value)} required maxLength={255} />
                        {profile.errors.name && <span className="nx-error" role="alert">{profile.errors.name}</span>}
                    </label>
                    <label className="grid gap-1">
                        {ar ? 'اللغة' : 'Language'}
                        <select className="nx-input" value={profile.data.locale} onChange={event => profile.setData('locale', event.target.value)}>
                            <option value="ar" lang="ar">العربية</option>
                            <option value="en" lang="en">English</option>
                        </select>
                    </label>
                    <label className="grid gap-1">
                        {ar ? 'المنطقة الزمنية' : 'Time zone'}
                        <select className="nx-input" dir="ltr" value={profile.data.timezone} onChange={event => profile.setData('timezone', event.target.value)}>
                            {timeZones.map(zone => <option key={zone} value={zone}>{zone}</option>)}
                        </select>
                        {profile.errors.timezone && <span className="nx-error" role="alert">{profile.errors.timezone}</span>}
                    </label>
                    <button type="submit" className="nx-btn-primary justify-self-start" disabled={profile.processing}>{t('common.save')}</button>
                </form>
                <form className="nx-card grid gap-4 p-5" onSubmit={event => {
                    event.preventDefault();
                    avatar.post('/profile/avatar', { onSuccess: () => {
                        avatar.reset();
                        if (avatarInput.current) avatarInput.current.value = '';
                    } });
                }}>
                    <h2 className="font-semibold">{ar ? 'الصورة الشخصية' : 'Profile picture'}</h2>
                    <label className="grid gap-1">
                        {ar ? 'اختر ملف PNG حتى 1 ميغابايت و512 × 512 بكسل' : 'Choose a PNG up to 1 MB and 512 × 512 pixels'}
                        <input ref={avatarInput} className="nx-input" type="file" accept="image/png" required
                            onChange={event => avatar.setData('avatar', event.target.files?.[0] ?? null)} />
                        {avatar.errors.avatar && <span className="nx-error" role="alert">{avatar.errors.avatar}</span>}
                    </label>
                    <button type="submit" className="nx-btn-primary justify-self-start" disabled={avatar.processing}>{ar ? 'رفع الصورة' : 'Upload picture'}</button>
                </form>
                <form className="nx-card grid gap-4 p-5" onSubmit={event => {
                    event.preventDefault();
                    password.patch('/profile/password', { onFinish: () => password.reset() });
                }}>
                    <h2 className="font-semibold">{ar ? 'تغيير كلمة المرور' : 'Change password'}</h2>
                    <p className="text-sm text-nx-secondary">{ar ? 'بعد الحفظ، سجّل الدخول بكلمة المرور الجديدة.' : 'After saving, sign in with your new password.'}</p>
                    {([
                        ['current_password', ar ? 'كلمة المرور الحالية' : 'Current password', 'current-password'],
                        ['password', ar ? 'كلمة المرور الجديدة' : 'New password', 'new-password'],
                        ['password_confirmation', ar ? 'تأكيد كلمة المرور الجديدة' : 'Confirm new password', 'new-password'],
                    ] as const).map(([field, label, autocomplete]) => <label className="grid gap-1" key={field}>
                        {label}
                        <input className="nx-input" dir="ltr" type="password" autoComplete={autocomplete} required
                            value={password.data[field]} onChange={event => password.setData(field, event.target.value)} />
                        {password.errors[field] && <span className="nx-error" role="alert">{password.errors[field]}</span>}
                    </label>)}
                    {mfaEnabled && <label className="grid gap-1">
                        {ar ? 'رمز التطبيق أو رمز استرداد' : 'Authenticator or recovery code'}
                        <input className="nx-input" dir="ltr" inputMode="text" autoComplete="one-time-code" required
                            value={password.data.code} onChange={event => password.setData('code', event.target.value)} />
                        {password.errors.code && <span className="nx-error" role="alert">{password.errors.code}</span>}
                    </label>}
                    <button type="submit" className="nx-btn-primary justify-self-start" disabled={password.processing}>{ar ? 'تغيير كلمة المرور' : 'Change password'}</button>
                </form>
                {sessionPolicy && <form className="nx-card grid gap-3 p-5" onSubmit={event => {
                    event.preventDefault();
                    idle.patch('/profile/session-policy', { preserveScroll: true, onFinish: () => idle.reset('password', 'code') });
                }}>
                    <h2 className="font-semibold">{ar ? 'انتهاء جلسات إدارة المنصة' : 'Platform administrator session expiry'}</h2>
                    <label>{ar ? 'مهلة الخمول بالدقائق' : 'Idle timeout in minutes'}
                        <select className="nx-input block" value={idle.data.minutes} onChange={event => idle.setData('minutes', Number(event.target.value))}>
                            {sessionPolicy.options.map(minutes => <option key={minutes} value={minutes}>{minutes}</option>)}
                        </select>
                    </label>
                    {idle.errors.minutes && <p role="alert">{idle.errors.minutes}</p>}
                    <label>{ar ? 'كلمة المرور الحالية' : 'Current password'}
                        <input className="nx-input block" type="password" autoComplete="current-password" required
                            value={idle.data.password} onChange={event => idle.setData('password', event.target.value)} />
                    </label>
                    {idle.errors.password && <p role="alert">{idle.errors.password}</p>}
                    <label>{ar ? 'رمز التطبيق أو رمز استرداد' : 'Authenticator or recovery code'}
                        <input className="nx-input block" inputMode="text" autoComplete="one-time-code" required
                            value={idle.data.code} onChange={event => idle.setData('code', event.target.value)} />
                    </label>
                    {idle.errors.code && <p role="alert">{idle.errors.code}</p>}
                    <button className="nx-btn-primary justify-self-start" type="submit" disabled={idle.processing}>
                        {ar ? 'احفظ مهلة الجلسة' : 'Save session timeout'}
                    </button>
                </form>}
                <AccountSecurity locale={ar ? 'ar' : 'en'} records={sessions} roles={roles} revoke={revoke} />
            </div>
        </AppLayout>
    );
}
