import { follow } from './follow';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { scanPhoto, scanPdf, type Scan } from './scan';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';
import { FaxPagination, type FaxPage } from './Index';

type Extension = { id: string; number: string; description?: string };
type Job = {
  id: string;
  destination: string | null;
  pages: number;
  attempts?: { state: string; pages: number | null; result_code: number | null; reason?: { ar: string; en: string } | null; started_at: string }[];
  actor: string | null;
  gateway: string | null;
  call: string | null;
  state: 'queued' | 'dispatching' | 'submitted' | 'delivered' | 'failed' | 'uncertain';
  created_at: string;
  available_at: string | null;
  confirmed_at?: string | null;
  finished_at: string | null;
};

export default function FaxOutbox({ watchScope, contacts = [], drafts = [], jobs, extensions, available, external, state, reference, canReport }: {
  watchScope: string;
  contacts?: {id: string; extension_id: string; label: string}[];
  drafts?: {id: string; created_at: string}[];
  jobs: FaxPage<Job>;
  state: Job['state'] | 'archive' | null;
  canReport: boolean;
  reference: string | null;
  extensions: Extension[];
  available: boolean;
  external: boolean;
}) {
  const { t, i18n } = useTranslation();
  const ar = i18n.language.startsWith('ar');
  const date = new Intl.DateTimeFormat(i18n.language, { dateStyle: 'medium', timeStyle: 'short' });
  const [term, setTerm] = useState('');
  const [book, setBook] = useState('');
  const [bookError, setBookError] = useState(false);
  const [status, setStatus] = useState<{source: Job[]; rows: Job[]}>();
  const [outage, setOutage] = useState<Job[]>();
  const stale = (outage === jobs.data || (typeof navigator !== 'undefined' && !navigator.onLine))
    && jobs.data.some(job => ['queued', 'dispatching', 'submitted', 'uncertain'].includes(job.state));
  const rows = status?.source === jobs.data ? status.rows : jobs.data;
  useEffect(() => {
    return follow(jobs.data, watchScope, rows => setStatus({source: jobs.data, rows}),
      offline => setOutage(offline ? jobs.data : undefined));
  }, [jobs.data, watchScope]);
  const search = useForm({ reference: reference ?? '', state: state ?? '' });
  const upload = useRef<HTMLInputElement>(null);
  const [saving, setSaving] = useState(false);
  const [draftError, setDraftError] = useState(false);
  const [retrying, setRetrying] = useState<string>();
  const { data, errors, setData, post, processing, reset } = useForm<{extension_id: string; external: boolean; report: boolean; delay: string; destination: string; document: File | null}>({
    extension_id: '', external: false, report: false, delay: '', destination: '', document: null,
  });

  const [pages, setPages] = useState<Scan[]>([]);
  const urls = useRef(new Set<string>());
  const [scanning, setScanning] = useState(false);
  const [scanError, setScanError] = useState(false);
  const mounted = useRef(true);
  useEffect(() => {
    const activeUrls = urls.current;
    mounted.current = true;
    return () => {
      mounted.current = false;
      activeUrls.forEach(url => URL.revokeObjectURL(url));
      activeUrls.clear();
    };
  }, []);

  function discardScans() {
    urls.current.forEach(url => URL.revokeObjectURL(url));
    urls.current.clear();
    setPages([]);
    setScanError(false);
  }

  async function addPhoto(file: File) {
    if (processing || scanning) return;
    setScanning(true);
    setScanError(false);
    let page: Scan | undefined;
    try {
      page = await scanPhoto(file);
      if (!mounted.current) {
        URL.revokeObjectURL(page.preview);
        return;
      }
      const next = [...pages, page];
      const pdf = scanPdf(next);
      urls.current.add(page.preview);
      setPages(next);
      if (upload.current) upload.current.value = '';
      setData('document', pdf);
    } catch {
      if (page) URL.revokeObjectURL(page.preview);
      setScanError(true);
    } finally {
      setScanning(false);
    }
  }

  function pickPage(input: HTMLInputElement) {
    const file = input.files?.[0];
    input.value = '';
    if (file) void addPhoto(file);
  }

  function submit(event: FormEvent) {
    event.preventDefault();
    if (scanning || processing || !data.document || scanError) return;
    if (data.external && !window.confirm(ar
      ? `إرسال فاكس إلى ${data.destination}؟ قد تُحتسب رسوم اتصال.`
      : `Send a fax to ${data.destination}? Carrier charges may apply.`)) return;
    post('/pbx/fax/outbox', { preserveScroll: true, onSuccess: () => {
      discardScans();
      reset();
      if (upload.current) upload.current.value = '';
    } });
  }

  function retry(job: Job) {
    if (retrying) return;
    if (job.destination && !window.confirm(ar
      ? `إعادة إرسال الفاكس إلى ${job.destination}؟ قد تُحتسب رسوم اتصال.`
      : `Retry fax to ${job.destination}? Carrier charges may apply.`)) return;
    setRetrying(job.id);
    router.post(`/pbx/fax/outbox/${job.id}/retry`, {}, {
      preserveScroll: true, onFinish: () => setRetrying(undefined),
    });
  }

  return (
    <AppLayout title={t('fax.outbox')}>
      <Head title={t('fax.outbox')} />
      <header className="nx-page-header flex flex-wrap items-center justify-between gap-3">
        <h1 className="nx-page-title">{t('fax.outbox')}</h1>
        <Link href="/pbx/fax" className="nx-btn-secondary">{t('fax.title')}</Link>
      </header>
      <div className="max-w-4xl space-y-4 p-4 md:p-6">
        <section className="nx-card space-y-3 p-4">
          <h2 className="font-semibold">{ar ? 'مسوداتي المشفّرة' : 'My encrypted drafts'} · {drafts.length}/10</h2>
          {drafts.map(item => <div className="flex flex-wrap items-center gap-3" key={item.id}>
            <a className="nx-btn-secondary" href={'/pbx/fax/drafts/' + item.id} download>{date.format(new Date(item.created_at))} · PDF</a>
            <button type="button" disabled={processing || saving || !!data.document} className="nx-btn-secondary" onClick={async () => {
              setSaving(true); setDraftError(false);
              try {
                const reply = await fetch('/pbx/fax/drafts/' + item.id, { cache: 'no-store', redirect: 'error' });
                if (!reply.ok || !reply.headers.get('content-type')?.startsWith('application/pdf')) throw new Error();
                setData('document', new File([await reply.blob()], 'draft.pdf', {type: 'application/pdf'}));
              } catch { setDraftError(true); }
              finally { setSaving(false); }
            }}>{ar ? 'استخدام المستند' : 'Use document'}</button>
            <button type="button" className="nx-btn-secondary" disabled={saving} onClick={() => {
              if (window.confirm(ar ? 'حذف هذه المسودة؟' : 'Delete this draft?')) router.delete('/pbx/fax/drafts/' + item.id);
            }}>{ar ? 'حذف' : 'Delete'}</button>
          </div>)}
          {draftError && <p role="alert">{ar ? 'تعذّر فتح المسودة' : 'Could not open draft'}</p>}
        </section>
        {available && <details className="nx-card space-y-3 p-4">
          <summary>{ar ? 'دفتر الفاكس الخاص بي' : 'My fax contacts'}</summary>
          <input className="nx-input" type="search" value={term} onChange={e => setTerm(e.target.value)}
            placeholder={ar ? 'بحث بالاسم أو التحويلة' : 'Search by name or extension'} />
          {contacts.map(contact => {
            const line = extensions.find(item => item.id === contact.extension_id);
            if (!line || !(contact.label + ' ' + line.number).toLowerCase().includes(term.toLowerCase())) return null;
            return <div key={contact.id} className="flex flex-wrap items-center gap-2">
              <button type="button" className="nx-btn-secondary" disabled={processing}
                onClick={() => setData({ ...data, external: false, destination: '', extension_id: line.id })}>
                <bdi>{contact.label}</bdi> · {line.number}
              </button>
              <button type="button" onClick={() => setBook(line.number + ',' + contact.label)}>{ar ? 'تعديل' : 'Edit'}</button>
              <button type="button" onClick={() => {
                if (window.confirm(ar ? 'حذف جهة الاتصال؟' : 'Delete contact?')) router.delete('/pbx/fax/contacts/' + contact.id, {preserveScroll: true});
              }}>{ar ? 'حذف' : 'Delete'}</button>
            </div>;
          })}
          <form className="space-y-2" onSubmit={e => {
            e.preventDefault();
            const rows = book.trim().split(/\r?\n/).map(row => {
              const [number, ...rest] = row.split(',');
              return {number: number.trim(), label: rest.join(',').trim()};
            });
            router.post('/pbx/fax/contacts', {contacts: rows}, {
              preserveScroll: true, onSuccess: () => { setBook(''); setBookError(false); }, onError: () => setBookError(true),
            });
          }}>
            <label>{ar ? 'استورد حتى 100 سطر. التحويلة، ثم فاصلة إنجليزية، ثم الاسم. يُستبدل الاسم عند تطابق التحويلة.' : 'Paste up to 100 lines. Extension,name per line. Existing extensions are renamed.'}
              <textarea className="nx-input" dir="ltr" required maxLength={10000} value={book} onChange={e => setBook(e.target.value)} />
            </label>
            <button className="nx-btn-secondary">{ar ? 'حفظ' : 'Save contacts'}</button>
            {bookError && <p role="alert">{ar ? 'تحقق من الأسماء والتحويلات' : 'Check names and extensions'}</p>}
          </form>
        </details>}
        {available ? <form className="nx-card space-y-3 p-4" onSubmit={submit}>
          {external && <label className="flex gap-2">
            <input type="checkbox" checked={data.external}
              onChange={event => setData({ ...data, external: event.target.checked, destination: '' })} />
            {ar ? 'إرسال إلى رقم فاكس خارجي' : 'Send to an external fax number'}
          </label>}
          {data.external && <div>
            <label htmlFor="fax-number">{ar ? 'رقم الفاكس بالصيغة الدولية' : 'International fax number'}</label>
            <input id="fax-number" className="nx-input" type="tel" dir="ltr" required pattern="[+][1-9][0-9]{6,14}"
              placeholder="+12025550123" value={data.destination} onChange={event => setData('destination', event.target.value)} />
          </div>}
          {errors.destination && <p role="alert">{errors.destination}</p>}
          <div>
            <label htmlFor="fax-destination" className="block">{data.external
              ? (ar ? 'تحويلة الإرسال والفوترة' : 'Sending and billing extension') : t('fax.local_extension')}</label>
            <select id="fax-destination" className="nx-input" value={data.extension_id} required
              onChange={event => setData('extension_id', event.target.value)}>
              <option value="">{t('fax.choose_extension')}</option>
              {extensions.map(extension => <option key={extension.id} value={extension.id}>
                {extension.number}{extension.description ? ` · ${extension.description}` : ''}
              </option>)}
            </select>
            {errors.extension_id && <p role="alert">{errors.extension_id}</p>}
          </div>
          <div>
            <label htmlFor="fax-document" className="block">{t('fax.pdf_document')}</label>
            <input ref={upload} id="fax-document" className="nx-input" type="file" accept="application/pdf,.pdf" required={!data.document} disabled={processing || scanning}
              aria-describedby="fax-pdf-size" onChange={event => {
                const pdf = event.target.files?.[0];
                if (pdf) { discardScans(); setData('document', pdf); }
              }} />
            <p id="fax-pdf-size" className="text-sm text-nx-secondary">{t('fax.pdf_limits')}</p>
            {data.document && <div className="flex gap-2 items-center">
              <bdi>{data.document.name}</bdi>
              <button type="button" className="nx-btn-secondary" disabled={saving || processing || scanning || drafts.length >= 10}
                onClick={() => {
                  if (!data.document) return;
                  setSaving(true);
                  router.post('/pbx/fax/drafts', { document: data.document }, { preserveScroll: true, onFinish: () => setSaving(false) });
                }}>{ar ? 'حفظ نسخة كمسودة' : 'Save a draft copy'}</button>
            </div>}
            {errors.document && <p role="alert">{errors.document}</p>}
          </div>
          <fieldset className="space-y-2" disabled={processing || scanning}>
            <legend>{ar ? 'أو صوّر الصفحات بالترتيب' : 'Or photograph pages in order'}</legend>
            <div className="grid gap-3 sm:grid-cols-2">
              <label className="block min-w-0">
                {ar ? 'تصوير صفحة' : 'Use camera'}
                <input type="file" className="nx-input" capture="environment" accept="image/jpeg,image/png,image/webp"
                  disabled={!!data.document && !pages.length} onChange={event => pickPage(event.currentTarget)} />
              </label>
              <label className="block min-w-0">
                {ar ? 'اختيار صورة من الهاتف' : 'Choose from gallery'}
                <input type="file" className="nx-input" accept="image/jpeg,image/png,image/webp"
                  disabled={!!data.document && !pages.length} onChange={event => pickPage(event.currentTarget)} />
              </label>
            </div>
            {scanning && <p role="status">{ar ? 'جارٍ تجهيز الصفحة…' : 'Preparing page…'}</p>}
            {scanError && <div role="alert" className="space-y-2">
              <p>{ar ? 'لم تُضف الصفحة. جرّب صورة أصغر. الحد ٥٠ صفحة و٤ ميجابايت للملف.' : 'Page not added. Try a smaller image. Limit 50 pages and 4 MiB per document.'}</p>
              {pages.length > 0 && <button type="button" className="nx-btn-secondary" onClick={() => setScanError(false)}>
                {ar ? 'الاحتفاظ بالصفحات المعروضة فقط' : 'Keep only the pages shown'}
              </button>}
            </div>}
            <div className="flex flex-wrap gap-3">
              {pages.map((page, i) => <figure key={page.preview}>
                <img src={page.preview} alt={String(i + 1)} className="h-40 w-28 object-contain" />
                <button type="button" className="nx-btn-secondary" onClick={() => {
                  const rest = pages.filter((_, position) => position !== i);
                  setPages(rest);
                  urls.current.delete(page.preview);
                  URL.revokeObjectURL(page.preview);
                  setScanError(false);
                  setData('document', rest.length ? scanPdf(rest) : null);
                }}>{ar ? 'حذف' : 'Remove'} {i + 1}</button>
              </figure>)}
            </div>
            {(data.document || scanError) && <button type="button" className="nx-btn-secondary" onClick={() => {
              discardScans();
              setData('document', null);
              if (upload.current) upload.current.value = '';
            }}>{ar ? 'مسح المستند' : 'Clear document'}</button>}
          </fieldset>
          <label className="block">
            {ar ? 'تأخير الإرسال بالدقائق (حتى ٣٠ يومًا، فارغ للإرسال الآن)' : 'Delay in minutes (up to 30 days, blank for immediate delivery)'}
            <input type="number" min="0" max="43200" className="nx-input" disabled={processing}
              value={data.delay} onChange={event => setData('delay', event.target.value)} />
          </label>
          {errors.delay && <p role="alert">{errors.delay}</p>}
          {canReport && <label className="flex gap-2">
            <input type="checkbox" checked={data.report} onChange={event => setData('report', event.target.checked)} />
            {ar ? 'إرسال تقرير النتيجة إلى بريدي الموثّق' : 'Email the result to my verified address'}
          </label>}
          <button type="submit" className="nx-btn-primary" disabled={processing || scanning || scanError || extensions.length === 0}>{t('fax.queue')}</button>
        </form> : <p role="status" className="nx-card p-4">{t('fax.outbox_unavailable')}</p>}
        <form className="nx-card space-y-2 p-4" onSubmit={event => {
          event.preventDefault();
          search.get('/pbx/fax/outbox', { preserveScroll: true, preserveState: true });
        }}>
          <label>{ar ? 'معرّف الفاكس أو المكالمة' : 'Fax or call ID'}
            <input className="nx-input" dir="ltr" value={search.data.reference}
              onChange={event => search.setData('reference', event.target.value)} />
          </label>
          {search.errors.reference && <p role="alert">{search.errors.reference}</p>}
        <label>{ar ? 'تصفية السجل' : 'Filter history'}
          <select className="nx-input" value={search.data.state} onChange={event => search.setData('state', event.target.value)}>
            <option value="">{ar ? 'جميع الحالات' : 'All statuses'}</option>
            <option value="archive">{ar ? 'أرشيف المحاولات المنتهية' : 'Completed attempts archive'}</option>
            {['queued', 'dispatching', 'submitted', 'delivered', 'failed', 'uncertain'].map(value =>
              <option key={value} value={value}>{t(`fax.status_${value}`)}</option>)}
          </select>
        </label>
          <button type="submit" className="nx-btn-secondary" disabled={search.processing}>{ar ? 'بحث' : 'Search'}</button>
        </form>
        {stale && <p role="status">{ar ? 'قد تكون الحالة قديمة. حدّث القائمة دون إعادة إرسال الملف.' : 'Status may be stale. Refresh the list without resending the file.'}</p>}
        {jobs.data.length === 0 && <p className="nx-card p-4">{t('fax.no_jobs')}</p>}
        <ul className="space-y-3">
          {rows.map(job => <li key={job.id} className="nx-card flex flex-wrap items-center justify-between gap-3 p-4">
            <div>
              <p dir="auto">{[job.actor, job.gateway].filter(Boolean).join(' · ')}</p>
              <p className="break-all text-xs"><bdi>{job.id}</bdi></p>
              {job.call && <p className="break-all text-xs">CDR <bdi>{job.call}</bdi></p>}
              {job.destination && <bdi dir="ltr">{job.destination}</bdi>}
              <p className="font-semibold">{t(`fax.status_${job.state}`)}</p>
              <p className="text-sm text-nx-secondary">
                {job.state === 'queued' && job.available_at && <span>
                  {ar ? 'متاح للإرسال من ' : 'Eligible from '}{date.format(new Date(job.available_at))}
                </span>}
                <time dateTime={job.finished_at ?? job.created_at}>{date.format(new Date(job.finished_at ?? job.created_at))}</time>
                <span> · {t('fax.page_count', {count: job.pages})}</span>
              </p>
            </div>
            {job.state === 'delivered' && job.confirmed_at && <details className="nx-card p-3">
              <summary>{ar ? 'تأكيد تسليم الفاكس' : 'Fax delivery confirmation'}</summary>
              <p className="break-all"><bdi>{job.id}</bdi></p>
              {job.destination && <p dir="ltr">{job.destination}</p>}
              <p>{t('fax.page_count', { count: job.pages })} · <time dateTime={job.confirmed_at}>{date.format(new Date(job.confirmed_at))}</time></p>
              <p>{ar ? 'أكد المقسم اكتمال نقل الصفحات. لا يثبت ذلك قراءة المستند.' : 'The switch confirmed all pages. This does not prove the document was read.'}</p>
            </details>}
            {!!job.attempts?.length && <details className="text-sm">
              <summary>{ar ? 'محاولات الإرسال' : 'Transmission attempts'} ({job.attempts.length})</summary>
              {job.attempts.map((attempt, i) => <p key={i}>{date.format(new Date(attempt.started_at))} ·
                {attempt.state === 'denied' ? (ar ? 'رفض المسار' : 'Route denied') : t('fax.status_' + attempt.state)}
                {attempt.pages !== null && ' · ' + t('fax.page_count', {count: attempt.pages})}
                {attempt.result_code !== null && ' · T.30 ' + attempt.result_code}
                {attempt.reason && ' · ' + (ar ? attempt.reason.ar : attempt.reason.en)}</p>)}
            </details>}
            {available && job.state === 'failed' && <button type="button" className="nx-btn-secondary" disabled={Boolean(retrying)}
              onClick={() => retry(job)}>{t('fax.retry')}</button>}
          </li>)}
        </ul>
        <FaxPagination page={jobs} />
      </div>
    </AppLayout>
  );
}
