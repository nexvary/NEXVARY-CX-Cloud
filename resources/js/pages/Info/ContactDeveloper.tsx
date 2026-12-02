import { Head, Link } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';

export default function ContactDeveloper({ email }: { email: string | null }) {
    const { t, i18n } = useTranslation();
    const arabic = i18n.resolvedLanguage === 'ar';
    const title = t('nav.contact_developer');

    return (
        <AppLayout title={title}>
            <Head title={title} />
            <div className="nx-page-header">
                <h1 className="nx-page-title">{title}</h1>
            </div>
            <div className="p-4 sm:p-6">
                <div className="nx-card flex flex-wrap items-center gap-3 p-4">
                    <a className="nx-btn-ghost" href="https://nexvary.com" target="_blank" rel="noopener noreferrer">
                        {arabic ? 'موقع NEXVARY الرسمي' : 'Official NEXVARY website'}
                    </a>
                    {email ? (
                        <a className="nx-btn-ghost max-w-full break-all" href={`mailto:${encodeURIComponent(email).replace('%40', '@')}`} dir="ltr">{email}</a>
                    ) : (
                        <p className="text-sm text-nx-secondary">
                            {arabic ? 'لم يُضبط بريد دعم لهذا التثبيت.' : 'Support email has not been configured for this installation.'}
                        </p>
                    )}
                    <Link className="nx-btn-ghost" href="/info/developer">
                        {arabic ? 'الرجوع إلى صفحة المطور' : 'Back to About Developer'}
                    </Link>
                </div>
            </div>
        </AppLayout>
    );
}
