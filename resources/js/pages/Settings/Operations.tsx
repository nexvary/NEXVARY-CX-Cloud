import { Head, Link } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { ProductIcon } from '@/components/icons/ProductIcon';
import { connectDiagnostics } from '@/components/design/diagnostics-client';
import { SecurityDiagnostics, type DiagnosticsAdapter } from '@/components/design/SecurityDiagnostics';
import { UpdateCenter, type UpdateReport, type UpdateSource } from '@/components/design/UpdateCenter';
import AppLayout from '@/layouts/AppLayout';

const releases: UpdateSource = {
    mode: 'service',
    async check(channel, signal) {
        const response = await fetch('/settings/operations/releases?' + new URLSearchParams({ channel }), {
            credentials: 'same-origin', mode: 'same-origin', redirect: 'error', cache: 'no-store',
            headers: { Accept: 'application/json' }, signal,
        });
        if (!response.ok || !response.headers.get('content-type')?.startsWith('application/json')) {
            throw new Error('Release index unavailable');
        }
        const report = await response.json() as UpdateReport;
        if (report.channel !== channel) throw new Error('Unexpected release channel');
        return report;
    },
};

export default function Operations({ update, audit }: {
    update: UpdateReport;
    audit: { id: string; at: string; preset: string | null }[];
}) {
    const { i18n } = useTranslation();
    const ar = i18n.resolvedLanguage === 'ar';
    const locale = ar ? 'ar' : 'en';
    const title = ar ? 'التشخيص والتحديثات' : 'Diagnostics and updates';
    const [adapters, setAdapters] = useState<DiagnosticsAdapter[]>();
    const [failure, setFailure] = useState(false);

    useEffect(() => {
        const controller = new AbortController();
        void connectDiagnostics('/settings/operations/diagnostics', { organization: 'platform', workspace: 'cx-cloud' },
            () => document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content ?? '',
            controller.signal,
        ).then(value => {
            if (!controller.signal.aborted) setAdapters(value);
        }).catch(() => { if (!controller.signal.aborted) setFailure(true); });
        return () => controller.abort();
    }, []);

    return (
        <AppLayout title={title}>
            <Head title={title} />
            <header className="nx-page-header"><h1 className="nx-page-title">{title}</h1></header>
            <div className="nx-design-operations space-y-6 p-4 sm:p-6">
                <section aria-label={ar ? 'تشخيص الخادم' : 'Server diagnostics'} className="space-y-3">
                    <h2 className="flex items-center gap-2 font-semibold"><ProductIcon name="terminal" size={20} />{ar ? 'تشخيص الخادم' : 'Server diagnostics'}</h2>
                    <div className="flex flex-wrap gap-2">
                        <Link className="nx-btn-secondary" href="/settings/server"><ProductIcon name="server" size={16} />{ar ? 'حالة الخادم' : 'Server health'}</Link>
                        <Link className="nx-btn-secondary" href="/settings/backup"><ProductIcon name="backup" size={16} />{ar ? 'النسخ الاحتياطي' : 'Backup'}</Link>
                    </div>
                    {failure ? <p role="alert">{ar ? 'خدمة التشخيص غير متاحة.' : 'Diagnostics service unavailable.'}</p>
                        : adapters ? <SecurityDiagnostics locale={locale} adapters={adapters} connectedOnly />
                        : <p role="status">{ar ? 'جارٍ الاتصال بخدمة التشخيص…' : 'Connecting to diagnostics…'}</p>}
                    {audit.length > 0 && <details className="nx-card p-4">
                        <summary>{ar ? 'عمليات التشخيص السابقة' : 'Previous diagnostic runs'}</summary>
                        <ul className="nx-security-records mt-2">{audit.map(item => <li key={item.id}><bdi>{item.preset}</bdi><bdi>{item.at}</bdi></li>)}</ul>
                    </details>}
                </section>
                <section aria-label={ar ? 'التحديثات' : 'Updates'} className="space-y-3">
                    <p className="text-nx-secondary">
                        {ar ? 'يمكن التحقق من الإصدارات وتنزيل حزمها. يتطلب التثبيت والتراجع خدمة تحديث موثوقة للتحقق من التوقيع وتشغيل المثبت المعتمد.'
                            : 'Check releases and download packages here. Installation and rollback require a trusted updater to validate signatures and run the approved installer.'}
                    </p>
                    <UpdateCenter locale={locale} initial={update} source={releases} />
                </section>
            </div>
        </AppLayout>
    );
}
