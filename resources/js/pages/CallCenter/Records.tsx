import { Head, useForm } from '@inertiajs/react';
import { ArrowDownLeft, ArrowUpRight, Filter, MinusCircle, Phone } from 'lucide-react';
import { Download, Search } from '@/components/icons/ProductIcon';
import { type FormEvent, useRef } from 'react';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';

interface CallRecord {
  id: string;
  caller_id_number: string;
  caller_id_name: string | null;
  destination_number: string;
  direction: 'inbound' | 'outbound' | 'internal';
  duration_seconds: number;
  hangup_cause: string;
  sipFailure?: number;
  started_at: string;
  answered_at: string | null;
}

interface Props {
  records: { data: CallRecord[]; current_page: number; last_page: number; total: number; per_page: number };
  filters: { search?: string; date_from?: string; date_to?: string };
}

const directions = { inbound: ArrowDownLeft, outbound: ArrowUpRight, internal: MinusCircle };

function duration(seconds: number) {
  if (!seconds) return '—';
  const hours = Math.floor(seconds / 3600);
  const minutes = Math.floor((seconds % 3600) / 60);
  const remainder = String(seconds % 60).padStart(2, '0');
  return hours ? [hours, String(minutes).padStart(2, '0'), remainder].join(':') : [minutes, remainder].join(':');
}

function reason(code: number, ar: boolean): string {
  const labels: Record<number, [string, string]> = {
    400: ['طلب غير صالح', 'Invalid request'], 401: ['فشل التحقق', 'Authentication failed'],
    403: ['رفض إنشاء المكالمة', 'Call setup refused'], 404: ['الوجهة غير موجودة', 'Destination not found'],
    407: ['فشل التحقق', 'Authentication failed'], 408: ['انتهت المهلة', 'Setup timed out'],
    410: ['لم تعد الوجهة متاحة', 'Destination gone'], 415: ['وسائط غير مدعومة', 'Unsupported media type'],
    480: ['الوجهة غير متاحة', 'Temporarily unavailable'], 483: ['تجاوز حد التحويلات', 'Too many hops'],
    484: ['الرقم غير مكتمل', 'Incomplete number'], 486: ['مشغول', 'Busy'],
    487: ['انتهى الطلب قبل الرد', 'Request terminated'], 488: ['رفض إعدادات الوسائط', 'Media offer rejected'],
    500: ['خطأ في الخادم', 'Server error'], 502: ['رد بوابة غير صالح', 'Invalid gateway response'],
    503: ['الخدمة غير متاحة', 'Service unavailable'], 504: ['انتهت مهلة الخادم', 'Server timeout'],
    600: ['مشغول', 'Busy'], 603: ['رفض الطرف الآخر', 'Declined'], 606: ['رفض الوسائط', 'Media rejected'],
  };
  return (labels[code]?.[ar ? 0 : 1] ?? (ar ? 'فشل الاتصال' : 'Call failed')) + ' · SIP ' + code;
}

export default function Records({ records, filters }: Props) {
  const { t, i18n } = useTranslation();
  const heading = useRef<HTMLHeadingElement>(null);
  const form = useForm({ search: filters.search ?? '', date_from: filters.date_from ?? '', date_to: filters.date_to ?? '' });
  const number = new Intl.NumberFormat(i18n.resolvedLanguage);
  const date = new Intl.DateTimeFormat(i18n.resolvedLanguage, { dateStyle: 'medium', timeStyle: 'short' });
  const exportQuery = new URLSearchParams(Object.entries(filters).filter((entry): entry is [string, string] => typeof entry[1] === 'string'));

  function load(page: number) {
    form.transform(data => ({ ...data, page }));
    form.get('/call-center/records', {
      preserveState: true,
      preserveScroll: true,
      onSuccess: () => requestAnimationFrame(() => heading.current?.focus()),
    });
  }

  function search(event: FormEvent) {
    event.preventDefault();
    load(1);
  }

  return (
    <AppLayout title={t('call_records.title')}>
      <Head title={t('call_records.title')} />
      <header className="nx-page-header flex flex-wrap items-center justify-between gap-3">
        <h1 ref={heading} tabIndex={-1} className="nx-page-title">{t('call_records.title')}</h1>
        <a className="nx-btn-secondary gap-2" href={`/call-center/records/export?${exportQuery}`}>
          <Download aria-hidden="true" className="size-4" />
          {t('call_records.export')}
        </a>
      </header>
      <div className="space-y-4 p-4 sm:p-6">
        <form onSubmit={search} className="grid items-end gap-3 sm:grid-cols-2 xl:grid-cols-[minmax(12rem,2fr)_1fr_1fr_auto]">
          <div className="min-w-0">
            <label className="nx-label" htmlFor="cdr-search">{t('call_records.search')}</label>
            <div className="relative">
              <Search aria-hidden="true" className="absolute start-3 top-1/2 size-4 -translate-y-1/2 text-nx-muted" />
              <input id="cdr-search" className="nx-input ps-9" maxLength={100}
                value={form.data.search} onChange={e => form.setData('search', e.target.value)} />
            </div>
          </div>
          {(['date_from', 'date_to'] as const).map(field => (
            <label key={field} className="nx-label min-w-0">
              {t(`call_records.${field}`)}
              <input type="date" className="nx-input min-w-0" value={form.data[field]}
                onChange={e => form.setData(field, e.target.value)} />
            </label>
          ))}
          <button type="submit" className="nx-btn-primary justify-self-start" disabled={form.processing}>
            <Filter aria-hidden="true" className="size-4" />
            {t('call_records.apply')}
          </button>
        </form>
        {Object.entries(form.errors).map(([field, error]) => <p key={field} role="alert" className="nx-error">{error}</p>)}
        <p role="status" className="text-sm text-nx-secondary">
          {form.processing ? t('common.loading') : t('call_records.total', { count: records.total, total: number.format(records.total) })}
        </p>
        <div className="nx-card overflow-x-auto" tabIndex={0} role="region" aria-label={t('call_records.title')} aria-busy={form.processing}>
          <table className="nx-table">
            <thead>
              <tr>{['direction', 'caller', 'destination', 'duration', 'status', 'time'].map(column =>
                <th key={column} scope="col">{t(`call_records.${column}`)}</th>)}</tr>
            </thead>
            <tbody>
              {!records.data.length && (
                <tr><td colSpan={6} className="py-12 text-center text-nx-muted">
                  <Phone aria-hidden="true" className="mx-auto mb-3 size-10 opacity-30" />
                  {t('call_records.empty')}
                </td></tr>
              )}
              {records.data.map(record => {
                const Icon = directions[record.direction];
                return (
                  <tr key={record.id}>
                    <td><Icon aria-hidden="true" className="size-4" /> <span className="sr-only">{t(`call_records.${record.direction}`)}</span></td>
                    <td><bdi dir="ltr" className="font-mono">{record.caller_id_number}</bdi>
                      {record.caller_id_name && <div className="break-words text-sm text-nx-muted" dir="auto">{record.caller_id_name}</div>}
                    </td>
                    <td><bdi dir="ltr" className="font-mono">{record.destination_number}</bdi></td>
                    <td><bdi dir="ltr" className="font-mono">{duration(record.duration_seconds)}</bdi></td>
                    <td>{!record.answered_at ? <span className="nx-badge nx-badge-red">{record.sipFailure ? reason(record.sipFailure, i18n.language.startsWith('ar')) : t('call_records.missed')}</span>
                      : record.hangup_cause === 'NORMAL_CLEARING' ? <span className="nx-badge nx-badge-green">{t('call_records.answered')}</span>
                      : <bdi className="nx-badge nx-badge-yellow">{record.hangup_cause}</bdi>}</td>
                    <td><time dateTime={record.started_at}>{date.format(new Date(record.started_at))}</time></td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
        {records.last_page > 1 && (
          <nav aria-label={t('call_records.pagination')} className="flex flex-wrap items-center gap-2">
            <span className="text-sm text-nx-muted">{t('call_records.page', {
              current: number.format(records.current_page), last: number.format(records.last_page),
            })}</span>
            <button type="button" className="nx-btn-secondary" disabled={form.processing || records.current_page === 1}
              onClick={() => load(records.current_page - 1)}>{t('call_records.previous')}</button>
            <button type="button" className="nx-btn-secondary" disabled={form.processing || records.current_page === records.last_page}
              onClick={() => load(records.current_page + 1)}>{t('call_records.next')}</button>
          </nav>
        )}
      </div>
    </AppLayout>
  );
}
