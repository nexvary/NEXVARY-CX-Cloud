import { Head, useForm, usePage } from '@inertiajs/react';
import { ProductIcon } from '@/components/icons/ProductIcon';
import AppLayout from '@/layouts/AppLayout';

type SmtpSettings = {
    host: string;
    port: number;
    encryption: 'smtps' | 'starttls';
    username: string | null;
    from_address: string;
    from_name: string;
    reply_to: string | null;
};

export default function EmailSettings({ configured, canTest, attempts, allowedHosts, settings, hasSecret, nativeOwner, recipient, pendingAddress, pbxNotifications }: {
    configured: boolean;
    canTest: boolean;
    allowedHosts: string[];
    settings: SmtpSettings | null;
    hasSecret: boolean;
    nativeOwner: boolean;
    recipient: string | null;
    pendingAddress: string | null;
    pbxNotifications: { outages: boolean; recoveries: boolean; security: boolean } | null;
    attempts: { id: string; action: string; created_at: string }[];
}) {
    const ar = usePage().props.locale === 'ar';
    const title = ar ? 'إشعارات البريد الإلكتروني' : 'Email notifications';
    const attemptLabels: Record<string, string> = {
        'email.connection.accepted': ar ? 'نجح اتصال SMTP' : 'Connection succeeded',
        'email.connection.failed': ar ? 'أخفق اتصال SMTP' : 'Connection failed',
        'email.test.accepted': ar ? 'قبل SMTP رسالة الاختبار' : 'SMTP accepted the test message',
        'email.test.failed': ar ? 'أخفقت رسالة الاختبار' : 'Test submission failed',
        'email.account_recovery.transport_completed': ar ? 'عالج مزوّد البريد رسالة استرداد الحساب' : 'Mail transport processed account recovery',
        'email.account_recovery.failed': ar ? 'أخفق إرسال رسالة استرداد الحساب' : 'Account recovery mail failed',
        'email.account_recovery.transport_unavailable': ar ? 'خدمة البريد غير متاحة لرسالة استرداد الحساب' : 'Account recovery mail transport unavailable',
        'email.account_recovery.discarded': ar ? 'انتهت صلاحية طلب الاسترداد أو استُبدل' : 'Account recovery request expired or was superseded',
    };
    const form = useForm({ password: '', operation: 'send' });
    const smtp = useForm({
        host: settings?.host ?? allowedHosts[0] ?? '',
        port: settings?.port ?? 587,
        encryption: settings?.encryption ?? 'starttls',
        username: settings?.username ?? '',
        smtp_password: '',
        from_name: settings?.from_name ?? '',
        from_address: settings?.from_address ?? '',
        reply_to: settings?.reply_to ?? '',
        password: '',
        code: '',
    });
    const mailbox = useForm({ address: '', password: '', code: '' });
    const confirmation = useForm({ pin: '' });
    const needsSecret = Boolean(smtp.data.username.trim()) && (!hasSecret || settings?.host !== smtp.data.host
        || Number(settings?.port) !== smtp.data.port || settings?.encryption !== smtp.data.encryption
        || settings?.username !== smtp.data.username.trim());
    const notifications = useForm({
        outages: pbxNotifications?.outages ?? false, recoveries: pbxNotifications?.recoveries ?? false,
        security: pbxNotifications?.security ?? false,
        password: '', code: '',
    });
    const stepUpFields = [
        ['password', ar ? 'كلمة المرور الحالية' : 'Current password', 'password'],
        ['code', ar ? 'رمز التطبيق أو رمز استرداد' : 'Authenticator or recovery code', 'text'],
    ] as const;
    const fields = [
        ['username', ar ? 'اسم مستخدم SMTP' : 'SMTP username', 'text'],
        ['smtp_password', ar ? 'كلمة مرور SMTP' : 'SMTP password', 'password'],
        ['from_name', ar ? 'اسم المرسل' : 'Sender name', 'text'],
        ['from_address', ar ? 'بريد المرسل' : 'Sender email', 'email'],
        ['reply_to', ar ? 'بريد الرد' : 'Reply-to email', 'email'],
        ...stepUpFields,
    ] as const;

    return (
        <AppLayout title={title}>
            <Head title={title} />
            <div className="nx-page-header"><h1 className="nx-page-title">{title}</h1></div>
            <div className="p-4 sm:p-6 space-y-4 max-w-3xl">
                <section className="nx-card p-5 space-y-3">
                    <h2 className="flex items-center gap-2 font-semibold"><ProductIcon name="email" size={20} />SMTP</h2>
                    <p>{configured
                        ? (ar ? 'إعدادات SMTP متاحة. اختبر الاتصال والإرسال للتأكد.' : 'SMTP settings available. Test the connection and message submission.')
                        : (ar ? 'اضبط خدمة SMTP في إعدادات نشر NEXVARY لتفعيل إرسال البريد.' : 'Configure SMTP in the NEXVARY deployment to enable email delivery.')}</p>
                    {canTest && allowedHosts.length === 0 && <p className="text-sm">
                        {ar ? 'لإظهار نموذج الإعداد، أضف خادم البريد المعتمد إلى ' : 'To show the setup form, add the approved mail host to '}
                        <code dir="ltr">NEXVARY_SMTP_ADMIN_HOSTS</code>
                        {ar ? ' في إعدادات الخادم وحدّث ذاكرة الإعدادات.' : ' on the server and refresh the configuration cache.'}
                    </p>}
                    {recipient && <p>{ar ? 'بريد الإشعارات' : 'Notification address'} <bdi>{recipient}</bdi></p>}
                    {configured && canTest && (
                        <form className="space-y-3" onSubmit={event => {
                            event.preventDefault();
                            const button = (event.nativeEvent as SubmitEvent).submitter as HTMLButtonElement | null;
                            form.transform(data => ({ ...data, operation: button?.value === 'connection' ? 'connection' : 'send' }));
                            form.post('/email/test', { preserveScroll: true, onFinish: () => form.reset() });
                        }}>
                            <label className="block">
                                {ar ? 'كلمة المرور الحالية' : 'Current password'}
                                <input type="password" autoComplete="current-password" className="nx-input mt-1" required
                                    value={form.data.password} onChange={event => form.setData('password', event.target.value)} />
                            </label>
                            {form.errors.password && <p role="alert">{form.errors.password}</p>}
                            {recipient && <button type="submit" value="send" className="nx-btn-primary" disabled={form.processing}>
                                {ar ? 'أرسل رسالة اختبار' : 'Send a test message'}
                            </button>}
                            <button type="submit" value="connection" className="nx-btn-secondary ms-2" disabled={form.processing}>
                                {ar ? 'اختبر الاتصال' : 'Test connection'}
                            </button>
                        </form>
                    )}
                </section>
                {nativeOwner && configured && <section className="nx-card p-5 space-y-3">
                    <h2>{ar ? 'تأكيد بريد الإشعارات' : 'Verify notification address'}</h2>
                    {pendingAddress && <form className="space-y-3" onSubmit={event => {
                        event.preventDefault();
                        confirmation.post('/email/mailbox', { preserveScroll: true, onFinish: () => confirmation.reset() });
                    }}>
                        <label>{ar ? 'أدخل الرمز المرسل إلى' : 'Enter the code sent to'} <bdi>{pendingAddress}</bdi>
                            <input className="nx-input" required inputMode="numeric" autoComplete="one-time-code" pattern="[0-9]{8}"
                                value={confirmation.data.pin} onChange={event => confirmation.setData('pin', event.target.value)} />
                        </label>
                        {confirmation.errors.pin && <p role="alert">{confirmation.errors.pin}</p>}
                        <button className="nx-btn-primary" disabled={confirmation.processing}>{ar ? 'تأكيد' : 'Verify'}</button>
                    </form>}
                    <form className="space-y-3" onSubmit={event => {
                        event.preventDefault();
                        mailbox.post('/email/mailbox', { preserveScroll: true, onFinish: () => mailbox.reset('password', 'code') });
                    }}>
                        <label>{ar ? 'عنوان البريد' : 'Email address'}
                            <input type="email" className="nx-input" required value={mailbox.data.address}
                                onChange={event => mailbox.setData('address', event.target.value)} />
                        </label>
                        {mailbox.errors.address && <p role="alert">{mailbox.errors.address}</p>}
                        {stepUpFields.map(([key, label, type]) => <label key={key}>{label}
                            <input className="nx-input" required type={type} value={mailbox.data[key]}
                                autoComplete={key === 'code' ? 'one-time-code' : 'current-password'}
                                onChange={event => mailbox.setData(key, event.target.value)} />
                            {mailbox.errors[key] && <p role="alert">{mailbox.errors[key]}</p>}
                        </label>)}
                        <button className="nx-btn-secondary" disabled={mailbox.processing}>{ar ? 'أرسل رمز التأكيد' : 'Send verification code'}</button>
                    </form>
                </section>}
                {canTest && allowedHosts.length > 0 && <section className="nx-card p-5 space-y-3">
                    <h2 className="font-semibold">{ar ? 'إعدادات إرسال البريد' : 'Outgoing mail settings'}</h2>
                    <form className="grid gap-3 sm:grid-cols-2" onSubmit={event => {
                        event.preventDefault();
                        smtp.put('/email', { preserveScroll: true, onFinish: () => smtp.reset('password', 'code', 'smtp_password') });
                    }}>
                        <label>{ar ? 'خادم SMTP' : 'SMTP host'}
                            <select className="nx-input" value={smtp.data.host} onChange={event => smtp.setData('host', event.target.value)}>
                                {allowedHosts.map(host => <option key={host} value={host}>{host}</option>)}
                            </select>
                            {smtp.errors.host && <p role="alert">{smtp.errors.host}</p>}
                        </label>
                        <label>{ar ? 'المنفذ' : 'Port'}
                            <input className="nx-input" type="number" min={1} max={65535} required value={smtp.data.port}
                                onChange={event => smtp.setData('port', Number(event.target.value))} />
                            {smtp.errors.port && <p role="alert">{smtp.errors.port}</p>}
                        </label>
                        <label>{ar ? 'التشفير' : 'Encryption'}
                            <select className="nx-input" value={smtp.data.encryption} onChange={event =>
                                smtp.setData('encryption', event.target.value === 'smtps' ? 'smtps' : 'starttls')}>
                                <option value="starttls">STARTTLS (587)</option><option value="smtps">SMTPS (TLS, 465)</option>
                            </select>
                        </label>
                        {fields.map(([key, label, type]) => <label key={key}>{label}
                            <input className="nx-input" type={type} value={smtp.data[key]}
                                required={['from_name', 'from_address', 'password', 'code'].includes(key) || (key === 'smtp_password' && needsSecret)}
                                autoComplete={key === 'code' ? 'one-time-code' : key === 'password' ? 'current-password' : 'off'}
                                onChange={event => smtp.setData(key, event.target.value)} />
                            {key === 'smtp_password' && needsSecret && <span className="text-sm">{ar
                                ? 'مطلوبة. أعد إدخالها إذا فشلت المحاولة.' : 'Required. Re-enter after an unsuccessful save.'}</span>}
                            {smtp.errors[key] && <p role="alert">{smtp.errors[key]}</p>}
                        </label>)}
                        <button type="submit" className="nx-btn-primary sm:col-span-2" disabled={smtp.processing}>
                            {ar ? 'احفظ إعدادات البريد' : 'Save mail settings'}
                        </button>
                    </form>
                </section>}
                {pbxNotifications && <section className="nx-card p-5 space-y-3">
                    <h2 className="font-semibold">{ar ? 'تنبيهات خدمات PBX' : 'PBX service alerts'}</h2>
                    <p>{ar ? 'تصل التنبيهات إلى بريد حساب المالك.' : 'Alerts go to the owner account email.'}</p>
                    <form className="space-y-3" onSubmit={event => {
                        event.preventDefault();
                        notifications.put('/email/notifications', {
                            preserveScroll: true, onFinish: () => notifications.reset('password', 'code'),
                        });
                    }}>
                        <label className="flex items-center gap-2">
                            <input type="checkbox" checked={notifications.data.outages}
                                onChange={event => notifications.setData('outages', event.target.checked)} />
                            {ar ? 'انقطاع الخدمة' : 'Service outages'}
                        </label>
                        <label className="flex items-center gap-2">
                            <input type="checkbox" checked={notifications.data.recoveries}
                                onChange={event => notifications.setData('recoveries', event.target.checked)} />
                            {ar ? 'استعادة الخدمة' : 'Service recoveries'}
                        </label>
                        <label className="flex items-center gap-2">
                            <input type="checkbox" checked={notifications.data.security}
                                onChange={event => notifications.setData('security', event.target.checked)} />
                            {ar ? 'تنبيهات رفض المكالمات وفق سياسة الأمان' : 'Call policy denial alerts'}
                        </label>
                        {stepUpFields.map(([key, label, type]) => <label className="block" key={key}>{label}
                            <input className="nx-input" type={type} value={notifications.data[key]} required
                                autoComplete={key === 'code' ? 'one-time-code' : 'current-password'}
                                onChange={event => notifications.setData(key, event.target.value)} />
                            {notifications.errors[key] && <p role="alert">{notifications.errors[key]}</p>}
                        </label>)}
                        <button type="submit" className="nx-btn-primary" disabled={notifications.processing}>
                            {ar ? 'احفظ تفضيلات التنبيهات' : 'Save alert preferences'}
                        </button>
                    </form>
                </section>}
                {attempts.length > 0 && <section className="nx-card p-5 space-y-3">
                    <h2 className="font-semibold">{ar ? 'نشاط البريد الأخير' : 'Recent email activity'}</h2>
                    <ul className="space-y-2">{attempts.map(attempt => <li key={attempt.id} className="flex flex-wrap gap-x-3">
                        <bdi>{attempt.created_at}</bdi>
                        {attemptLabels[attempt.action]}
                    </li>)}</ul>
                </section>}
            </div>
        </AppLayout>
    );
}
