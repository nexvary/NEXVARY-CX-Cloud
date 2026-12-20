import { Link, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';

const metrics = ['retail', 'wholesale', 'gross', 'margin'] as const;
type Metric = typeof metrics[number];
type Totals = Record<Metric, string | null>;

export interface ProfitProps {
    period: { from: string; to: string };
    accounts: { id: string; name: string; currency: string }[];
    profit: {
        account_id: string; currency: string; matched: number; excluded: number; reasons: Record<string, number>;
        complete: boolean; has_data: boolean; days: number; covered_days: number; totals: Totals | null;
        gateways: {
            data: { gateway: string; name: string | null; matched: number; totals: Totals }[];
            prev_page_url: string | null; next_page_url: string | null;
            current_page: number; last_page: number;
        };
    } | null;
}

export default function ProfitReport({ period, accounts, profit }: ProfitProps) {
    const { t } = useTranslation();
    const { data, setData, get, errors, processing } = useForm({
        view: 'profit', account_id: profit?.account_id ?? '', from: period.from, to: period.to,
    });
    if (!profit) return <p className="nx-card p-4">{t('profit_report.no_accounts')}</p>;

    const { gateways, complete, totals, currency } = profit;
    const value = (metric: Metric, amounts: Totals) => {
        const amount = amounts[metric];
        if (amount === null) return t(complete ? 'profit_report.na' : 'profit_report.withheld');
        return <bdi dir="ltr" className={amount.startsWith('-') ? 'text-red-500' : ''}>
            {amount}{metric === 'margin' ? '%' : ' ' + currency}
        </bdi>;
    };

    return <>
        <p className="text-sm">{t('profit_report.basis')}</p>
        <form className="nx-card flex flex-wrap items-end gap-3 p-4" onSubmit={event => {
            event.preventDefault();
            get('/billing/reports', { preserveState: false });
        }}>
            <label className="grid min-w-0 gap-1">
                {t('usage_report.account')}
                <select className="nx-select" value={data.account_id} onChange={event => setData('account_id', event.target.value)}>
                    {accounts.map(account => <option key={account.id} value={account.id}>
                        {account.name} · {account.currency} · {account.id.slice(0, 8)}
                    </option>)}
                </select>
            </label>
            {(['from', 'to'] as const).map(key => <label key={key} className="grid gap-1">
                {t('profit_report.' + key)}
                <input className="nx-input" type="date" required min={key === 'to' ? data.from : undefined}
                    value={data[key]} onChange={event => setData(key, event.target.value)} />
            </label>)}
            <button className="nx-btn nx-btn-primary" disabled={processing}>{t('usage_report.apply')}</button>
            {(errors.from || errors.to) && <p role="alert">{t('usage_report.invalid_dates')}</p>}
        </form>
        {!profit.has_data ? <p className="nx-card p-4">{t('profit_report.empty')}</p> : <>
            <section className={`nx-card space-y-3 border-s-4 p-4 ${complete ? 'border-s-emerald-500' : 'border-s-amber-500'}`}>
                <div className="flex flex-wrap gap-x-6 gap-y-2">
                    <strong>{t(complete ? 'profit_report.complete' : 'profit_report.partial')}</strong>
                    <span>{t('profit_report.matched')} <bdi>{profit.matched}</bdi></span>
                    <span>{t('profit_report.excluded')} <bdi>{profit.excluded}</bdi></span>
                    <span>{t('profit_report.days')} <bdi dir="ltr">{profit.covered_days}/{profit.days}</bdi></span>
                </div>
                {Object.keys(profit.reasons).length > 0 && <ul className="flex flex-wrap gap-3 text-sm" aria-label={t('profit_report.reasons')}>
                    {Object.entries(profit.reasons).map(([reason, count]) =>
                        <li key={reason}>{t('profit_report.' + reason)} · <bdi>{count}</bdi></li>)}
                </ul>}
            </section>
            {totals && <dl className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                {metrics.map(key => <div key={key} className="nx-card space-y-2 p-4">
                    <dt className="text-nx-muted text-sm">{t('profit_report.' + key)}</dt>
                    <dd className="break-words text-lg font-semibold tabular-nums">{value(key, totals)}</dd>
                </div>)}
            </dl>}
            {gateways.data.length > 0 && <div className="nx-card overflow-x-auto">
                <table className="w-full text-start text-sm tabular-nums">
                    <caption className="px-4 py-3 text-start font-semibold">{t('profit_report.gateway_totals')}</caption>
                    <thead><tr>{['gateway', 'matched', ...metrics].map(key =>
                        <th key={key} scope="col" className="px-4 py-3 text-start">{t('profit_report.' + key)}</th>)}</tr></thead>
                    <tbody>{gateways.data.map(row => <tr key={row.gateway} className="border-nx-border border-t">
                        <th className="px-4 py-3 text-start" scope="row">
                            <bdi>{row.gateway === 'unassigned' ? t('profit_report.unassigned') : row.name}</bdi>
                            {row.gateway !== 'unassigned' && <bdi className="text-nx-muted block font-mono text-xs">{row.gateway}</bdi>}
                        </th>
                        <td className="px-4 py-3">{row.matched}</td>
                        {metrics.map(key => <td key={key} className="whitespace-nowrap px-4 py-3">{value(key, row.totals)}</td>)}
                    </tr>)}</tbody>
                </table>
            </div>}
            {gateways.last_page > 1 && <nav className="flex gap-4" aria-label={t('profit_report.gateway_totals')}>
                {gateways.prev_page_url && <Link href={gateways.prev_page_url}>{t('usage_report.previous')}</Link>}
                <bdi dir="ltr">{gateways.current_page}/{gateways.last_page}</bdi>
                {gateways.next_page_url && <Link href={gateways.next_page_url}>{t('usage_report.next')}</Link>}
            </nav>}
        </>}
    </>;
}
