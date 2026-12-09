import { ProductIcon as Icon, type ProductIconName as IconName } from '@/components/icons/ProductIcon';
import { useEffect, useRef, useState } from 'react';
import { ConfirmAction, NxCard, StatusBadge } from './primitives';
type AuthLocale = 'en' | 'ar';

export const roleNames = ['Owner', 'Super Admin', 'Admin', 'Security', 'Manager', 'Editor', 'Operator', 'Agent', 'Viewer'] as const;

export type RoleDefinition = { id: string; label: string; capabilities: readonly string[] };
export type SecurityRecord = {
  id: string; label: string; detail?: string; category: 'session' | 'trusted-device' | 'passkey' | 'notification' | 'audit';
  active?: boolean; canRevoke?: boolean;
  trust?: 'trusted' | 'untrusted' | 'unknown';
  read?: boolean;
  event?: { type: string; source?: string; occurredAt?: string };
};

export type EnrollmentRecord = {
  id: string; label: string; state: 'registered' | 'unverified' | 'unavailable';
};

const words = {
  en: { title: 'Account security', session: 'Session', 'trusted-device': 'Trusted device', passkey: 'Passkey',
    notification: 'Security notification', audit: 'Audit event', active: 'Active', revoke: 'Revoke',
    confirm: 'Confirm revocation', description: 'The account service must authorize this change.', cancel: 'Cancel',
    error: 'Could not revoke this entry.', roles: 'Configured roles', empty: 'No account security records.',
    trusted: 'Trusted', untrusted: 'Untrusted', unknown: 'Unknown', enrollment: 'Enrollment summary',
    registered: 'Registered', unverified: 'Unverified', unavailable: 'Unavailable', read: 'Read', unread: 'Unread',
    open: 'Open notification details', close: 'Close notification details', markRead: 'Mark as read',
    readError: 'Could not update the notification.', trail: 'Audit trail' },
  ar: { title: 'أمان الحساب', session: 'جلسة', 'trusted-device': 'جهاز موثوق', passkey: 'مفتاح مرور',
    notification: 'إشعار أمني', audit: 'حدث تدقيق', active: 'نشط', revoke: 'ألغِ الوصول',
    confirm: 'أكّد إلغاء الوصول', description: 'يجب أن تخوّل خدمة الحسابات هذا التغيير.', cancel: 'إلغاء',
    error: 'تعذر إلغاء الوصول لهذا السجل.', roles: 'الأدوار المكوّنة', empty: 'لا توجد سجلات لأمان الحساب.',
    trusted: 'موثوق', untrusted: 'غير موثوق', unknown: 'غير معروف', enrollment: 'ملخص التسجيل',
    registered: 'مسجّل', unverified: 'غير متحقق منه', unavailable: 'غير متاح', read: 'مقروء', unread: 'غير مقروء',
    open: 'افتح تفاصيل الإشعار', close: 'أغلق تفاصيل الإشعار', markRead: 'عيّن كمقروء',
    readError: 'تعذر تحديث الإشعار.', trail: 'سجل التدقيق' },
};

const eventTime = (record: SecurityRecord) => Date.parse(record.event?.occurredAt ?? '');

const recordIcons = { session: 'device', 'trusted-device': 'device', passkey: 'fingerprint', notification: 'bell', audit: 'audit' } as const satisfies Record<SecurityRecord['category'], IconName>;

export function AccountSecurity({ locale, records, roles, revoke, enrollment, markNotificationRead }: {
  locale: AuthLocale; records: readonly SecurityRecord[]; roles: readonly RoleDefinition[];
  revoke?: (id: string) => Promise<void>;
  enrollment?: readonly EnrollmentRecord[];
  markNotificationRead?: (id: string, signal: AbortSignal) => Promise<void>;
}) {
  const t = words[locale];
  const [feedback, setFeedback] = useState('');
  const [open, setOpen] = useState<string>();
  const [pending, setPending] = useState(false);
  const active = useRef<AbortController | null>(null);
  const date = new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeStyle: 'short' });
  useEffect(() => () => active.current?.abort(), []);
  const selected = records.find((record) => record.category === 'notification' && record.id === open);
  const events = records.filter(({ category }) => category === 'audit').sort((a, b) =>
    (Number.isFinite(eventTime(b)) ? eventTime(b) : -Infinity) - (Number.isFinite(eventTime(a)) ? eventTime(a) : -Infinity));

  function eventDetails(record: SecurityRecord) {
    if (!record.event) return null;
    const at = eventTime(record);
    return <p><bdi>{record.event.type}</bdi> · <bdi>{record.event.source ?? t.unknown}</bdi> ·
      {Number.isFinite(at) ? <time dateTime={new Date(at).toISOString()}><bdi>{date.format(at)}</bdi></time> : t.unknown}</p>;
  }

  async function markRead(id: string) {
    if (!markNotificationRead || active.current) return;
    const controller = new AbortController();
    active.current = controller;
    setPending(true);
    setFeedback('');
    try { await markNotificationRead(id, controller.signal); }
    catch { if (!controller.signal.aborted) setFeedback(t.readError); }
    finally {
      if (!controller.signal.aborted) { active.current = null; setPending(false); }
    }
  }

  return <NxCard className="nx-auth-card">
    <h2><Icon name="shield" size={20} /> {t.title}</h2>
    {!records.length && <p>{t.empty}</p>}
    <ul className="nx-security-records">{records.filter(({ category }) => category !== 'audit').map((record) => <li key={record.id}>
      <div><strong><Icon name={recordIcons[record.category]} size={16} /> <bdi>{record.label}</bdi></strong><small>{t[record.category]}{record.detail && <> · <bdi>{record.detail}</bdi></>}</small></div>
      {record.active && <StatusBadge tone="good">{t.active}</StatusBadge>}
      {record.category === 'trusted-device' && record.trust && <StatusBadge>{t[record.trust]}</StatusBadge>}
      {record.category === 'notification' && <>
        {record.read !== undefined && <StatusBadge>{record.read ? t.read : t.unread}</StatusBadge>}
        <button type="button" aria-expanded={open === record.id} onClick={() => { setOpen(record.id); setFeedback(''); }}>{t.open}</button>
      </>}
      {revoke && record.canRevoke && <ConfirmAction trigger={t.revoke} title={t.confirm} description={t.description}
        confirm={t.revoke} cancel={t.cancel} onError={() => setFeedback(t.error)} onConfirm={async () => { await revoke(record.id); setFeedback(''); }} />}
    </li>)}</ul>
    {selected && <section aria-label={t.notification} className="nx-security-details">
      <h3><bdi>{selected.label}</bdi></h3>
      {eventDetails(selected)}
      {markNotificationRead && selected.read === false && <button type="button" disabled={pending}
        onClick={() => void markRead(selected.id)}>{t.markRead}</button>}
      <button type="button" onClick={() => setOpen(undefined)}>{t.close}</button>
    </section>}
    {enrollment && <section aria-label={t.enrollment}>
      <h3>{t.enrollment}</h3>
      <ul className="nx-security-records">{enrollment.map((record) => <li key={record.id}>
        <bdi>{record.label}</bdi><StatusBadge>{t[record.state]}</StatusBadge>
      </li>)}</ul>
    </section>}
    {events.length > 0 && <section aria-label={t.trail}>
      <h3>{t.trail}</h3>
      <ol className="nx-security-records">{events.map((record) => <li key={record.id}>
        <strong><bdi>{record.label}</bdi></strong>{eventDetails(record)}
      </li>)}</ol>
    </section>}
    <h2><Icon name="roles" size={20} /> {t.roles}</h2>
    <ul className="nx-security-records">{roles.map((role) => <li key={role.id}>
      <strong><bdi>{role.label}</bdi></strong><span><bdi>{role.capabilities.join(', ')}</bdi></span>
    </li>)}</ul>
    <p role="status">{feedback}</p>
  </NxCard>;
}

export function RecoveryCodes({ codes, heading, reveal, hide }: {
  codes: readonly string[]; heading: string; reveal: string; hide: string;
}) {
  const [visible, setVisible] = useState(false);
  return <NxCard className="nx-auth-card">
    <h2>{heading}</h2>
    <button className="icon-button" type="button" aria-expanded={visible}
      onClick={() => setVisible(!visible)}>{visible ? hide : reveal}</button>
    {visible && <ul className="nx-security-records">{codes.map((code) => <li key={code}><bdi>{code}</bdi></li>)}</ul>}
  </NxCard>;
}
