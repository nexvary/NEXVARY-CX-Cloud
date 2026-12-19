import { Head, Link, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';

interface Extension { id: string; number: string; description: string | null }
interface Agent {
  id?: string;
  name: string;
  extension_id: string | null;
  status: 'available' | 'unavailable' | 'on_break';
  skill_level: number;
  enabled: boolean;
}

export default function AgentForm({ agent, extensions }: { agent: Agent | null; extensions: Extension[] }) {
  const { t } = useTranslation();
  const title = t(agent ? 'agents_page.edit_title' : 'agents_page.new_title');
  const { data, setData, post, patch, processing, errors } = useForm({
    name:         agent?.name         ?? '',
    extension_id: agent?.extension_id ?? '',
    status:       agent?.status       ?? 'available',
    skill_level:  agent?.skill_level  ?? 1,
    enabled:      agent?.enabled      ?? true,
  });

  const submit = (e: React.FormEvent) => {
    e.preventDefault();
    if (agent?.id) {
      patch(`/pbx/agents/${agent.id}`);
    } else {
      post('/pbx/agents');
    }
  };

  return (
    <AppLayout>
      <Head title={title} />
      <div className="p-6 max-w-lg mx-auto">
        <h1 className="text-xl font-semibold text-nx-primary mb-6">{title}</h1>
        <form onSubmit={submit} className="space-y-4">
          <div>
            <label className="nx-label" htmlFor="agent-name">{t('agents_page.name')}</label>
            <input id="agent-name" className={`nx-input ${errors.name ? 'error' : ''}`} value={data.name}
              onChange={e => setData('name', e.target.value)}/>
            {errors.name && <p className="text-red-400 text-xs mt-1">{errors.name}</p>}
          </div>

          <div>
            <label className="nx-label" htmlFor="agent-extension">{t('agents_page.extension')}</label>
            <select id="agent-extension" className="nx-input" value={data.extension_id ?? ''}
              onChange={e => setData('extension_id', e.target.value)}>
              <option value="">{t('agents_page.none')}</option>
              {extensions.map(ext => (
                <option key={ext.id} value={ext.id}>{ext.number}{ext.description ? ` — ${ext.description}` : ''}</option>
              ))}
            </select>
          </div>

          <div>
            <label className="nx-label" htmlFor="agent-status">{t('agents_page.status')}</label>
            <select id="agent-status" className="nx-input" value={data.status} onChange={e => setData('status', e.target.value as 'available' | 'unavailable' | 'on_break')}>
              <option value="available">{t('agents_page.available')}</option>
              <option value="unavailable">{t('agents_page.unavailable')}</option>
              <option value="on_break">{t('agents_page.on_break')}</option>
            </select>
          </div>

          <div>
            <label className="nx-label" htmlFor="agent-skill">{t('agents_page.skill')}</label>
            <input id="agent-skill" type="number" min="1" max="10" className="nx-input w-24" value={data.skill_level}
              onChange={e => setData('skill_level', parseInt(e.target.value))}/>
          </div>

          <label className="flex items-center gap-2 cursor-pointer">
            <input type="checkbox" checked={data.enabled} onChange={e => setData('enabled', e.target.checked)} className="rounded"/>
            <span className="text-gray-300 text-sm">{t('extensions.enabled')}</span>
          </label>

          <div className="flex gap-3 pt-2">
            <button type="submit" disabled={processing} className="nx-btn-primary px-6 py-2 text-sm">
              {t(processing ? 'agents_page.saving' : 'agents_page.save')}
            </button>
            <Link href="/pbx/agents" className="nx-btn-secondary px-6 py-2 text-sm">{t('trunk_list.cancel')}</Link>
          </div>
        </form>
      </div>
    </AppLayout>
  );
}
