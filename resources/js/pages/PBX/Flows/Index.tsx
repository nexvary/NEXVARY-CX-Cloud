import { Head } from '@inertiajs/react';
import axios from 'axios';
import { ArrowDownRight } from 'lucide-react';
import { Plus } from '@/components/icons/ProductIcon';
import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';
import FlowCanvas, { portsOf, positionOf } from './FlowCanvas';
import type { FlowEdge, FlowGraph, FlowNode, FlowNodeType } from './FlowCanvas';

interface DraftSummary { id: string; name: string; draft_version: number }
interface Draft extends DraftSummary { draft: FlowGraph; applied_version: number | null; draft_reviewed: boolean }
interface ResultPage<T> { data: T[]; current_page: number; last_page: number }
interface Resource { id: string; label: string }
interface Revision { version: number; name: string; graph: FlowGraph; was_published?: boolean }
interface Publication { version: number; rollback: boolean; operation: string }
interface Preview { path: string[]; destination: FlowNodeType; resource: string | null }
const API = '/pbx/flow-data';
const nodeTypes: FlowNodeType[] = ['extension', 'voicemail', 'announcement', 'fax', 'ivr', 'ring_group', 'queue', 'schedule', 'hangup'];
const resourceTypes = new Set<FlowNodeType>(['extension', 'voicemail', 'announcement', 'fax', 'ivr', 'ring_group', 'queue', 'schedule']);

function apiErrors(error: unknown, fallback: string): string[] {
  if (axios.isAxiosError<{ errors?: Record<string, string[]> }>(error)) {
    const validation = error.response?.data?.errors;
    if (validation) return Object.values(validation).flat();
  }
  return [fallback];
}

export default function FlowsIndex({ publicationCodeRequired }: { publicationCodeRequired: boolean }) {
  const { t } = useTranslation();
  const [listing, setListing] = useState<ResultPage<DraftSummary>>();
  const [page, setPage] = useState(1);
  const [reload, setReload] = useState(0);
  const [opened, setOpened] = useState('');
  const [name, setName] = useState('');
  const [pending, setPending] = useState(false);
  const [loadError, setLoadError] = useState(false);
  const [createError, setCreateError] = useState<string[]>([]);

  useEffect(() => {
    if (opened) return;
    const request = new AbortController();
    axios.get<ResultPage<DraftSummary>>(API, { params: { page }, signal: request.signal })
      .then(({ data }) => { setListing(data); setLoadError(false); })
      .catch(error => { if (!axios.isCancel(error)) setLoadError(true); });
    return () => request.abort();
  }, [opened, page, reload]);

  async function create(event: FormEvent) {
    event.preventDefault();
    setPending(true);
    setCreateError([]);
    try {
      const { data } = await axios.post<Draft>(API, { name });
      setName('');
      setOpened(data.id);
    } catch (error) {
      setCreateError(apiErrors(error, t('pbx_flow.save_error')));
    } finally {
      setPending(false);
    }
  }

  return (
    <AppLayout title={t('pbx_flow.title')}>
      <Head title={t('pbx_flow.title')} />
      <header className="nx-page-header"><h1 className="nx-page-title">{t('pbx_flow.title')}</h1></header>
      {opened ? <FlowEditor key={opened} id={opened} publicationCodeRequired={publicationCodeRequired} onBack={() => setOpened('')} /> : (
        <div className="mx-auto max-w-4xl space-y-5 p-4 md:p-6">
          <form className="nx-card space-y-3 p-5" onSubmit={create}>
            <h2 className="font-semibold">{t('pbx_flow.new')}</h2>
            <label className="grid gap-1">
              {t('pbx_flow.name')}
              <input dir="auto" className="nx-input" maxLength={128} required value={name} onChange={event => setName(event.target.value)} />
            </label>
            <button className="nx-btn-primary" disabled={pending}><Plus className="h-4 w-4" />{t('pbx_flow.create')}</button>
            {createError.length > 0 && <Errors messages={createError} />}
          </form>
          <section className="nx-card space-y-3 p-5" aria-label={t('pbx_flow.drafts')}>
            <h2 className="font-semibold">{t('pbx_flow.drafts')}</h2>
            {loadError && <>
              <Errors messages={[t('pbx_flow.load_error')]} />
              <button className="nx-btn-secondary" type="button" onClick={() => { setLoadError(false); setReload(value => value + 1); }}>
                {t('pbx_flow.retry')}
              </button>
            </>}
            {!loadError && listing?.current_page !== page && <p role="status">{t('pbx_flow.loading')}</p>}
            {!loadError && listing?.current_page === page && <>
              {listing.data.length === 0 && <p>{t('pbx_flow.empty')}</p>}
              <ul className="divide-y divide-nx">
                {listing.data.map(flow => <li key={flow.id}>
                  <button type="button" className="flex w-full items-center justify-between gap-3 rounded px-2 py-3 text-start hover:bg-[var(--nx-bg-card-hover)]" onClick={() => setOpened(flow.id)}>
                    <span dir="auto" className="break-all font-medium">{flow.name}</span>
                    <ArrowDownRight className="h-4 w-4 shrink-0 rtl:rotate-90" aria-hidden />
                  </button>
                </li>)}
              </ul>
              <Pagination value={listing} onPage={setPage} />
            </>}
          </section>
        </div>
      )}
    </AppLayout>
  );
}

function FlowEditor({ id, publicationCodeRequired, onBack }: { id: string; publicationCodeRequired: boolean; onBack: () => void }) {
  const { t } = useTranslation();
  const [saved, setSaved] = useState<Draft>();
  const [graph, setGraph] = useState<FlowGraph>();
  const [name, setName] = useState('');
  const [selected, setSelected] = useState('');
  const [type, setType] = useState<FlowNodeType>('extension');
  const [labels, setLabels] = useState<Record<string, string>>({});
  const [pending, setPending] = useState(false);
  const [loadFailed, setLoadFailed] = useState(false);
  const [messages, setMessages] = useState<string[]>([]);
  const [notice, setNotice] = useState('');
  const [publication, setPublication] = useState<Publication>();
  const [revisions, setRevisions] = useState<ResultPage<Omit<Revision, 'graph'>>>();
  const [arrival, setArrival] = useState('');
  const [preview, setPreview] = useState<Preview>();
  const [reload, setReload] = useState(0);
  const url = `${API}/${id}`;
  const node = graph?.nodes.find(item => item.id === selected);
  const dirty = saved !== undefined && (name !== saved.name || graph !== saved.draft);

  useEffect(() => {
    const request = new AbortController();
    axios.get<Draft>(url, { signal: request.signal }).then(({ data }) => {
      setLoadFailed(false);
      setSaved(data);
      setGraph(data.draft);
      setName(data.name);
      setSelected(data.draft.start);
    }).catch(error => { if (!axios.isCancel(error)) setLoadFailed(true); });
    return () => request.abort();
  }, [reload, url]);

  function edit(id: string, change: Partial<FlowNode>) {
    setGraph(current => current && { ...current, nodes: current.nodes.map(item => item.id === id ? { ...item, ...change } : item) });
    setNotice('');
    setPreview(undefined);
  }

  function connect(id: string, edge: FlowEdge, target: string) {
    edit(id, { [edge]: target });
  }

  function addNode() {
    if (!graph || graph.nodes.length >= 64) return;
    const id = `node-${crypto.randomUUID().slice(0, 12)}`;
    const item: FlowNode = { type, id };
    setGraph({ ...graph, nodes: [...graph.nodes, { ...item, ...positionOf(item, graph.nodes.length) }] });
    setSelected(id);
    setNotice('');
    setPreview(undefined);
  }

  function removeNode(id: string) {
    if (!graph || id === graph.start) return;
    setGraph({ ...graph, nodes: graph.nodes.filter(item => item.id !== id).map(item => ({
      ...item, ...(item.next === id ? { next: undefined } : {}), ...(item.otherwise === id ? { otherwise: undefined } : {}),
    })) });
    setSelected(graph.start);
    setNotice('');
    setPreview(undefined);
  }

  function applyTemplate(schedule: boolean) {
    const next = schedule ? 'hours' : 'staff';
    const nodes: FlowNode[] = [
      { id: 'start', type: 'trigger', next, x: 32, y: 70 },
      ...(schedule ? [{ id: 'hours', type: 'schedule' as const, next: 'staff', otherwise: 'end', x: 230, y: 70 }] : []),
      { id: 'staff', type: 'extension', x: schedule ? 428 : 230, y: 35 },
      ...(schedule ? [{ id: 'end', type: 'hangup' as const, x: 428, y: 156 }] : []),
    ];
    setGraph({ version: 1, start: 'start', nodes });
    setSelected(schedule ? 'hours' : 'staff');
    setNotice('');
    setPreview(undefined);
  }

  async function action(work: () => Promise<void>, fallback: string) {
    setMessages([]);
    setNotice('');
    setPending(true);
    try { await work(); }
    catch (error) {
      const stale = axios.isAxiosError(error) && error.response?.status === 409;
      setMessages(apiErrors(error, t(stale ? 'pbx_flow.conflict' : fallback)));
    } finally { setPending(false); }
  }

  function save(event: FormEvent) {
    event.preventDefault();
    if (!saved || !graph || pending) return;
    void action(async () => {
      const { data } = await axios.patch<Draft>(url, { version: saved.draft_version, name, graph });
      setSaved(data);
      setGraph(data.draft);
      setName(data.name);
      setNotice(t('pbx_flow.saved'));
    }, 'pbx_flow.save_error');
  }

  async function loadHistory(page = 1) {
    const { data } = await axios.get<ResultPage<Omit<Revision, 'graph'>>>(`${url}/revisions`, { params: { page } });
    setRevisions(data);
  }

  function requestPublication(version: number, rollback: boolean) {
    setMessages([]);
    setNotice('');
    setPublication({ version, rollback, operation: crypto.randomUUID() });
  }

  function submitPublication(password: string, code: string) {
    if (!publication || pending || dirty) return;
    void action(async () => {
      const { data } = await axios.post<{ version: number }>(`${url}/publication`, {
        ...publication, current_password: password, code: code || null,
      });
      setSaved(current => current && { ...current, applied_version: data.version });
      setPublication(undefined);
      setNotice(t(publication.rollback ? 'pbx_flow.rolled_back' : 'pbx_flow.published'));
      await loadHistory().catch(() => setMessages([t('pbx_flow.load_error')]));
    }, 'pbx_flow.publication_error');
  }

  const canUseTemplate = graph?.nodes.length === 2 && graph.nodes.every(item => ['trigger', 'hangup'].includes(item.type));
  const branchOptions = graph?.nodes.filter(item => item.id !== node?.id && item.id !== graph.start) ?? [];
  return (
    <div className="min-w-0 space-y-5 p-4 md:p-6">
      <button className="nx-btn-secondary" type="button" disabled={pending} onClick={onBack}>{t('pbx_flow.back')}</button>
      {messages.length > 0 && <Errors messages={messages} />}
      {notice && <p role="status">{notice}</p>}
      {(!saved || !graph) ? (loadFailed ? <>
        <Errors messages={[t('pbx_flow.load_error')]} />
        <button className="nx-btn-secondary" type="button" onClick={() => { setLoadFailed(false); setReload(value => value + 1); }}>{t('pbx_flow.retry')}</button>
      </>
        : <p role="status">{t('pbx_flow.loading')}</p>) : <>
        <form className="nx-card flex flex-wrap items-end gap-3 p-4" onSubmit={save}>
          <label className="grid min-w-0 grow gap-1">
            {t('pbx_flow.name')}
            <input dir="auto" required maxLength={128} className="nx-input" disabled={pending} value={name} onChange={event => setName(event.target.value)} />
          </label>
          <button className="nx-btn-primary" disabled={!dirty || pending}>{t('pbx_flow.save')}</button>
        </form>
        <div className="grid min-w-0 gap-4 xl:grid-cols-[minmax(0,1fr)_18rem]">
          <section className="min-w-0 space-y-3">
            <div className="flex flex-wrap items-end gap-2">
              <label className="grid grow gap-1 sm:grow-0">
                {t('pbx_flow.node_type')}
                <select className="nx-input" aria-label={t('pbx_flow.node_type')} value={type} onChange={event => setType(event.target.value as FlowNodeType)}>
                  {nodeTypes.map(item => <option key={item} value={item}>{t(`pbx_flow.node_${item}`)}</option>)}
                </select>
              </label>
              <button className="nx-btn-secondary" type="button" disabled={pending || graph.nodes.length >= 64} onClick={addNode}><Plus className="h-4 w-4" />{t('pbx_flow.add_node')}</button>
            </div>
            {canUseTemplate && <div className="flex flex-wrap gap-2">
              <button className="nx-btn-secondary" type="button" disabled={pending} onClick={() => applyTemplate(false)}>{t('pbx_flow.template_direct')}</button>
              <button className="nx-btn-secondary" type="button" disabled={pending} onClick={() => applyTemplate(true)}>{t('pbx_flow.template_hours')}</button>
            </div>}
            <FlowCanvas disabled={pending} nodes={graph.nodes} selected={selected} labels={labels} onSelect={setSelected}
              onMove={(id, point) => edit(id, point)} onConnect={connect} />
          </section>
          {node && <aside className="nx-card min-w-0 space-y-3 p-4" aria-label={t('pbx_flow.selected_node')}>
            <h2 className="font-semibold">{t(`pbx_flow.node_${node.type}`)}</h2>
            {resourceTypes.has(node.type) && <ResourceChooser key={node.id} type={node.type} disabled={pending} value={node.resource ?? ''} labels={labels}
              onLabel={(resource) => setLabels(current => ({ ...current, [resource.id]: resource.label }))}
              onChange={value => edit(node.id, { resource: value })} />}
            {portsOf(node).map(edge => <div key={edge} className="grid gap-1">
              <label htmlFor={`builder-edge-${edge}`}>{t(`pbx_flow.edge_${edge}`)}</label>
              <select id={`builder-edge-${edge}`} className="nx-input" disabled={pending} value={node[edge] ?? ''} onChange={event => connect(node.id, edge, event.target.value)}>
                <option value="">{t('pbx_flow.choose_node')}</option>
                {branchOptions.map(item => <option key={item.id} value={item.id}>{t(`pbx_flow.node_${item.type}`)} · {labels[item.resource ?? ''] ?? item.id}</option>)}
              </select>
            </div>)}
            {node.id !== graph.start && <button className="nx-btn-secondary" type="button" disabled={pending} onClick={() => removeNode(node.id)}>{t('pbx_flow.remove_node')}</button>}
          </aside>}
        </div>
        <div className="grid gap-4 lg:grid-cols-2">
          <section className="nx-card space-y-3 p-4">
            <h2 className="font-semibold">{t('pbx_flow.preview')}</h2>
            <label className="grid gap-1">
              {t('pbx_flow.arrival')}
              <input className="nx-input" type="datetime-local" value={arrival} onChange={event => { setPreview(undefined); setArrival(event.target.value); }} />
            </label>
            <button className="nx-btn-secondary" type="button" disabled={pending || dirty} onClick={() => void action(async () => {
              const { data } = await axios.post<Preview>(`${url}/preview`, { arrival: arrival ? new Date(arrival).toISOString() : null });
              setPreview(data);
            }, 'pbx_flow.preview_error')}>{t('pbx_flow.simulate')}</button>
            {preview && <div role="status">
              <p>{t('pbx_flow.destination')} {t(`pbx_flow.node_${preview.destination}`)}</p>
              <ol className="mt-2 flex flex-wrap gap-2" aria-label={t('pbx_flow.path')}>
                {preview.path.map(id => <li key={id} className="rounded border border-nx px-2 py-1" dir="ltr">{id}</li>)}
              </ol>
            </div>}
          </section>
          <section className="nx-card space-y-3 p-4">
            <h2 className="font-semibold">{t('pbx_flow.revisions')}</h2>
            <p>{saved.applied_version === null ? t('pbx_flow.no_publication') : t('pbx_flow.applied_version', { number: saved.applied_version })}</p>
            {publication && <PublicationForm key={publication.operation} request={publication} needsCode={publicationCodeRequired}
              pending={pending} dirty={dirty} onCancel={() => setPublication(undefined)} onSubmit={submitPublication} />}

            <div className="flex flex-wrap gap-2">
              <button type="button" className="nx-btn-secondary" disabled={pending} onClick={() => void action(() => loadHistory(), 'pbx_flow.load_error')}>{t('pbx_flow.open_history')}</button>
              <button type="button" className="nx-btn-primary" disabled={pending || dirty || !saved.draft_reviewed}
                onClick={() => requestPublication(saved.draft_version, false)}>{t('pbx_flow.publish')}</button>
              <button type="button" className="nx-btn-secondary" disabled={pending || dirty} onClick={() => void action(async () => {
                await axios.post(`${url}/revisions`, { version: saved.draft_version });
                setSaved(current => current && { ...current, draft_reviewed: true });
                setNotice(t('pbx_flow.revision_saved'));
                await loadHistory().catch(() => setMessages([t('pbx_flow.load_error')]));
              }, 'pbx_flow.save_error')}>{t('pbx_flow.save_revision')}</button>
            </div>
            {revisions && <>
              {revisions.data.length === 0 && <p>{t('pbx_flow.no_revisions')}</p>}
              <ul className="divide-y divide-nx">
                {revisions.data.map(revision => <li key={revision.version} className="flex flex-wrap items-center justify-between gap-2 py-2">
                  <span dir="auto">{revision.name} · {t('pbx_flow.version', { number: revision.version })}</span>
                  <button type="button" className="nx-btn-secondary" disabled={pending || dirty} onClick={() => void action(async () => {
                    const { data } = await axios.get<Revision>(`${url}/revisions/${revision.version}`);
                    setGraph(data.graph);
                    setName(data.name);
                    setSelected(data.graph.start);
                    setPreview(undefined);
                  }, 'pbx_flow.load_error')}>{t('pbx_flow.use_revision')}</button>
                  {revision.was_published && revision.version !== saved.applied_version && <button type="button" className="nx-btn-secondary"
                    disabled={pending || dirty} onClick={() => requestPublication(revision.version, true)}>{t('pbx_flow.rollback')}</button>}

                </li>)}
              </ul>
              <Pagination value={revisions} onPage={page => void action(() => loadHistory(page), 'pbx_flow.load_error')} />
            </>}
          </section>
        </div>
      </>}
    </div>
  );
}

function PublicationForm({ request, needsCode, pending, dirty, onCancel, onSubmit }: {
  request: Publication; needsCode: boolean; pending: boolean; dirty: boolean; onCancel: () => void; onSubmit: (password: string, code: string) => void;
}) {
  const { t } = useTranslation();
  const [password, setPassword] = useState('');
  const [code, setCode] = useState('');
  return <form className="space-y-3 rounded border border-nx p-3" onSubmit={event => {
    event.preventDefault();
    if (pending || dirty) return;
    onSubmit(password, code);
    setPassword('');
    setCode('');
  }}>
    <h3 className="font-semibold">{t(request.rollback ? 'pbx_flow.confirm_rollback' : 'pbx_flow.confirm_publication', { number: request.version })}</h3>
    <label className="grid gap-1">
      {t('pbx_flow.current_password')}
      <input className="nx-input" autoComplete="current-password" type="password" value={password} required disabled={pending}
        onChange={event => setPassword(event.target.value)} />
    </label>
    {needsCode && <label className="grid gap-1">
      {t('pbx_flow.authentication_code')}
      <input className="nx-input" autoComplete="one-time-code" inputMode="numeric" pattern="[0-9]{6}" dir="ltr" value={code}
        required disabled={pending} maxLength={6} onChange={event => setCode(event.target.value)} />
    </label>}
    <div className="flex flex-wrap gap-2">
      <button className="nx-btn-primary" disabled={pending || dirty}>{t('pbx_flow.apply_on_switch')}</button>
      <button className="nx-btn-secondary" type="button" disabled={pending} onClick={onCancel}>{t('pbx_flow.cancel')}</button>
    </div>
  </form>;
}

function ResourceChooser({ type, value, labels, disabled, onLabel, onChange }: {
  type: FlowNodeType; value: string; disabled: boolean; labels: Record<string, string>; onLabel: (resource: Resource) => void; onChange: (id: string) => void;
}) {
  const { t } = useTranslation();
  const [search, setSearch] = useState('');
  const [page, setPage] = useState(1);
  const [listing, setListing] = useState<ResultPage<Resource>>();
  const [error, setError] = useState(false);
  useEffect(() => {
    const request = new AbortController();
    const delay = window.setTimeout(() => {
      axios.get<ResultPage<Resource>>(`${API}/resources`, { params: { type, search, page }, signal: request.signal })
        .then(({ data }) => { setError(false); setListing(data); })
        .catch(error => { if (!axios.isCancel(error)) setError(true); });
    }, 150);
    return () => { request.abort(); window.clearTimeout(delay); };
  }, [page, search, type]);
  const choices = listing?.data ?? [];
  return <>
    <label className="grid gap-1">
      {t('pbx_flow.resource_search')}
      <input className="nx-input" value={search} maxLength={80} onChange={event => { setSearch(event.target.value); setPage(1); setListing(undefined); }} />
    </label>
    {error && <Errors messages={[t('pbx_flow.load_error')]} />}
    <div className="grid gap-1">
      <label htmlFor="builder-destination-resource">{t('pbx_flow.resource')}</label>
      <select id="builder-destination-resource" className="nx-input" disabled={disabled} value={value} onChange={event => {
        const choice = choices.find(item => item.id === event.target.value);
        if (choice) onLabel(choice);
        onChange(event.target.value);
      }}>
        <option value="">{t('pbx_flow.choose_resource')}</option>
        {value && !choices.some(item => item.id === value) && <option value={value}>{labels[value] ?? t('pbx_flow.current_resource')}</option>}
        {choices.map(item => <option key={item.id} value={item.id}>{item.label}</option>)}
      </select>
    </div>
    {listing && <Pagination value={listing} onPage={setPage} />}
  </>;
}

function Errors({ messages }: { messages: string[] }) {
  return <ul className="rounded border border-red-500/40 p-3 text-sm text-red-500" role="alert">{[...new Set(messages)].map(message => <li key={message}>{message}</li>)}</ul>;
}

function Pagination({ value, onPage }: { value: Pick<ResultPage<unknown>, 'current_page' | 'last_page'>; onPage: (page: number) => void }) {
  const { t } = useTranslation();
  if (value.last_page <= 1) return null;
  return <div className="flex flex-wrap gap-2">
    <button type="button" className="nx-btn-secondary" disabled={value.current_page < 2} onClick={() => onPage(value.current_page - 1)}>{t('pbx_flow.previous')}</button>
    <button type="button" className="nx-btn-secondary" disabled={value.current_page >= value.last_page} onClick={() => onPage(value.current_page + 1)}>{t('pbx_flow.next_page')}</button>
  </div>;
}
