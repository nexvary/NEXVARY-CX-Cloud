import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useId, useState } from 'react';
import AppLayout from '@/layouts/AppLayout';

type BrowserSession = { id: string; device: string; last_seen_at: string };
type Device = { id: number; name: string; last_used_at: string | null };
type Account = {
  id: string; name: string; email: string; active: boolean; owner: boolean;
  mfa_enabled: boolean; delegated: boolean; manageable: boolean; last_login_at: string | null;
  sessions: BrowserSession[]; devices: Device[];
};
type Activity = { id: string; action: string; user_id: string; model_id: string; created_at: string };
type Pagination<T> = { data: T[]; prev_page_url: string | null; next_page_url: string | null };
type Operation = 'invite' | 'edit' | 'reset' | 'all' | 'browser' | 'device';
type Labels = ReturnType<typeof labels>;

const path = '/settings/super-administrators';

function labels(ar: boolean) {
  return ar ? {
    title: 'المسؤولون الرئيسيون', invite: 'دعوة مسؤول', edit: 'تعديل الحساب', reset: 'إرسال رابط تعيين كلمة المرور',
    all: 'إبطال كل الجلسات', browser: 'إبطال جلسة المتصفح', device: 'إبطال الجهاز',
    name: 'الاسم', email: 'البريد الإلكتروني', active: 'مفعّل', suspended: 'معلّق', mfa: 'المصادقة الثنائية',
    enrolled: 'مفعّلة', pending: 'بانتظار الإعداد', delegate: 'السماح بإدارة المسؤولين الرئيسيين',
    password: 'كلمة مرورك الحالية', code: 'رمز التطبيق أو رمز استرداد', submit: 'تأكيد', cancel: 'إلغاء',
    owner: 'مالك النظام', administrator: 'مسؤول رئيسي', lastLogin: 'آخر تسجيل دخول', never: 'لا يوجد',
    activity: 'سجل الإدارة', sessions: 'جلسات المتصفح', devices: 'الأجهزة المرتبطة', empty: 'لا توجد سجلات',
    previous: 'السابق', next: 'التالي', invited: 'دعوة حساب', updated: 'تحديث حساب',
    reset_requested: 'طلب إعادة تعيين كلمة المرور', sessions_revoked: 'إبطال جلسات أو أجهزة', password_reset: 'إعادة تعيين كلمة المرور',
    actor: 'المنفذ', target: 'الحساب المستهدف',
  } : {
    title: 'Super Administrators', invite: 'Invite administrator', edit: 'Edit account', reset: 'Send password setup link',
    all: 'Revoke all sessions', browser: 'Revoke browser session', device: 'Revoke device',
    name: 'Name', email: 'Email', active: 'Active', suspended: 'Suspended', mfa: 'Multi-factor authentication',
    enrolled: 'Enabled', pending: 'Enrollment pending', delegate: 'Allow management of super administrators',
    password: 'Your current password', code: 'Authenticator or recovery code', submit: 'Confirm', cancel: 'Cancel',
    owner: 'System Owner', administrator: 'Super Admin', lastLogin: 'Last sign-in', never: 'None',
    activity: 'Administrative activity', sessions: 'Browser sessions', devices: 'Connected devices', empty: 'No records',
    previous: 'Previous', next: 'Next', invited: 'Account invited', updated: 'Account updated',
    reset_requested: 'Password reset requested', sessions_revoked: 'Sessions or devices revoked', password_reset: 'Password reset',
    actor: 'Actor', target: 'Target account',
  };
}

function OperationForm({ operation, account, item, canDelegate, copy, close }: {
  operation: Operation; account?: Account; item?: string | number; canDelegate: boolean; copy: Labels; close: () => void;
}) {
  const titleId = useId();
  const form = useForm({
    name: account?.name ?? '', email: account?.email ?? '', active: account?.active ?? true,
    ...(canDelegate && operation === 'edit' ? { delegated: account?.delegated ?? false } : {}),
    current_password: '', code: '',
  });
  const profile = operation === 'edit' || operation === 'invite';

  return <form aria-labelledby={titleId} className="nx-card p-4 grid gap-3" onSubmit={event => {
    event.preventDefault();
    const options = {
      preserveScroll: true,
      onSuccess: close,
      onFinish: () => form.reset('current_password', 'code'),
    };
    if (operation === 'invite') form.post(path, options);
    else if (operation === 'edit') form.patch(`${path}/${account?.id}`, options);
    else if (operation === 'reset') form.post(`${path}/${account?.id}/reset`, options);
    else {
      form.transform(({ current_password, code }) => ({
        current_password, code, kind: operation, ...(operation === 'all' ? {} : { [operation]: item }),
      }));
      form.post(`${path}/${account?.id}/sessions/revoke`, options);
    }
  }}>
    <h3 id={titleId} className="nx-page-section-title">{copy[operation]}{account && ` · ${account.name}`}</h3>
    {profile && <>
      <label>{copy.name}<input className="nx-input" required autoFocus value={form.data.name} onChange={event => form.setData('name', event.target.value)} /></label>
      <label>{copy.email}<input className="nx-input" type="email" required dir="ltr" value={form.data.email} onChange={event => form.setData('email', event.target.value)} /></label>
    </>}
    {operation === 'edit' && <>
      <label className="flex gap-2"><input type="checkbox" checked={form.data.active} onChange={event => form.setData('active', event.target.checked)} />{copy.active}</label>
      {canDelegate && <label className="flex gap-2"><input type="checkbox" checked={form.data.delegated} onChange={event => form.setData('delegated', event.target.checked)} />{copy.delegate}</label>}
    </>}
    <label>{copy.password}<input className="nx-input" type="password" required autoFocus={!profile} autoComplete="current-password"
      value={form.data.current_password} onChange={event => form.setData('current_password', event.target.value)} /></label>
    <label>{copy.code}<input className="nx-input" required autoComplete="one-time-code" inputMode="text"
      dir="ltr" value={form.data.code} onChange={event => form.setData('code', event.target.value)} /></label>
    {Object.keys(form.errors).length > 0 && <ul role="alert" className="space-y-1">
      {Object.entries(form.errors).map(([name, error]) => <li key={name}>{error}</li>)}
    </ul>}
    <div className="flex flex-wrap gap-2">
      <button className="nx-btn-primary" type="submit" disabled={form.processing}>{copy.submit}</button>
      <button className="nx-btn-secondary" type="button" onClick={close} disabled={form.processing}>{copy.cancel}</button>
    </div>
  </form>;
}

function Pager<T>({ page, copy }: { page: Pagination<T>; copy: Labels }) {
  return <div className="flex gap-3">
    {page.prev_page_url && <Link className="nx-btn-secondary" href={page.prev_page_url}>{copy.previous}</Link>}
    {page.next_page_url && <Link className="nx-btn-secondary" href={page.next_page_url}>{copy.next}</Link>}
  </div>;
}

export default function SuperAdministrators({ accounts, activity, canDelegate }: {
  accounts: Pagination<Account>; activity: Pagination<Activity>; canDelegate: boolean;
}) {
  const { auth, locale, flash } = usePage<{ auth: { user: { id: string } }; locale: string; flash?: { success?: string; error?: string } }>().props;
  const copy = labels(locale === 'ar');
  const [choice, choose] = useState<{ operation: Operation; account?: Account; item?: string | number }>();
  const formatDate = (value: string | null) => {
    if (!value) return copy.never;
    const normalized = value.includes('T') ? value : value.replace(' ', 'T') + 'Z';
    return new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(normalized));
  };
  const button = (operation: Operation, account?: Account, item?: string | number) =>
    <button className="nx-btn-secondary" type="button" onClick={() => choose({ operation, account, item })}>{copy[operation]}</button>;

  return <AppLayout>
    <Head title={copy.title} />
    <div className="nx-page space-y-4">
      <header className="nx-page-header flex flex-wrap gap-3 justify-between">
        <h1 className="nx-page-title">{copy.title}</h1>
        {button('invite')}
      </header>
      {flash?.success && <p role="status">{flash.success}</p>}
      {flash?.error && <p role="alert">{flash.error}</p>}
      {choice && <OperationForm key={`${choice.operation}:${choice.account?.id}:${choice.item}`}
        {...choice} canDelegate={canDelegate} copy={copy} close={() => choose(undefined)} />}
      <div className="grid gap-3 md:grid-cols-2">
        {accounts.data.map(account => <section key={account.id} className="nx-card p-4 min-w-0 space-y-3">
          <h2 className="nx-page-section-title break-words">{account.name}</h2>
          <div className="break-all" dir="auto">{account.email}</div>
          <p>{account.owner ? copy.owner : copy.administrator} · {account.active ? copy.active : copy.suspended}</p>
          <p>{copy.mfa} · {account.mfa_enabled ? copy.enrolled : copy.pending}</p>
          <p>{copy.lastLogin} · {formatDate(account.last_login_at)}</p>
          {account.delegated && <p>{copy.delegate}</p>}
          <div className="flex flex-wrap gap-2">
            {account.manageable && button('edit', account)}
            {account.manageable && account.active && button('reset', account)}
            {(account.manageable || account.id === auth.user.id) && button('all', account)}
          </div>
          {(account.manageable || account.id === auth.user.id) && <>
            <details>
              <summary>{copy.sessions} ({account.sessions.length})</summary>
              {account.sessions.map(session => <div key={session.id} className="my-2 break-all">
                <p dir="auto">{session.device || copy.browser} · {formatDate(session.last_seen_at)}</p>
                {button('browser', account, session.id)}
              </div>)}
            </details>
            <details>
              <summary>{copy.devices} ({account.devices.length})</summary>
              {account.devices.map(device => <div key={device.id} className="my-2 break-all">
                <p dir="auto">{device.name} · {formatDate(device.last_used_at)}</p>
                {button('device', account, device.id)}
              </div>)}
            </details>
          </>}
        </section>)}
      </div>
      <Pager page={accounts} copy={copy} />
      <section className="nx-card p-4 space-y-3">
        <h2 className="nx-page-section-title">{copy.activity}</h2>
        {!activity.data.length && <p>{copy.empty}</p>}
        <ul className="space-y-2">
          {activity.data.map(event => {
            const action = event.action.split('.').at(-1) as keyof Labels;
            const accountName = (id: string) => accounts.data.find(account => account.id === id)?.name ?? id;
            return <li key={event.id} className="break-words">
              {copy[action] ?? event.action} · {formatDate(event.created_at)}
              <div>{copy.actor} · {accountName(event.user_id)} · {copy.target} · {accountName(event.model_id)}</div>
            </li>;
          })}
        </ul>
        <Pager page={activity} copy={copy} />
      </section>
    </div>
  </AppLayout>;
}
