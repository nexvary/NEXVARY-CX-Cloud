import { Head, Link, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';
import ProfitReport, { type ProfitProps } from './ProfitReport';

interface UsageRow {
    account_id: string | null;
    account_name: string | null;
    accounts?: { id: string; name: string; amount: string }[];
    destination: string | null;
    currency: string;
    calls: number;
    billable_seconds: number;
    amount: string;
}

interface Props extends Partial<ProfitProps> {
    traffic?: { direction: string; calls: number; seconds: number; unrated: number }[];
    canViewCosts?: boolean;
    period: { from: string; to: string; group: 'destination' | 'extension' | 'gateway' | 'direction' | 'country' | 'top_destination' };
    summary?: { currency: string; minutes: string; amount: string; previous: string }[];
    previous?: string[];
    usage: { data: UsageRow[]; prev_page_url: string | null; next_page_url: string | null } | null;
}

export default function BillingReports({ period, usage, traffic = [], summary = [], previous = [], canViewCosts, accounts, profit }: Props) {
    const { t, i18n } = useTranslation();
    const ar = i18n.language.startsWith('ar');
    const groups = {
        destination: t('usage_report.destination'), extension: ar ? 'الامتداد' : 'Extension',
        top_destination: ar ? 'أعلى الوجهات تكلفة' : 'Top destinations by cost',
        country: ar ? 'الدولة' : 'Country', gateway: ar ? 'البوابة' : 'Gateway', direction: ar ? 'الاتجاه' : 'Direction',
    };
    const { data, setData, get, errors, processing } = useForm(period);
    const title = t(accounts ? 'profit_report.title' : 'usage_report.title');

    return (
        <AppLayout title={title}>
            <Head title={title} />
            <div className="nx-page-header">
                <h1 className="nx-page-title">{title}</h1>
                {canViewCosts && (
                    <Link className="nx-btn nx-btn-secondary" href={`/billing/reports?from=${period.from}&to=${period.to}${accounts ? '' : '&view=profit'}`}>
                        {t(accounts ? 'profit_report.sales' : 'profit_report.title')}
                    </Link>
                )}
            </div>
            <div className="space-y-4 p-4 sm:p-6">
                {canViewCosts && accounts ? (
                    <ProfitReport period={period} accounts={accounts} profit={profit ?? null} />
                ) : usage === null ? (
                    <p className="nx-card p-4">{t('usage_report.select_tenant')}</p>
                ) : (
                    <>
                        <form className="nx-card flex flex-wrap items-end gap-3 p-4" onSubmit={event => {
                            event.preventDefault();
                            get('/billing/reports', { preserveState: true });
                        }}>
                            <label className="grid gap-1">
                                {t('usage_report.rated_from')}
                                <input className="nx-input" type="date" required value={data.from}
                                    onChange={event => setData('from', event.target.value)} />
                            </label>
                            <label className="grid gap-1">
                                {t('usage_report.rated_to')}
                                <input className="nx-input" type="date" required min={data.from} value={data.to}
                                    onChange={event => setData('to', event.target.value)} />
                            </label>
                            <label className="grid gap-1">
                                {ar ? 'ترتيب التكلفة حسب' : 'Rank costs by'}
                                <select className="nx-select" value={data.group ?? 'destination'}
                                    onChange={event => setData('group', event.target.value as keyof typeof groups)}>
                                    {Object.entries(groups).map(([key, label]) => <option key={key} value={key}>{label}</option>)}
                                </select>
                            </label>
                            <button className="nx-btn nx-btn-primary" disabled={processing} type="submit">
                                {t('usage_report.apply')}
                            </button>
                            {(errors.from || errors.to) && <p role="alert">{t('usage_report.invalid_dates')}</p>}
                        </form>

                        {period.group === 'direction' && (
                            <section className="nx-card space-y-2 p-4">
                                <h2>{ar ? 'المكالمات المنتهية حسب تاريخ البدء' : 'Completed calls by start date'}</h2>
                                {traffic.map(row => (
                                    <p key={row.direction}>
                                        <strong>{ar ? new Map([['internal', 'داخلية'], ['outbound', 'صادرة'], ['inbound', 'واردة']]).get(row.direction) ?? row.direction : row.direction}</strong>
                                        {' · '}{row.calls} {ar ? 'مكالمة' : 'calls'} · {row.seconds} {ar ? 'ثانية فوترة في السجل' : 'CDR billable seconds'}
                                        {' · '}{row.unrated} {ar ? 'دون سجل تسعير' : 'without a charge row'}
                                    </p>
                                ))}
                                <p>{ar ? 'المبالغ أدناه حسب تاريخ التسعير.' : 'Amounts below use the rating date.'}</p>
                            </section>
                        )}
                        {summary.map(row => (
                            <section className="nx-card flex flex-wrap gap-4 p-4" key={row.currency}>
                                <strong><bdi>{row.amount} {row.currency}</bdi></strong>
                                <span>{ar ? 'الدقائق المحتسبة' : 'Billable minutes'} <bdi>{row.minutes}</bdi></span>
                                <span>{ar ? 'الفترة السابقة' : 'Previous period'} <bdi>{previous.join(' – ')}</bdi> · <bdi>{row.previous} {row.currency}</bdi></span>
                            </section>
                        ))}
                        {usage.data.length === 0 ? (
                            <p className="nx-card p-4">{t('usage_report.empty')}</p>
                        ) : (
                            <div className="nx-card overflow-x-auto">
                                <table className="w-full text-start text-sm">
                                    <thead>
                                        <tr>{(['account', 'destination', 'calls', 'billable_seconds', 'amount'] as const).map(key => (
                                            <th key={key} scope="col" className="px-4 py-3 text-start">{key === 'destination' ? groups[period.group ?? 'destination'] : t('usage_report.' + key)}</th>
                                        ))}</tr>
                                    </thead>
                                    <tbody>
                                        {usage.data.map((row, index) => (
                                            <tr key={`${index}/${row.account_id}/${row.destination}/${row.currency}`} className="border-t border-nx-border">
                                                <td className="px-4 py-3">
                                                    {row.accounts && row.accounts.length > 1
                                                        ? row.accounts.map(account => (
                                                            <div key={account.id}>
                                                                <bdi>{account.name}</bdi> · <bdi>{account.amount} {row.currency}</bdi>
                                                            </div>
                                                        ))
                                                        : <bdi>{row.account_name}</bdi>}
                                                </td>
                                                <td className="px-4 py-3"><bdi>{row.destination ?? (period.group === 'country' ? (ar ? 'غير مصنف' : 'Unclassified') : '—')}</bdi></td>
                                                <td className="px-4 py-3"><bdi>{row.calls}</bdi></td>
                                                <td className="px-4 py-3"><bdi>{row.billable_seconds}</bdi></td>
                                                <td className="px-4 py-3"><bdi>{row.amount} {row.currency}</bdi></td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}

                        <nav className="flex gap-4" aria-label={title}>
                            {usage.prev_page_url && <Link href={usage.prev_page_url}>{t('usage_report.previous')}</Link>}
                            {usage.next_page_url && <Link href={usage.next_page_url}>{t('usage_report.next')}</Link>}
                        </nav>
                    </>
                )}
            </div>
        </AppLayout>
    );
}
