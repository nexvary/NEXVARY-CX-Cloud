import { Head, Link } from '@inertiajs/react';
import { useEffect, useMemo, useState, type FormEvent } from 'react';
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

const operationsEndpoint = '/settings/operations/managed';
const operationLabels: Record<string, [string, string]> = {
    'reload-nginx': ['Reload Nginx', 'إعادة تحميل Nginx'],
    'restart-cx': ['Restart CX web service', 'إعادة تشغيل خدمة الويب في CX'],
    'renew-certificate': ['Renew the configured certificate', 'تجديد الشهادة المعتمدة'],
    backup: ['Create encrypted backup', 'إنشاء نسخة احتياطية مشفّرة'],
    'restore-backup': ['Restore into a separate database', 'الاستعادة إلى قاعدة بيانات مستقلة'],
    'prepare-update': ['Download and verify a signed release', 'تنزيل إصدار موقّع والتحقق منه'],
    update: ['Apply the prepared signed update', 'تطبيق التحديث الموقّع المجهز'],
    rollback: ['Roll back application code', 'الرجوع إلى إصدار التطبيق السابق'],
    recover: ['Recover an interrupted update', 'استرداد تحديث منقطع'],
};

function ManagedOperations({ actions, arabic, candidates, native }: { native: boolean; actions: string[]; arabic: boolean; candidates: readonly string[] }) {
    const [action, select] = useState('');
    const [selectedRelease, setSelectedRelease] = useState('');
    const [busy, setBusy] = useState(false);
    const [feedback, setFeedback] = useState('');
    const [status, setStatus] = useState<{ services: Record<string, boolean>; prepared?: string | null; operation: { action: string; state: string; artifact?: string; phase?: string } | null }>();
    const phases: Record<string, string> = arabic
        ? { downloading: 'تنزيل', verifying: 'تحقق', installing: 'تثبيت' }
        : { downloading: 'Downloading', verifying: 'Verifying', installing: 'Installing' };
    const label = (key: string) => operationLabels[key]?.[arabic ? 1 : 0] ?? key;
    const states: Record<string, string> = arabic
        ? { running: 'قيد التنفيذ', completed: 'اكتملت', failed: 'أخفقت', interrupted: 'انقطعت' }
        : { running: 'Running', completed: 'Completed', failed: 'Failed', interrupted: 'Interrupted' };

    useEffect(() => {
        const controller = new AbortController();
        const refresh = async () => {
            try {
                const reply = await fetch(operationsEndpoint, { headers: { Accept: 'application/json' }, signal: controller.signal });
                if (reply.ok) setStatus(await reply.json());
            } catch {
                // During maintenance the web service may be temporarily unavailable.
            }
        };
        void refresh();
        const timer = window.setInterval(() => void refresh(), 5000);
        return () => { controller.abort(); window.clearInterval(timer); };
    }, []);

    async function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const form = event.currentTarget;
        const inputs = new FormData(form);
        form.reset();
        setBusy(true);
        setFeedback('');
        try {
            const reply = await fetch(operationsEndpoint, {
                method: 'POST', credentials: 'same-origin', headers: {
                    Accept: 'application/json', 'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content ?? '',
                },
                body: JSON.stringify({ action, ...(action === 'prepare-update' ? { tag: inputs.get('tag') } : native && action === 'update' ? { tag: selectedRelease } : {}), password: inputs.get('password'), code: inputs.get('code') }),
            });
            if (!reply.ok) {
                const messages: Record<number, [string, string]> = {
                    419: ['Session expired. Reload and sign in again.', 'انتهت الجلسة. أعد تحميل الصفحة وسجّل الدخول مجددًا.'],
                    422: ['Validation failed. Check the release, password and verification code.', 'تعذر التحقق. راجع الإصدار وكلمة المرور ورمز التحقق.'],
                    409: ['Runner rejected the request. Check the current operation.', 'رفض المشغّل الطلب. راجع العملية الحالية.'],
                    503: ['Runner unavailable. Check service status before trying again.', 'المشغّل غير متاح. راجع حالة الخدمة قبل المحاولة مجددًا.'],
                };
                const message = messages[reply.status];
                if (!message) throw new Error('Operation rejected');
                setFeedback(reply.status + ' · ' + message[arabic ? 1 : 0]);
                return;
            }
            select('');
            setFeedback(arabic ? 'قُبل طلب العملية.' : 'Operation accepted.');
        } catch {
            setFeedback(arabic ? 'تعذر قبول الطلب. تحقّق من المصادقة وحالة المشغل.' : 'Request rejected. Check authentication and runner status.');
        } finally {
            setBusy(false);
        }
    }

    return <section className="nx-card space-y-3 p-4">
        <h2 className="font-semibold">{arabic ? 'عمليات الخادم' : 'Server operations'}</h2>
        {status && <ul aria-label={arabic ? 'حالة الخدمات' : 'Service status'}>
            {Object.entries(status.services).map(([unit, active]) => <li key={unit}><bdi>{unit}</bdi> {active ? (arabic ? 'نشطة' : 'Active') : (arabic ? 'غير نشطة' : 'Inactive')}</li>)}
        </ul>}
        {status?.prepared && <p>{arabic ? 'الإصدار المجهز' : 'Prepared release'} <bdi>{status.prepared}</bdi></p>}
        {status?.operation && <p role="status">{label(status.operation.action)} · {states[status.operation.state]} {status.operation.phase && phases[status.operation.phase]} {status.operation.artifact && <bdi>{status.operation.artifact}</bdi>}</p>}
        <form className="space-y-3" onSubmit={event => void submit(event)}>
            <label className="block">{arabic ? 'العملية' : 'Operation'}
                <select className="nx-input block" value={action} onChange={event => {
                    select(event.target.value);
                    setSelectedRelease(status?.prepared ?? '');
                }} required>
                    <option value="">{arabic ? 'اختر عملية' : 'Select an operation'}</option>
                    {actions.filter(key => key in operationLabels).map(key => <option key={key} value={key}
                        disabled={native && (key === 'update' ? !status?.prepared : !candidates.length)}>{label(key)}</option>)}
                </select>
            </label>
            {action === 'prepare-update' && <label className="block">
                {arabic ? 'الإصدارات الموقّعة المتاحة' : 'Available signed releases'}
                <select className="nx-input block" name="tag" required defaultValue="">
                    <option value="">{arabic ? 'تحقّق من التحديثات ثم اختر الإصدار' : 'Check for updates, then choose a release'}</option>
                    {candidates.map(tag => <option key={tag} value={tag}>{tag}</option>)}
                </select>
            </label>}
            {native && action === 'update' && <p>{arabic ? 'تأكيد تثبيت الإصدار' : 'Confirm installation of'} <bdi>{selectedRelease}</bdi></p>}
            {action && <>
                <label className="block">{arabic ? 'كلمة مرور المالك' : 'Owner password'}<input className="nx-input block" type="password" autoComplete="current-password" name="password" required /></label>
                <label className="block">{arabic ? 'رمز التطبيق أو رمز استرداد' : 'Authenticator or recovery code'}<input className="nx-input block" name="code" inputMode="text" autoComplete="one-time-code"  required /></label>
                <button className="nx-btn-secondary" type="submit" disabled={busy || status?.operation?.state === 'running'
                    || (native && action === 'update' && (!selectedRelease || selectedRelease !== status?.prepared))}>{arabic ? 'تنفيذ العملية' : 'Run operation'}</button>
            </>}
        </form>
        {feedback && <p role="status">{feedback}</p>}
    </section>;
}

export default function Operations({ phpRuntime, update, audit, managedOperations = [], nativePanel = false }: {
    nativePanel?: boolean;
    phpRuntime?: { auditedRevisionDate: string | null; version: string; sapi: string; support: string | null; warning: boolean;
        installed: string | null; candidate: string | null };
    update: UpdateReport;
    audit: { id: string; at: string; preset: string | null }[];
    managedOperations?: string[];
}) {
    const { i18n } = useTranslation();
    const ar = i18n.resolvedLanguage === 'ar';
    const locale = ar ? 'ar' : 'en';
    const title = ar ? 'التشخيص والتحديثات' : 'Diagnostics and updates';
    const [adapters, setAdapters] = useState<DiagnosticsAdapter[]>();
    const [failure, setFailure] = useState(false);
    const [candidates, setCandidates] = useState<readonly string[]>(update.managedReleases ?? []);
    const updateSource = useMemo<UpdateSource>(() => ({
        ...releases,
        async check(channel, signal) {
            setCandidates([]);
            const report = await releases.check(channel, signal);
            if (!signal.aborted) setCandidates(report.managedReleases ?? []);
            return report;
        },
    }), []);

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
                    {phpRuntime && <section className="nx-card p-4 space-y-2">
                        <h3 className="font-semibold"><bdi>PHP {phpRuntime.version} · {phpRuntime.sapi}</bdi></h3>
                        <p>{ar ? 'نهاية الدعم الأمني الرسمي' : 'Upstream security support ends'} · <bdi>{phpRuntime.support ?? '—'}</bdi></p>
                        {phpRuntime.warning && <p role="alert">{ar ? 'راجع موعد انتهاء الدعم وخطة الترقية.' : 'Review the support deadline and upgrade plan.'}</p>}
                        <p>{phpRuntime.auditedRevisionDate
                            ? (ar ? 'اجتازت تبعيات PHP فحص Composer عند بناء نسخة بتاريخ ' : 'Production dependencies passed Composer audit at build for revision dated ') + phpRuntime.auditedRevisionDate
                            : (ar ? 'لا يتوفر فحص موثّق لتبعيات هذه النسخة.' : 'No matching build audit for this revision.')}</p>
                        <p>{ar ? 'حزمة الخادم المثبتة' : 'Installed server package'} · <bdi>{phpRuntime.installed ?? '—'}</bdi></p>
                        <p>{ar ? 'الحزمة المرشحة في فهرس APT المحلي' : 'Local APT candidate'} · <bdi>{phpRuntime.candidate ?? '—'}</bdi></p>
                        {phpRuntime.installed && phpRuntime.candidate && phpRuntime.installed !== phpRuntime.candidate &&
                            <p role="alert">{ar ? 'تختلف الحزمتان. راجع تحديثات الخادم.' : 'Package versions differ. Review server updates.'}</p>}
                        <p className="text-nx-secondary">{ar ? 'قد يكون الفهرس قديمًا. تطابق الحزم لا يؤكد خلوها من الثغرات.' :
                            'Local indexes can be stale. Matching versions do not rule out vulnerabilities.'}</p>
                    </section>}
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
                    <UpdateCenter locale={locale} initial={update} source={updateSource} />
                    {nativePanel && <p className="nx-card p-4" role="status">{managedOperations.length === 0
                        ? (ar ? 'التثبيت من اللوحة غير متاح. يلزم تهيئة خدمة التحديث ومفتاح الناشر الموثوق مرة واحدة على الخادم.' : 'Panel installation unavailable. Provision the updater and trusted publisher key once on this server.')
                        : (ar ? 'تحقّق من التحديثات، ثم اختر تنزيل الإصدار والتحقق منه. بعد نجاح التحقق، اختر تطبيق التحديث. تتطلب كل خطوة كلمة المرور ورمزًا جديدًا.' : 'Check for updates, then download and verify a release. Once verified, apply it. Each step needs your password and a new code.')}</p>}
                    {managedOperations.length > 0 && <ManagedOperations native={nativePanel} actions={managedOperations} arabic={ar} candidates={candidates} />}
                </section>
            </div>
        </AppLayout>
    );
}
