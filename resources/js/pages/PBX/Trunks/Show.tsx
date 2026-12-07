import { Head, Link } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';

interface Props {
    trunk: { id: string; name: string; enabled: boolean; sip_host: string; sip_port: number };
    state: string | null;
    health: 'disconnected' | 'failed' | 'reconnecting' | 'degraded' | 'connected' | 'unavailable' | null;
    reachability: 'UP' | 'DOWN' | null;
    metrics: {
        from: string;
        until: string;
        calls: number;
        answered: number;
        last_answered: string | null;
        failed: number;
        last_failure: { cause: string; at: string } | null;
        billable_seconds: number;
        charges: { currency: string; amount: string }[];
    } | null;
}

export default function TrunkStatistics({ trunk, state, reachability, health, metrics }: Props) {
    const { t, i18n } = useTranslation();
    const date = new Intl.DateTimeFormat(i18n.language, { dateStyle: 'medium', timeStyle: 'short', timeZone: 'UTC' });
    const count = new Intl.NumberFormat(i18n.language);

    return (
        <AppLayout title={trunk.name}>
            <Head title={trunk.name} />
            <div className="nx-page-header">
                <Link href="/pbx/trunks" className="text-sm text-nx-secondary underline">{t('trunk_list.back')}</Link>
                <h1 className="nx-page-title mt-2">{trunk.name}</h1>
                <p className="nx-page-subtitle break-all"><bdi>{trunk.sip_host}:{trunk.sip_port}</bdi></p>
            </div>
            <div className="p-4 sm:p-6">
                <h2 className="text-lg font-semibold">{t('trunk_list.statistics')}</h2>
                {metrics === null ? <p className="mt-4 text-nx-secondary">{t('trunk_list.organization_required')}</p> : <>
                    <p className="mb-4 flex flex-wrap items-center gap-x-2 text-sm text-nx-secondary">
                        <time dateTime={metrics.from}><bdi>{date.format(new Date(metrics.from))}</bdi></time>
                        <span aria-hidden="true">–</span>
                        <time dateTime={metrics.until}><bdi>{date.format(new Date(metrics.until))}</bdi></time>
                        <span>UTC</span>
                    </p>
                    <dl className="nx-card grid gap-4 p-4 sm:grid-cols-2">
                        <div><dt>{t('trunk_list.administrative_state')}</dt><dd>{t(trunk.enabled ? 'extensions.enabled' : 'extensions.disabled')}</dd></div>
                        <div><dt>{t('trunk_list.gateway_health')}</dt><dd>{t('trunk_list.health_' + (health ?? 'unavailable'))}</dd></div>
                        <div><dt>{t('trunk_list.observed_state')}</dt><dd><bdi>{state ?? t('trunk_list.state_unavailable')}</bdi></dd></div>
                        <div>
                            <dt>{t('trunk_list.observed_reachability')}</dt>
                            <dd>{t(reachability === 'UP' ? 'trunk_list.reachable' : reachability === 'DOWN' ? 'trunk_list.unreachable' : 'trunk_list.state_unavailable')}</dd>
                        </div>
                        <div><dt>{t('trunk_list.completed')}</dt><dd>{count.format(metrics.calls)}</dd></div>
                        <div><dt>{t('trunk_list.answered')}</dt><dd>{count.format(metrics.answered)}</dd></div>
                        <div><dt>{t('trunk_list.last_answered')}</dt><dd>
                            {metrics.last_answered ? <time dateTime={metrics.last_answered}><bdi>{date.format(new Date(metrics.last_answered))} UTC</bdi></time> : t('trunk_list.state_unavailable')}
                        </dd></div>
                        <div><dt>{t('trunk_list.technical_failures')}</dt><dd>{count.format(metrics.failed)}</dd></div>
                        {metrics.last_failure && <div><dt>{t('trunk_list.last_failure')}</dt><dd>
                            <bdi>{metrics.last_failure.cause}</bdi> · <time dateTime={metrics.last_failure.at}><bdi>{date.format(new Date(metrics.last_failure.at))} UTC</bdi></time>
                        </dd></div>}
                        <div><dt>{t('trunk_list.billable_seconds')}</dt><dd>{count.format(metrics.billable_seconds)}</dd></div>
                        <div>
                            <dt>{t('trunk_list.charges')}</dt>
                            {metrics.charges.length === 0 ? <dd>{t('trunk_list.no_charges')}</dd> : (
                                <dd><ul>{metrics.charges.map(charge => (
                                    <li key={charge.currency}><bdi>{charge.amount} {charge.currency}</bdi></li>
                                ))}</ul></dd>
                            )}
                        </div>
                        <div><dt>{t('trunk_list.media_quality')}</dt><dd>{t('trunk_list.no_quality')}</dd></div>
                    </dl>
                </>}
            </div>
        </AppLayout>
    );
}
