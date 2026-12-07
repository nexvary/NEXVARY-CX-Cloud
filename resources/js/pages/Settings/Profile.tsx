import { Head, Link, router } from '@inertiajs/react';
import axios from 'axios';
import { useTranslation } from 'react-i18next';
import { AccountSecurity, type RoleDefinition, type SecurityRecord } from '@/components/design/AccountSecurity';
import { ProductIcon } from '@/components/icons/ProductIcon';
import AppLayout from '@/layouts/AppLayout';

export default function Profile({ identity, sessions, roles, mfaEnabled }: {
    identity: { name: string; email: string; locale: string };
    sessions: SecurityRecord[];
    roles: RoleDefinition[];
    mfaEnabled: boolean;
}) {
    const { i18n, t } = useTranslation();
    const ar = i18n.resolvedLanguage === 'ar';
    const title = t('nav.profile');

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
                    <h2 className="font-semibold"><ProductIcon name="user" size={24} /><bdi>{identity.name}</bdi></h2>
                    <p dir="ltr" className="break-all text-start text-nx-secondary">{identity.email}</p>
                    <div className="flex flex-wrap items-center gap-3">
                        <span>{ar ? 'المصادقة الثنائية' : 'Two-factor authentication'} · {mfaEnabled ? (ar ? 'مفعّلة' : 'Enabled') : (ar ? 'غير مفعّلة' : 'Disabled')}</span>
                        <Link href="/settings/mfa/enroll" className="nx-btn-secondary">
                            <ProductIcon name="mfa" size={16} />{ar ? 'إدارة المصادقة الثنائية' : 'Manage two-factor authentication'}
                        </Link>
                    </div>
                </section>
                <AccountSecurity locale={ar ? 'ar' : 'en'} records={sessions} roles={roles} revoke={revoke} />
            </div>
        </AppLayout>
    );
}
