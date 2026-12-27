import { Head, Link, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';

type Amount = string | null;
type Account = { id: string; name: string; currency: string };
type Position = { balance: Amount; reserved: Amount; available: Amount };
type Movement = Position & {
    posted: string; sequence: number | null; kind: string; amount: string; id: string;
    reason: string | null; reference: string | null; reverses_id: string | null;
};
type Statement = Account & { type: string; timezone: string; as_of: string } & ({ changed: true } | {
    changed: false; ledger_known: boolean; holds_known: boolean; opening: Position; closing: Position;
    credit_limit: Amount; current_credit_available: Amount; totals: Record<string, Amount>;
    movements: { data: Movement[]; prev_page_url: string | null; next_page_url: string | null; current_page: number; last_page: number; total: number };
});
type Props = { statement: Statement; accounts: Account[]; period: { from: string; to: string } };

export default function StatementPage({ statement: s, period, accounts }: Props) {
    const { t } = useTranslation();
    const { data, setData, get, processing, errors } = useForm({ ...period, account: s.id });
    const title = t('statement.title');
    const amount = (value: Amount) => value === null ? '—' :
        <bdi dir="ltr" className="whitespace-nowrap tabular-nums">{value} {s.currency}</bdi>;
    const fields: (keyof Position)[] = s.type === 'prepaid' ? ['balance', 'reserved', 'available'] : ['balance', 'reserved'];
    const path = `/billing/accounts/${s.id}`;

    return <AppLayout title={title}>
        <Head title={title} />
        <div className="nx-page-header flex flex-wrap items-center justify-between gap-3">
            <h1 className="nx-page-title">{title} · <bdi>{s.name}</bdi></h1>
            <Link href={path} className="nx-btn-secondary">{t('statement.account')}</Link>
        </div>
        <div className="space-y-5 p-4 sm:p-6">
            <div className="flex flex-wrap justify-between gap-2 text-sm">
                <span>{t('statement.basis')} <bdi>{s.timezone}</bdi></span>
                <span>{t('statement.as_of')} <bdi dir="ltr">{s.as_of}</bdi></span>
            </div>
            <form className="nx-card flex flex-wrap items-end gap-3 p-4" onSubmit={event => {
                event.preventDefault();
                get(`/billing/accounts/${data.account}/statement`, { preserveState: false });
            }}>
                <label className="grid min-w-0 gap-1">
                    {t('usage_report.account')}
                    <select className="nx-select" value={data.account} onChange={e => setData('account', e.target.value)}>
                        {accounts.map(a => <option key={a.id} value={a.id}>{a.name} · {a.currency} · {a.id.slice(0, 8)}</option>)}
                    </select>
                </label>
                {(['from', 'to'] as const).map(key => <label key={key} className="grid gap-1">
                    {t('profit_report.' + key)}
                    <input type="date" className="nx-input" required value={data[key]} min={key === 'to' ? data.from : undefined}
                        max={s.as_of.slice(0, 10)} onChange={e => setData(key, e.target.value)} />
                </label>)}
                <button className="nx-btn-primary" disabled={processing}>{t('usage_report.apply')}</button>
                {(errors.from || errors.to) && <p role="alert">{t('usage_report.invalid_dates')}</p>}
            </form>
            {s.changed ? <div role="alert" className="nx-card space-y-3 p-4">
                <p>{t('statement.changed')}</p>
                <Link className="nx-btn-primary" href={`${path}/statement?from=${period.from}&to=${period.to}`}>{t('statement.reload')}</Link>
            </div> : <>
                {!s.ledger_known && <p role="alert" className="nx-card border-s-4 border-s-amber-500 p-4">{t('statement.missing_ledger')}</p>}
                {!s.holds_known && <p role="alert" className="nx-card border-s-4 border-s-amber-500 p-4">{t('statement.missing_holds')}</p>}
                <div className="grid gap-4 xl:grid-cols-2">
                    {(['opening', 'closing'] as const).map(key => <section className="nx-card space-y-3 p-4" key={key}>
                        <h2 className="font-semibold">{t('statement.' + key)} · <bdi>{key === 'opening' ? period.from : period.to}</bdi></h2>
                        <dl className="flex flex-wrap gap-5">{fields.map(field => <div key={field}>
                            <dt className="text-nx-muted text-sm">{t('statement.' + field)}</dt>
                            <dd className="font-semibold">{amount(s[key][field])}</dd>
                        </div>)}</dl>
                    </section>)}
                </div>
                {s.type === 'postpaid' && <p>{t('statement.credit')} · {s.credit_limit === null ? t('statement.unlimited') : amount(s.credit_limit)}</p>}
                {s.current_credit_available != null && <p>{t('statement.current_credit_available')} · {amount(s.current_credit_available)}</p>}
                <section className="nx-card space-y-3 p-4">
                    <h2 className="font-semibold">{t('statement.totals')}</h2>
                    <dl className="flex flex-wrap justify-between gap-4">
                        {Object.entries(s.totals).map(([kind, value]) => <div key={kind}>
                            <dt className="text-nx-muted text-sm">{t('statement.' + kind)}</dt>
                            <dd>{amount(value)}</dd>
                        </div>)}
                    </dl>
                </section>
                <h2 className="font-semibold">{t('statement.movements')} · {s.movements.total}</h2>
                {!s.movements.total ? <p>{t('statement.empty')}</p> : <div className="nx-card overflow-x-auto">
                    <table className="w-full text-sm">
                        <thead><tr>{['posted', 'kind', 'amount', ...fields].map(key =>
                            <th scope="col" className="px-4 py-3 text-start" key={key}>{t('statement.' + key)}</th>)}</tr></thead>
                        <tbody>{s.movements.data.map(row => <tr key={row.kind + row.id} className="border-nx-border border-t text-start">
                            <td className="px-4 py-3"><bdi dir="ltr">{row.posted}</bdi>
                                {row.sequence !== null && <div>{t('statement.sequence')} {row.sequence}</div>}</td>
                            <td className="px-4 py-3">
                                <strong>{t('statement.' + row.kind)}</strong>
                                {row.reason && <div dir="auto">{row.reason}</div>}
                                <div className="text-nx-muted text-xs">
                                    {row.reference && t('statement.reference')} <bdi>{row.reference ?? row.id}</bdi>
                                    {row.reverses_id && <div>{t('statement.source')} <bdi>{row.reverses_id}</bdi></div>}
                                </div>
                            </td>
                            <td className="px-4 py-3">{amount(row.amount)}</td>
                            {fields.map(field => <td className="px-4 py-3" key={field}>{amount(row[field])}</td>)}
                        </tr>)}</tbody>
                    </table>
                </div>}
                {s.movements.last_page > 1 && <nav className="flex gap-4" aria-label={t('statement.movements')}>
                    {s.movements.prev_page_url && <Link href={s.movements.prev_page_url}>{t('billing_accounts.previous')}</Link>}
                    <bdi dir="ltr">{s.movements.current_page}/{s.movements.last_page}</bdi>
                    {s.movements.next_page_url && <Link href={s.movements.next_page_url}>{t('billing_accounts.next')}</Link>}
                </nav>}
            </>}
        </div>
    </AppLayout>;
}
