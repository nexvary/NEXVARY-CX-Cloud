import React, { useEffect, useState } from 'react';
import axios from 'axios';

type Row = { period: string; answered: number; missed: number; asa: number | null; sla: number | null };

export default function QueueHistory({ base, ar }: { base: string; ar: boolean }) {
    const [interval, select] = useState('');
    const [rows, setRows] = useState<Row[]>();
    const [failed, setFailed] = useState(false);
    const [revision, refresh] = useState(0);
    useEffect(() => {
        if (!interval) return;
        const controller = new AbortController();
        axios.get<Row[]>(base + '/history', { params: { interval }, signal: controller.signal, timeout: 10000 })
            .then(({ data }) => { if (!controller.signal.aborted) setRows(data); })
            .catch(() => { if (!controller.signal.aborted) setFailed(true); });
        return () => controller.abort();
    }, [base, interval, revision]);

    const labels = ar ? ['الفترة', 'مجابة', 'مفقودة', 'متوسط زمن الرد (ث)', 'مستوى الخدمة %']
        : ['Period', 'Answered', 'Missed', 'Mean answer time (s)', 'SLA %'];
    const title = (ar ? 'أداء الطابور' : 'Queue performance') + ' · ' + base.split('/').pop() + ' · UTC';
    const max = Math.max(1, ...(rows ?? []).map(row => row.answered + row.missed));
    function csv() {
        const values = (rows ?? []).map(r => [r.period, r.answered, r.missed, r.asa, r.sla].join(','));
        const url = URL.createObjectURL(new Blob(['\uFEFF' + [labels.join(','), ...values].join('\r\n')], { type: 'text/csv;charset=utf-8' }));
        const link = document.createElement('a');
        link.href = url;
        link.download = 'queue-' + base.split('/').pop() + '-' + interval + '-UTC.csv';
        link.click();
        setTimeout(() => URL.revokeObjectURL(url), 30000);
    }
    function printTable(table: HTMLTableElement) {
        const popup = window.open('', '_blank');
        if (!popup) { setFailed(true); return; }
        popup.opener = null;
        const doc = popup.document;
        doc.title = title;
        doc.documentElement.dir = ar ? 'rtl' : 'ltr';
        const style = doc.createElement('style');
        style.textContent = 'table{border-collapse:collapse;width:100%;font:12px sans-serif}caption{font-size:15px;margin:12px}th,td{padding:5px;border:1px solid #888;text-align:center}tr{break-inside:avoid}progress{display:none}';
        doc.head.append(style);
        doc.body.append(doc.importNode(table, true));
        popup.focus();
        popup.print();
    }
    const table = React.useRef<HTMLTableElement>(null);
    return <div className="space-y-3">
        <div className="flex flex-wrap gap-2">
            {['day', 'month'].map((unit, i) => <button key={unit} type="button" className="nx-btn"
                aria-pressed={interval === unit} onClick={() => { setRows(undefined); setFailed(false); select(unit); refresh(n => n + 1); }}>
                {(ar ? ['آخر ٣١ يومًا', 'آخر ١٢ شهرًا'] : ['Last 31 days', 'Last 12 months'])[i]}
            </button>)}
            {rows && <>
                <button type="button" className="nx-btn" onClick={csv}>CSV</button>
                <button type="button" className="nx-btn" onClick={() => table.current && printTable(table.current)}>{ar ? 'طباعة / PDF' : 'Print / PDF'}</button>
                <button type="button" className="nx-btn" onClick={() => { select(''); setRows(undefined); setFailed(false); }}>{ar ? 'إغلاق' : 'Close'}</button>
            </>}
        </div>
        {failed && <p role="alert">{ar ? 'تعذّر عرض التقرير' : 'Report unavailable'}</p>}
        {interval && !rows && !failed && <p role="status">{ar ? 'جارٍ التحميل' : 'Loading'}</p>}
        {rows && <div className="max-h-96 overflow-auto"><table className="w-full text-center text-sm" ref={table}>
            <caption>{title}</caption>
            <thead><tr>{labels.map(label => <th key={label} className="p-2">{label}</th>)}</tr></thead>
            <tbody>{rows.map(row => <tr key={row.period}>
                <td dir="ltr">{row.period}</td>
                <td><progress className="mx-2 w-16 accent-teal-600" aria-label={labels[1]} max={max} value={row.answered}/>{row.answered}</td>
                <td><progress className="mx-2 w-16 accent-orange-600" aria-label={labels[2]} max={max} value={row.missed}/>{row.missed}</td>
                <td>{row.asa ?? '—'}</td><td>{row.sla ?? '—'}</td>
            </tr>)}</tbody>
        </table></div>}
    </div>;
}
