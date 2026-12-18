import React, { useEffect, useState } from 'react';
import axios from 'axios';
import { useTranslation } from 'react-i18next';

import QueueHistory from './QueueHistory';

type Report = {
  summary: { answered: number; missed: number; abandoned: number; wait: number | null; sla: number | null };
  talk: { seconds: number; asa: number | null; mean: number | null; agents: { name: string; answered: number; talk: number | null; wait: number | null; sla: number }[] };
  callbacks: { claim: 'open' | 'mine' | 'taken'; id: string; destination: string; due: string }[];
};

export default function QueueReport({ id, readonly }: { id: string; readonly: boolean }) {
  const { i18n } = useTranslation();
  const ar = i18n.language.startsWith('ar');
  const [report, setReport] = useState<Report>();
  const [revision, refresh] = useState(0);
  const [checkedAt, setCheckedAt] = useState(0);
  const [busy, setBusy] = useState(false);
  const [failed, setFailed] = useState(false);
  const base = '/pbx/queues/' + id;
  useEffect(() => {
    const controller = new AbortController();
    const { signal } = controller;
    async function load() {
      if (document.hidden) return;
      try {
        const { data } = await axios.get<Report>(base + '/report', { signal, timeout: 8000 });
        if (!signal.aborted) { setReport(data); setCheckedAt(Date.now()); }
      } catch {
        if (!signal.aborted) setReport(undefined);
      }
    }
    void load();
    const timer = window.setInterval(load, 30000);
    return () => { controller.abort(); clearInterval(timer); };
  }, [base, revision]);

  async function change(form?: HTMLFormElement, callback?: string) {
    if (busy) return;
    setBusy(true);
    setFailed(false);
    try {
      if (form) {
        const input = new FormData(form);
        await axios.post(base + '/callbacks', {
          destination: input.get('destination'), due: new Date(String(input.get('due'))).toISOString(),
        });
        form.reset();
      } else await axios.patch(base + '/callbacks/' + callback);
      refresh(n => n + 1);
    } catch { setFailed(true); }
    finally { setBusy(false); }
  }

  const stats = report?.summary;
  return <section className="nx-card space-y-4 p-6">
    <h2 className="font-semibold">{ar ? 'أداء الطابور خلال آخر ٢٤ ساعة' : 'Queue performance over 24 hours'}</h2>
    {stats ? <dl className="grid grid-cols-2 gap-4 sm:grid-cols-3">
      <div><dt>{ar ? 'مجابة' : 'Answered'}</dt><dd>{stats.answered}</dd></div>
      <div><dt>{ar ? 'مفقودة' : 'Missed'}</dt><dd>{stats.missed}</dd></div>
      <div><dt>{ar ? 'منها متروكة' : 'Of which abandoned'}</dt><dd>{stats.abandoned}</dd></div>
      <div><dt>{ar ? 'متوسط الانتظار بالثواني' : 'Mean wait (s)'}</dt><dd>{stats.wait ?? '—'}</dd></div>
      <div><dt>{ar ? 'مستوى الخدمة بالثواني' : 'SLA (s)'} · {report?.talk.seconds}</dt><dd>{stats.sla == null ? '—' : stats.sla + '%'}</dd></div>
      <div><dt>{ar ? 'متوسط زمن الرد بالثواني' : 'Mean answer time (s)'}</dt><dd>{report?.talk.asa ?? '—'}</dd></div>
      <div><dt>{ar ? 'متوسط التحدث بالثواني' : 'Mean talk (s)'}</dt><dd>{report?.talk.mean ?? '—'}</dd></div>
      {report?.talk.agents.map((row, i) => <div key={i}><dt>{row.name} · {row.answered}</dt><dd>{ar ? 'متوسط الانتظار' : 'Mean wait'} {row.wait ?? '—'} s · SLA {row.sla}% · {ar ? 'متوسط التحدث' : 'Mean talk'} {row.talk ?? '—'} {ar ? 'ثانية' : 's'}</dd></div>)}
    </dl> : <p role="status">{ar ? 'بانتظار بيانات التقرير' : 'Waiting for report data'}</p>}
    <QueueHistory key={id} base={base} ar={ar} />
    <h3 className="font-semibold">{ar ? 'إعادة الاتصال يدويًا' : 'Manual callbacks'}</h3>
    {!readonly && <form className="space-y-2" onSubmit={e => { e.preventDefault(); void change(e.currentTarget); }}>
      <label className="nx-label">{ar ? 'رقم الهاتف' : 'Phone number'}
        <input className="nx-input" dir="ltr" name="destination" type="tel" required pattern="[+]?[0-9]{3,15}" />
      </label>
      <label className="nx-label">{ar ? 'الموعد بالتوقيت المحلي' : 'Due in local time'}
        <input className="nx-input" name="due" type="datetime-local" required />
      </label>
      <button disabled={busy} className="nx-btn nx-btn-primary">{ar ? 'جدولة' : 'Schedule'}</button>
    </form>}
    {failed && <p role="alert" className="nx-error">{ar ? 'تعذر الحفظ. تحقق من الرقم والموعد وحدّث القائمة.' : 'Could not save. Check the number and time and refresh.'}</p>}
    {report?.callbacks.some(item => item.claim === 'open' && Date.parse(item.due) <= checkedAt) &&
      <p role="status" className="font-semibold">{ar ? 'توجد طلبات إعادة اتصال مستحقة وغير مسندة' : 'Unclaimed callbacks are due'}</p>}
    {report?.callbacks.map(item => <div key={item.id} className="flex flex-wrap items-center gap-3">
      <bdi dir="ltr">{item.destination}</bdi>
      <time dateTime={item.due} className={Date.parse(item.due) <= checkedAt ? 'font-bold' : ''}>
        {new Date(item.due).toLocaleString(i18n.language)}
      </time>
      {item.claim === 'taken' && <span>{ar ? 'محجوز' : 'Claimed'}</span>}
      {!readonly && item.claim === 'open' && <button className="nx-btn" disabled={busy} onClick={() => void change(undefined, item.id + '/claim')}>{ar ? 'حجز لعشر دقائق' : 'Claim for 10 min'}</button>}
      {!readonly && item.claim === 'mine' && <button className="nx-btn" disabled={busy} onClick={() => void change(undefined, item.id)}>{ar ? 'تم الاتصال' : 'Mark called'}</button>}
    </div>)}
  </section>;
}
