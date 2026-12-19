import { useTranslation } from 'react-i18next';
import React from 'react';
import { Head, useForm, Link } from '@inertiajs/react';
import { ArrowLeft, GitBranch } from 'lucide-react';
import { Save, Plus, Trash2 } from '@/components/icons/ProductIcon';
import AppLayout from '@/layouts/AppLayout';

interface Condition { field: string; expression: string; }
interface Action { application: string; data: string; anti_action?: boolean; }
interface DialplanRule {
  id?: string; name?: string; context?: string; priority?: number;
  continue?: boolean; enabled?: boolean;
  conditions?: Condition[]; actions?: Action[];
}
interface Props { rule?: DialplanRule; }

const DialplanRuleForm: React.FC<Props> = ({ rule }) => {
  const { t } = useTranslation();
  const isEdit = Boolean(rule?.id);
  const { data, setData, post, patch, processing, errors: formErrors } = useForm({
    name:     rule?.name ?? '',
    context:  rule?.context ?? 'default',
    priority: rule?.priority ?? 100,
    continue: rule?.continue ?? false,
    enabled:  rule?.enabled ?? true,
    conditions: rule?.conditions ?? [{ field: 'destination_number', expression: '' }],
    actions: rule?.actions ?? [{ application: 'bridge', data: '' }],
  });
  const { conditions, actions } = data;

  const submit = (e: React.FormEvent) => {
    e.preventDefault();
    if (rule?.id) patch(`/pbx/dialplan-rules/${rule.id}`);
    else post('/pbx/dialplan-rules');
  };

  const addCondition = () => setData('conditions', [...conditions, { field: '', expression: '' }]);
  const removeCondition = (i: number) => setData('conditions', conditions.filter((_, idx) => idx !== i));
  const updateCondition = (i: number, key: keyof Condition, val: string) =>
    setData('conditions', conditions.map((c, idx) => idx === i ? { ...c, [key]: val } : c));
  const addAction = () => setData('actions', [...actions, { application: '', data: '' }]);
  const removeAction = (i: number) => setData('actions', actions.filter((_, idx) => idx !== i));
  const updateAction = (i: number, key: string, val: string | boolean) =>
    setData('actions', actions.map((a, idx) => idx === i ? { ...a, [key]: val } : a));

  return (
    <AppLayout title={isEdit ? t('v1_forms.edit_dialplan') : t('v1_forms.new_dialplan')}>
      <Head title={isEdit ? t('v1_forms.edit_dialplan') : t('v1_forms.new_dialplan')} />
      <div className="nx-page-header flex items-center gap-3">
        <Link href="/pbx/dialplan-rules" aria-label={t('common.back')} className="nx-btn-ghost p-1.5"><ArrowLeft aria-hidden="true" className="w-4 h-4 rtl:rotate-180" /></Link>
        <div>
          <h1 className="nx-page-title">{isEdit ? t('v1_forms.edit_dialplan') : t('v1_forms.new_dialplan')}</h1>
          <p className="nx-page-subtitle">{t('v1_forms.dialplan_description')}</p>
        </div>
      </div>
      <div className="p-4 sm:p-6 max-w-3xl nx-animate-in">
        <form onSubmit={submit} className="space-y-6">
          {(formErrors as Record<string,string>).validation && (
            <div role="alert" className="nx-error p-3 rounded border border-nx">
              {(formErrors as Record<string,string>).validation}
            </div>
          )}
          <div className="nx-card p-4 sm:p-6 space-y-4">
            <h2 className="text-sm font-semibold text-nx-primary flex items-center gap-2">
              <GitBranch className="w-4 h-4" style={{ color: 'var(--nx-green)' }} /> {t('v1_forms.dialplan_rule')}
            </h2>
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div>
                <label className="nx-label" htmlFor="dialplanrules-name">{t('v1_forms.rule_name')}</label>
                <input id="dialplanrules-name" className={`nx-input ${formErrors.name ? 'error' : ''}`} value={data.name}
                  onChange={e => setData('name', e.target.value)} placeholder="e.g. outbound-local" />
                {formErrors.name && <p role="alert" className="nx-error mt-1">{formErrors.name}</p>}
              </div>
              <div>
                <label className="nx-label" htmlFor="dialplanrules-context">{t('v1_forms.context')}</label>
                <input id="dialplanrules-context" className="nx-input font-mono" value={data.context}
                  onChange={e => setData('context', e.target.value)} placeholder="default" />
              </div>
              <div>
                <label className="nx-label" htmlFor="dialplanrules-priority">{t('v1_forms.priority')}</label>
                <input id="dialplanrules-priority" type="number" className="nx-input" value={data.priority as number}
                  onChange={e => setData('priority', parseInt(e.target.value))} />
              </div>
              <div className="flex items-end gap-4">
                <label className="flex items-center gap-2 cursor-pointer">
                  <input type="checkbox" className="nx-checkbox" checked={data.continue as boolean}
                    onChange={e => setData('continue', e.target.checked)} />
                  <span className="nx-label mb-0">{t('v1_forms.continue_matching')}</span>
                </label>
                <label className="flex items-center gap-2 cursor-pointer">
                  <input type="checkbox" className="nx-checkbox" checked={data.enabled as boolean}
                    onChange={e => setData('enabled', e.target.checked)} />
                  <span className="nx-label mb-0">{t('common.enabled')}</span>
                </label>
              </div>
            </div>
          </div>
          <div className="nx-card p-4 sm:p-6 space-y-3">
            <div className="flex items-center justify-between">
              <h2 className="text-sm font-semibold text-nx-primary">{t('v1_forms.conditions')}</h2>
              <button type="button" onClick={addCondition} className="nx-btn-ghost text-xs px-2 py-1">
                <Plus className="w-3 h-3 me-1" /> {t('v1_forms.add')}
              </button>
            </div>
            {conditions.map((c, i) => (
              <div key={i} className="grid gap-2 sm:grid-cols-[1fr_1fr_auto]">
                <input className="nx-input font-mono flex-1" value={c.field}
                  onChange={e => updateCondition(i, 'field', e.target.value)} placeholder={t('v1_forms.field')} aria-label={t('v1_forms.field')} />
                <input className="nx-input font-mono flex-1" value={c.expression}
                  onChange={e => updateCondition(i, 'expression', e.target.value)} placeholder={t('v1_forms.regex')} aria-label={t('v1_forms.regex')} />
                <button type="button" aria-label={t('v1_forms.remove_condition', { number: i + 1 })} onClick={() => removeCondition(i)} className="nx-btn-ghost p-2 text-red-400">
                  <Trash2 className="w-3.5 h-3.5" />
                </button>
              </div>
            ))}
          </div>
          <div className="nx-card p-4 sm:p-6 space-y-3">
            <div className="flex items-center justify-between">
              <h2 className="text-sm font-semibold text-nx-primary">{t('v1_forms.actions')}</h2>
              <button type="button" onClick={addAction} className="nx-btn-ghost text-xs px-2 py-1">
                <Plus className="w-3 h-3 me-1" /> {t('v1_forms.add')}
              </button>
            </div>
            {actions.map((a, i) => (
              <div key={i} className="grid items-center gap-2 sm:grid-cols-[1fr_1fr_auto_auto]">
                <input className="nx-input font-mono flex-1" value={a.application}
                  onChange={e => updateAction(i, 'application', e.target.value)} placeholder={t('v1_forms.application')} aria-label={t('v1_forms.application')} />
                <input className="nx-input font-mono flex-1" value={a.data}
                  onChange={e => updateAction(i, 'data', e.target.value)} placeholder={t('v1_forms.parameters')} aria-label={t('v1_forms.parameters')} />
                <label className="flex items-center gap-1 text-xs text-nx-muted cursor-pointer">
                  <input type="checkbox" className="nx-checkbox" checked={!!a.anti_action}
                    onChange={e => updateAction(i, 'anti_action', e.target.checked)} />
                  {t('v1_forms.anti_action')}
                </label>
                <button type="button" aria-label={t('v1_forms.remove_action', { number: i + 1 })} onClick={() => removeAction(i)} className="nx-btn-ghost p-2 text-red-400">
                  <Trash2 className="w-3.5 h-3.5" />
                </button>
              </div>
            ))}
          </div>
          <div className="flex gap-3">
            <button type="submit" disabled={processing} className="nx-btn-primary">
              <Save className="w-4 h-4" /> {processing ? t('common.loading') : t('common.save')}
            </button>
            <Link href="/pbx/dialplan-rules" className="nx-btn-ghost">{t('common.cancel')}</Link>
          </div>
        </form>
      </div>
    </AppLayout>
  );
};
export default DialplanRuleForm;
