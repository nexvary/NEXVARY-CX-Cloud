import React, { useState } from 'react';
import { Head, useForm, Link, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ArrowLeft } from 'lucide-react';
import { Save } from '@/components/icons/ProductIcon';
import QueueReport from './QueueReport';
import axios from 'axios';
import AppLayout from '@/layouts/AppLayout';

const strategies = ['ring-all', 'round-robin', 'least-calls', 'random', 'managed-longest-idle', 'managed-ring-all', 'managed-round-robin', 'managed-least-talk', 'managed-fewest-calls', 'managed-sequential', 'managed-random', 'managed-priority'];

interface CallQueue { record_notice?: string; overflow_type?: string; overflow_id?: string; sla_seconds?: number; estimate_seconds?: number; estimate_prompt?: string; max_waiters?: number; no_agent_seconds?: number; moh_sound?: string; welcome_sound?: string; position_sound?: string; announcement_sound?: string; id?: string; name: string; extension: string; strategy: string; timeout: number; enabled: boolean; overflow_extension?: string | null; wrap_up_seconds?: number; minimum_agent_skill?: number }
interface Props {
  recordingExtension: string | null;
  queue?: CallQueue | null;
  readonly?: boolean;
  destinations: Record<string, { id: string; name: string }[]>;
  overflowExtensions: { number: string; description: string | null }[];
  agents: { id: string; name: string; enabled: boolean; skill_level: number }[];
  tiers: Record<string, number>;
  assignedAgentIds: string[];
  callbackKey?: boolean;
  states: Record<string, string>;
  prompts: { id: string; name: string }[];
}

type Snapshot = { waiting: number; active: number; longest_seconds: number; available_agents: number; busy_agents: number; wrap_up_agents: number };

function QueueMonitor({ id }: { id: string }) {
  const { i18n } = useTranslation();
  const ar = i18n.language.startsWith('ar');
  const [snapshot, setSnapshot] = useState<Snapshot | null>();
  React.useEffect(() => {
    const controller = new AbortController();
    let timer: number;
    async function refresh() {
      if (!document.hidden) {
        try {
          const response = await axios.get<Snapshot>('/pbx/queues/' + id + '/snapshot?agents=1', {
            signal: controller.signal, timeout: 5000, headers: { Accept: 'application/json' },
          });
          const row = response.data;
          if (!controller.signal.aborted) setSnapshot([row.waiting, row.active, row.longest_seconds, row.available_agents, row.busy_agents, row.wrap_up_agents].every(n => Number.isInteger(n) && n >= 0) ? row : null);
        } catch {
          if (!controller.signal.aborted) setSnapshot(null);
        }
      }
      if (!controller.signal.aborted) timer = window.setTimeout(refresh, 6000);
    }
    void refresh();
    return () => { controller.abort(); window.clearTimeout(timer); };
  }, [id]);
  return (
    <section className="nx-card p-4">
      <h2 className="font-semibold">{ar ? 'حالة الطابور الآن' : 'Live queue'}</h2>
      {snapshot ? <dl className="grid gap-3 sm:grid-cols-3 mt-3">
        <div><dt>{ar ? 'بانتظار الإجابة' : 'Waiting'}</dt><dd>{snapshot.waiting}</dd></div>
        <div><dt>{ar ? 'مكالمات نشطة' : 'Active calls'}</dt><dd>{snapshot.active}</dd></div>
        <div><dt>{ar ? 'أطول انتظار بالثواني' : 'Longest wait (seconds)'}</dt><dd>{snapshot.longest_seconds}</dd></div>
        <div><dt>{ar ? 'وكلاء متاحون' : 'Available agents'}</dt><dd>{snapshot.available_agents}</dd></div>
        <div><dt>{ar ? 'وكلاء مشغولون' : 'Busy agents'}</dt><dd>{snapshot.busy_agents}</dd></div>
        <div><dt>{ar ? 'بعد المكالمة' : 'Wrap-up'}</dt><dd>{snapshot.wrap_up_agents}</dd></div>
      </dl> : <p role="status">{snapshot === null
        ? (ar ? 'تعذّر تحديث الحالة، ستتم إعادة المحاولة.' : 'Status unavailable. Retrying.')
        : (ar ? 'جارٍ التحديث…' : 'Loading…')}</p>}
    </section>
  );
}

const QueueForm: React.FC<Props> = ({ queue, callbackKey = false, readonly = false, recordingExtension, destinations, overflowExtensions, agents, tiers, assignedAgentIds, states, prompts }) => {
  const { t, i18n } = useTranslation();
  const ar = i18n.language.startsWith('ar');
  const isEdit = Boolean(queue?.id);
  const title = t(readonly ? 'queue_page.view' : isEdit ? 'queue_page.edit' : 'queue_page.create');
  const [presencePending, setPresencePending] = useState(false);
  const [presenceFailed, setPresenceFailed] = useState(false);
  const { data, setData, post, patch, processing, errors } = useForm({
    name: queue?.name ?? '',
    extension: queue?.extension ?? '',
    strategy: queue?.strategy ?? 'ring-all',
    max_waiters: queue?.max_waiters ?? 0,
    no_agent_seconds: queue?.no_agent_seconds ?? 0,
    moh_sound: queue?.moh_sound ?? '',
    callback_key: callbackKey,
    welcome_sound: queue?.welcome_sound ?? '',
    position_sound: queue?.position_sound ?? '',
    announcement_sound: queue?.announcement_sound ?? '',
    timeout: queue?.timeout ?? 60,
    enabled: queue?.enabled ?? true,
    record_notice: recordingExtension && queue?.record_notice === recordingExtension ? recordingExtension : '',
    overflow_type: queue?.overflow_type ?? 'extension',
    overflow_id: queue?.overflow_id ?? '',
    sla_seconds: queue?.sla_seconds ?? 20,
    estimate_seconds: queue?.estimate_seconds ?? 0,
    estimate_prompt: queue?.estimate_prompt ?? '',
    overflow_extension: queue?.overflow_extension ?? '',
    agent_ids: assignedAgentIds,
    tiers: { ...tiers },
    wrap_up_seconds: queue?.wrap_up_seconds ?? 5,
    minimum_agent_skill: queue?.minimum_agent_skill ?? 1,
  });

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    if (readonly) return;
    if (isEdit) patch(`/pbx/queues/${queue!.id}`);
    else post('/pbx/queues');
  };

  async function changeAvailability(agentId: string, state: string) {
    if (!queue?.id || presencePending) return;
    setPresencePending(true);
    setPresenceFailed(false);
    try {
      await axios.patch(`/pbx/queues/${queue.id}/agents/${agentId}/availability`, { available: state === 'available', state }, {
        headers: { Accept: 'application/json' },
      });
      router.reload({ only: ['states'], onFinish: () => setPresencePending(false) });
    } catch {
      setPresenceFailed(true);
      setPresencePending(false);
    }
  }

  return (
    <AppLayout title={title}>
      <Head title={title} />
      <div className="p-4 sm:p-6 max-w-2xl space-y-6">
        <div className="flex items-center gap-3">
          <Link href="/pbx/queues" className="nx-btn-ghost p-1.5" aria-label={t('queue_page.back')}>
            <ArrowLeft className="w-4 h-4 rtl:rotate-180" />
          </Link>
          <h1 className="text-xl font-bold" style={{ color: 'var(--nx-silver)' }}>
            {title}
          </h1>
        </div>

        {queue?.id && queue.enabled && queue.strategy.startsWith('managed-') && <QueueMonitor key={queue.id} id={queue.id} />}
        {queue?.id && queue.enabled && queue.strategy.startsWith('managed-') && <QueueReport key={queue.id} id={queue.id} readonly={readonly} />}
        <form onSubmit={handleSubmit} className="nx-card p-6 space-y-5">
          <fieldset disabled={readonly} className="space-y-5">
          <div className="grid gap-4 sm:grid-cols-2">
            <div>
              <label className="nx-label" htmlFor="queue-name">{t('queue_page.name')}</label>
              <input id="queue-name" className="nx-input" value={data.name} onChange={e => setData('name', e.target.value)} required />
              {errors.name && <p className="nx-error">{errors.name}</p>}
            </div>
            <div>
              <label className="nx-label" htmlFor="queue-extension">{t('queue_page.extension')}</label>
              <input id="queue-extension" className="nx-input font-mono" value={data.extension} onChange={e => setData('extension', e.target.value)} />
              {errors.extension && <p className="nx-error">{errors.extension}</p>}
            </div>
          </div>

          <div className="grid gap-4 sm:grid-cols-2">
            <div>
              <label className="nx-label" htmlFor="queue-strategy">{t('management.queue_strategy_setting')}</label>
              <select id="queue-strategy" className="nx-select" aria-describedby="queue-engine" value={data.strategy} onChange={e => setData({ ...data, strategy: e.target.value, callback_key: e.target.value.startsWith('managed-') && data.callback_key })}>
                {!strategies.includes(data.strategy) && <option value={data.strategy}>{data.strategy}</option>}
                {strategies.map(strategy =>
                  <option key={strategy} value={strategy}>{t('queue_page.strategy.' + strategy)}</option>)}
              </select>
              <p id="queue-engine" className="mt-1 text-xs text-nx-muted">
                {t(data.strategy.startsWith('managed-') ? 'management.queue_managed_engine' : 'management.queue_strategy_engine')}
              </p>
            </div>
            <div>
              <label className="nx-label" htmlFor="queue-timeout">{t('queue_page.timeout')}</label>
              <input id="queue-timeout" type="number" className="nx-input" value={data.timeout}
                     onChange={e => setData('timeout', Number(e.target.value))} min={30} max={3600} required />
              {errors.timeout && <p role="alert" className="nx-error">{errors.timeout}</p>}
            </div>
          </div>

          {data.strategy.startsWith('managed-') && (
            <label className="nx-label">
              {t('management.queue_wrap_up')}
              <input className="nx-input" type="number" min={0} max={3600} required value={data.wrap_up_seconds}
                onChange={event => setData('wrap_up_seconds', Number(event.target.value))} />
              {errors.wrap_up_seconds && <p role="alert" className="nx-error">{errors.wrap_up_seconds}</p>}
            </label>
          )}

          {data.strategy.startsWith('managed-') && (
            <label className="nx-label">
              {t('management.queue_minimum_agent_skill')}
              <input className="nx-input" type="number" min={1} max={10} value={data.minimum_agent_skill}
                onChange={event => setData('minimum_agent_skill', Number(event.target.value))} />
              {errors.minimum_agent_skill && <p role="alert" className="nx-error">{errors.minimum_agent_skill}</p>}
            </label>
          )}

          <div>
            <label htmlFor="queue-overflow" className="nx-label">{t('management.queue_overflow')}</label>
            <select className="nx-input" aria-label={t('management.queue_overflow')} value={data.overflow_type}
              onChange={e => setData({ ...data, overflow_type: e.target.value, overflow_id: '', overflow_extension: '' })}>
              <option value="extension">{ar ? 'امتداد' : 'Extension'}</option>
              <option value="voicemail">{ar ? 'بريد صوتي' : 'Voicemail'}</option>
              <option value="queue">{ar ? 'طابور' : 'Queue'}</option>
              <option value="ivr">{ar ? 'رد آلي' : 'IVR'}</option>
            </select>
            {destinations[data.overflow_type] ? <select id="queue-overflow" required className="nx-input" value={data.overflow_id}
              onChange={e => setData('overflow_id', e.target.value)}>
              <option value="">—</option>
              {destinations[data.overflow_type].map(d => <option key={d.id} value={d.id}>{d.name}</option>)}
            </select> : <select id="queue-overflow" className="nx-input" value={data.overflow_extension}
                    onChange={event => setData('overflow_extension', event.target.value)}>
              <option value="">{t('management.queue_overflow_none')}</option>
              {data.overflow_extension && !overflowExtensions.some(endpoint => endpoint.number === data.overflow_extension) &&
                <option value={data.overflow_extension}>{t('ivr_editor.unavailable')}</option>}
              {overflowExtensions.map(endpoint => <option key={endpoint.number} value={endpoint.number}>
                {endpoint.number}{endpoint.description ? ` — ${endpoint.description}` : ''}
              </option>)}
            </select>}
            {errors.overflow_id && <p role="alert">{errors.overflow_id}</p>}
            {errors.overflow_extension && <p role="alert" className="nx-error">{errors.overflow_extension}</p>}
          </div>

          <fieldset className="space-y-2">
            <legend className="nx-label">{t('management.queue_agents')}</legend>
            {agents.length === 0 && <p className="text-sm text-nx-muted">{t('management.queue_agents_empty')}</p>}
            <div className="grid gap-2 sm:grid-cols-2">
              {agents.map(agent => (
                <div key={agent.id}><label className="flex items-center gap-2 text-sm">
                  <input type="checkbox" checked={data.agent_ids.includes(agent.id)} onChange={event => {
                    const selected = event.target.checked
                      ? [...data.agent_ids, agent.id]
                      : data.agent_ids.filter(id => id !== agent.id);
                    setData('agent_ids', selected);
                  }} />
                  <span>{agent.name}{!agent.enabled && ` · ${t('management.queue_agent_disabled')}`}</span>
                </label>
                {data.strategy === 'managed-priority' && data.agent_ids.includes(agent.id) && (
                  <label className="text-sm">
                    {i18n.language.startsWith('ar') ? 'مستوى الأولوية (١ أولًا)' : 'Priority tier (1 first)'}
                    <select className="nx-select" value={data.tiers[agent.id] ?? 1}
                      onChange={e => setData('tiers', { ...data.tiers, [agent.id]: Number(e.target.value) })}>
                      {Array.from({ length: 10 }, (_, n) => <option key={n} value={n + 1}>{n + 1}</option>)}
                    </select>
                  </label>
                )}</div>
              ))}
            </div>
            {Object.entries(errors).filter(([key]) => key === 'agent_ids' || key.startsWith('agent_ids.'))
              .map(([key, error]) => <p key={key} role="alert" className="nx-error">{error}</p>)}
          </fieldset>

          <div className="flex items-center gap-2">
            <input type="checkbox" id="enabled" checked={data.enabled}
                   onChange={e => setData('enabled', e.target.checked)} className="rounded" />
            <label htmlFor="enabled" className="text-sm" style={{ color: 'var(--nx-silver)' }}>{t('queue_page.enabled')}</label>
          </div>

          <label className="nx-label">{ar ? 'موسيقى الانتظار' : 'Hold music'}
            <input className="nx-input" dir="ltr" placeholder="local_stream://default" value={data.moh_sound} onChange={e => setData('moh_sound', e.target.value)} />
            {errors.moh_sound}
          </label>
          {data.strategy.startsWith('managed-') && <div className="grid gap-4 sm:grid-cols-2">
            {(['max_waiters', 'no_agent_seconds'] as const).map(key => <label className="nx-label" key={key}>
              {key === 'max_waiters' ? (ar ? 'حد الانتظار (٠ بلا حد)' : 'Waiting limit (0 unlimited)') :
                (ar ? 'مهلة غياب الموظفين بالثواني (٠ تعطيل)' : 'No-agent timeout in seconds (0 off)')}
              <input className="nx-input" type="number" min={0} max={key === 'max_waiters' ? 1000 : 3600}
                value={data[key]} onChange={e => setData(key, Number(e.target.value))} />
              {errors[key]}
            </label>)}
            {recordingExtension && <label className="flex items-center gap-2">
              <input type="checkbox" checked={!!data.record_notice} onChange={e => setData('record_notice', e.target.checked ? recordingExtension : '')} />
              {ar ? 'طلب موافقة الطرفين لتسجيل الوارد للامتداد المحدد في سياسة التسجيل فقط' : 'Ask both parties to record inbound calls to the policy extension only'}
            </label>}
            <label className="nx-label">{ar ? 'مهلة الرد لمستوى الخدمة (ثانية)' : 'SLA answer target (s)'}
              <input className="nx-input" type="number" min="1" max="3600" value={data.sla_seconds} onChange={e => setData('sla_seconds', +e.target.value)} />
            </label>
            <label className="nx-label">{ar ? 'تقدير الثواني لكل مرتبة (صفر للتعطيل)' : 'Estimated seconds per position (0 disables)'}
              <input className="nx-input" type="number" min="0" max="3600" value={data.estimate_seconds} onChange={e => setData('estimate_seconds', +e.target.value)} />
            </label>
            <label className="flex items-center gap-2 sm:col-span-2">
              <input type="checkbox" checked={data.callback_key} onChange={e => setData('callback_key', e.target.checked)} />
              {ar ? 'السماح بطلب معاودة الاتصال بزر 9 أثناء الانتظار. يلزم ترحيب يوضح أن الطلب ينهي الانتظار ويحتاج رقمًا ظاهرًا. المتابعة يدوية.'
                : 'Allow 9 while waiting to request a manual callback. Select a welcome clip explaining that this ends the wait and requires a visible phone number.'}
            </label>
            {errors.callback_key && <p role="alert">{errors.callback_key}</p>}
            {(['welcome_sound', 'announcement_sound', 'position_sound', 'estimate_prompt'] as const).map((key, index) => <label className="nx-label" key={key}>
              {(ar ? ['الترحيب', 'رسالة كل ٣٠ ثانية', 'مقدمة ترتيب الدخول', 'مقدمة تقدير الانتظار بالثواني'] :
                ['Welcome', 'Message every 30s', 'Entry position prompt', 'Estimated seconds prompt'])[index]}
              <select className="nx-input" value={data[key]} onChange={e => setData(key, e.target.value)}>
                <option value="">{ar ? 'معطل' : 'Off'}</option>
                {prompts.map(prompt => <option key={prompt.id} value={prompt.id}>{prompt.name}</option>)}
              </select>
              {key === 'position_sound' && data[key] && <span className="block text-xs">
                {ar ? 'لنطق الأرقام بالعربية، أضف عشرة تسجيلات باسم المقدمة متبوعًا بمسافة ورقم من 0 إلى 9. النطق الافتراضي بالإنجليزية.' :
                  'For localized digits, add ten recordings named after this prompt followed by a space and 0 through 9. Default voice is English.'}
              </span>}
              {errors[key]}
            </label>)}
          </div>}
          </fieldset>
          <div className="flex gap-3 pt-2">
            {!readonly && <button type="submit" disabled={processing} className="nx-btn-primary gap-2">
              <Save className="w-4 h-4" />{t(processing ? 'agents_page.saving' : 'agents_page.save')}
            </button>}
            <Link href="/pbx/queues" className="nx-btn-ghost">{t(readonly ? 'queue_page.back' : 'common.cancel')}</Link>
          </div>
        </form>
        {queue?.id && queue.enabled && queue.strategy.startsWith('managed-') && !readonly && (
          <section className="nx-card space-y-3 p-6" aria-busy={presencePending}>
            <h2 className="nx-label">{t('management.queue_presence')}</h2>
            {presenceFailed && <p role="alert" className="nx-error">{t('queue_page.presence_failed')}</p>}
            {agents.filter(agent => assignedAgentIds.includes(agent.id)).map(agent => {
              const meetsSkill = agent.skill_level >= (queue.minimum_agent_skill ?? 1);
              return (
                <label className="flex items-center gap-2 text-sm" key={agent.id}>
                  <select className="nx-input" disabled={presencePending} value={states[agent.id] ?? 'logged_out'}
                    onChange={event => void changeAvailability(agent.id, event.target.value)}>
                    <option value="available" disabled={!agent.enabled || !meetsSkill}>{ar ? 'متاح' : 'Available'}</option>
                    <option value="busy">{ar ? 'مشغول' : 'Busy'}</option>
                    <option value="paused">{ar ? 'متوقف مؤقتًا' : 'Paused'}</option>
                    <option value="break">{ar ? 'استراحة' : 'On break'}</option>
                    <option value="logged_out">{ar ? 'غير متصل' : 'Offline'}</option>
                  </select>
                  {agent.name}{!meetsSkill && ` · ${t('management.queue_skill_unmet')}`}
                </label>
              );
            })}
          </section>
        )}
      </div>
    </AppLayout>
  );
};

export default QueueForm;
