import React, { useEffect, useState } from 'react';
import { Head, Link, useForm, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { MessageSquare, Send } from 'lucide-react';
import { Plus, Search } from '@/components/icons/ProductIcon';
import Review from './Review';
import AppLayout from '@/layouts/AppLayout';

interface Message {
  id: string;
  body: string;
  sender_id?: string | null;
  direction: 'inbound' | 'outbound';
  created_at: string;
  status: string;
}

interface Conversation {
  id: string;
  contact_number: string;
  did_number: string;
  opted_out_at?: string | null;
  status: string;
  last_message_at: string;
  messages?: Message[];
}

interface Props {
  conversations: { data: Conversation[]; total: number; current_page: number; last_page: number };
  active_conversation?: Conversation & { messages: Message[] } | null;
  telnyx_available: boolean;
  brand_available?: boolean;
  senders: string[];
}

const deliveryStates = ['queued', 'sending', 'sent', 'unconfirmed', 'delivered', 'failed'];

const SmsPage: React.FC<Props> = ({ conversations, active_conversation, telnyx_available, brand_available, senders }) => {
  const { t } = useTranslation();
  const [review, setReview] = useState<string | null>(null);
  const [search, setSearch] = useState('');
  const [composing, setComposing] = useState(false);
  const [loadingThread, setLoadingThread] = useState(false);

  const { data, setData, post, processing, errors, transform } = useForm({ body: '', dispatch_id: crypto.randomUUID() });
  const compose = useForm({ brand: false, from: senders[0] ?? '', to: '', body: '', dispatch_id: crypto.randomUUID() });
  const canCompose = telnyx_available && senders.length > 0;
  const canReply = active_conversation && !active_conversation.opted_out_at
    && senders.includes(active_conversation.did_number);
  const pending = active_conversation?.messages.some(message => ['queued', 'sending'].includes(message.status));

  useEffect(() => {
    if (!pending || processing || compose.processing) return;
    const timer = window.setInterval(() => router.reload({ only: ['conversations', 'active_conversation', 'senders'] }), 5000);
    return () => window.clearInterval(timer);
  }, [pending, processing, compose.processing]);

  function sendNewMessage(event: React.FormEvent) {
    event.preventDefault();
    if (canCompose && !compose.processing) setReview('new');
  }

  function confirmNew(price?: number) {
    compose.transform(values => ({ ...values, confirmed_usd_micros: price }));
    setReview(null);
    compose.post('/sms/new', { onSuccess: () => {
      compose.setData({ brand: false, from: compose.data.from, to: '', body: '', dispatch_id: crypto.randomUUID() });
      setComposing(false);
    } });
  }

  const sendMessage = (e: React.FormEvent) => {
    e.preventDefault();
    if (active_conversation && canReply && !processing) setReview(active_conversation.id);
  };

  const confirmReply = (price?: number) => {
    transform(values => ({ ...values, confirmed_usd_micros: price }));
    setReview(null);
    if (!active_conversation || review !== active_conversation.id || !canReply || processing) return;
    post(`/sms/${active_conversation.id}`, { onSuccess: () => setData({ body: '', dispatch_id: crypto.randomUUID() }) });
  };

  const filtered = conversations.data.filter(c =>
    c.contact_number.includes(search)
  );

  return (
    <AppLayout title={t('sms.title')}>
      <Head title={t('sms.title')} />

      {review === 'new' && canCompose && <Review key={JSON.stringify(compose.data)} brand={compose.data.brand} from={compose.data.from} to={compose.data.to}
        body={compose.data.body} cancel={() => setReview(null)} confirm={confirmNew} />}
      {active_conversation && review === active_conversation.id && canReply && <Review key={active_conversation.id + data.body}
        from={active_conversation.did_number} to={active_conversation.contact_number} body={data.body}
        cancel={() => setReview(null)} confirm={confirmReply} />}
      <div className="nx-page-header flex items-center justify-between">
        <div>
          <h1 className="nx-page-title">{t('sms.title')}</h1>
          <p className="nx-page-subtitle">{t('sms.conversations_count', { count: conversations.total })}</p>
        </div>
        <button type="button" className="nx-btn-primary gap-2 text-sm" disabled={!canCompose}
          aria-expanded={composing} aria-controls="sms-compose" onClick={() => {
            if (!senders.includes(compose.data.from)) compose.setData('from', senders[0] ?? '');
            setComposing(open => !open);
          }}>
          <Plus className="w-4 h-4" aria-hidden="true" />
          {t('sms.new_message')}
        </button>
      </div>

      {!canCompose && <p role="status" className="px-4 text-sm text-nx-secondary">
        {t(telnyx_available ? 'sms.no_senders' : 'sms.provider_unavailable')}
      </p>}

      {composing && canCompose && (
        <form id="sms-compose" className="nx-card m-4 max-w-xl space-y-3 p-4" onSubmit={sendNewMessage}>
          <label className="nx-label">
            {t('sms.from')}
            <select dir="ltr" className="nx-input" required value={compose.data.from}
              onChange={event => compose.setData('from', event.target.value)}>
              {senders.map(number => <option key={number} value={number}>{number}</option>)}
            </select>
          </label>
          {brand_available && <label className="flex items-center gap-2">
            <input type="checkbox" checked={compose.data.brand} onChange={event => compose.setData('brand', event.target.checked)} />
            {t('sms.brand')}
          </label>}
          {compose.errors.from && <p role="alert" className="text-sm text-nx-secondary">{t('sms.from_error')}</p>}
          <label className="nx-label">
            {t('sms.to')}
            <input dir="ltr" className="nx-input" type="tel" required value={compose.data.to} maxLength={16}
              onChange={event => compose.setData('to', event.target.value)} />
          </label>
          {compose.errors.to && <p role="alert" className="text-sm text-nx-secondary">{t('sms.to_error')}</p>}
          <label className="nx-label">
            {t('sms.body')}
            <textarea className="nx-input" required rows={4} maxLength={1600} value={compose.data.body}
              onChange={event => compose.setData('body', event.target.value)} />
          </label>
          {compose.errors.body && <p role="alert" className="text-sm text-nx-secondary">{t(['sms.rate_limited', 'sms.policy_blocked'].includes(compose.errors.body) ? compose.errors.body : 'sms.send_error')}</p>}
          <div className="flex gap-2">
            <button type="submit" className="nx-btn-primary" disabled={compose.processing || !compose.data.body.trim()}>{t('sms.review')}</button>
            <button type="button" className="nx-btn-secondary" onClick={() => setComposing(false)}>{t('sms.cancel')}</button>
          </div>
        </form>
      )}

      <div className="flex flex-col nx-animate-in md:h-[calc(100vh-10rem)] md:flex-row">
        {/* Conversation list */}
        <div className="flex w-full flex-col border-b border-nx md:w-72 md:border-b-0 md:border-e">
          <div className="p-3 border-b border-nx">
            <div className="relative">
              <Search className="absolute start-3 top-1/2 -translate-y-1/2 w-4 h-4 text-nx-muted" />
              <input
                className="nx-input ps-9 text-sm"
                aria-label={t('sms.search')}
                placeholder={t('sms.search')}
                value={search}
                onChange={e => setSearch(e.target.value)}
              />
            </div>
          </div>
          <div className="flex-1 overflow-y-auto">
            {filtered.length === 0 && (
              <div className="p-8 text-center text-nx-muted text-sm">
                <MessageSquare className="w-8 h-8 mx-auto mb-2 opacity-30" />
                {t('sms.no_conversations')}
              </div>
            )}
            {filtered.map(c => (
              <Link
                key={c.id}
                href={`/sms/${c.id}?page=${conversations.current_page}`}
                aria-current={active_conversation?.id === c.id ? 'page' : undefined}
                onStart={() => setLoadingThread(true)}
                onFinish={() => setLoadingThread(false)}
                onSuccess={() => requestAnimationFrame(() => document.getElementById('sms-thread-heading')?.focus())}
                className={`block w-full text-start px-4 py-3 border-b border-nx/50 hover:bg-nx-card transition-colors ${
                  active_conversation?.id === c.id ? 'bg-nx-card-hover' : ''
                }`}
              >
                <div className="flex items-center gap-2">
                  <div
                    className="w-8 h-8 rounded-full flex items-center justify-center text-xs font-bold shrink-0"
                    style={{ background: 'var(--nx-green-muted)', color: 'var(--nx-success-text)' }}
                  >
                    {c.contact_number.slice(-2)}
                  </div>
                  <div className="flex-1 min-w-0">
                    <div className="flex items-center justify-between">
                      <span dir="ltr" className="font-mono text-sm text-nx-primary truncate">
                        {c.contact_number}
                      </span>
                      {c.status === 'new' && (
                        <span className="nx-badge nx-badge-blue">{t('sms.unread')}</span>
                      )}
                    </div>
                    <p className="text-xs text-nx-muted truncate">{c.last_message_at}</p>
                  </div>
                </div>
              </Link>
            ))}
          </div>
          {conversations.last_page > 1 && (
            <nav aria-label={t('sms.title')} className="flex flex-wrap gap-2 p-3">
              {conversations.current_page > 1 && (
                <Link className="nx-btn-ghost" href={`/sms?page=${conversations.current_page - 1}`}>{t('call_records.previous')}</Link>
              )}
              {conversations.current_page < conversations.last_page && (
                <Link className="nx-btn-ghost" href={`/sms?page=${conversations.current_page + 1}`}>{t('call_records.next')}</Link>
              )}
            </nav>
          )}
        </div>

        {/* Message thread */}
        <p role="status" className="sr-only">{loadingThread ? t('common.loading') : ''}</p>
        {active_conversation ? (
          <div aria-busy={loadingThread} className="flex-1 flex flex-col">
            <div className="px-4 py-3 border-b border-nx">
              <h2 id="sms-thread-heading" tabIndex={-1} dir="ltr" className="font-mono font-medium text-nx-primary">{active_conversation.contact_number}</h2>
            </div>
            <div className="flex-1 overflow-y-auto p-4 space-y-3">
              {active_conversation.messages?.map(msg => (
                <div
                  key={msg.id}
                  className={`flex ${msg.direction === 'outbound' ? 'justify-end' : 'justify-start'}`}
                >
                  <div
                    className={`max-w-xs px-3 py-2 rounded-xl text-sm ${
                      msg.direction === 'outbound'
                        ? 'bg-green-500/20 text-green-100'
                        : 'bg-nx-elevated text-nx-primary'
                    }`}
                  >
                    {msg.sender_id === 'NEXVARY' && <p className="text-xs">{t('sms.one_way')}</p>}
                    <p dir="auto">{msg.body}</p>
                    <p className="text-xs text-nx-muted mt-1">
                      {msg.created_at}
                      {msg.direction === 'outbound' && deliveryStates.includes(msg.status) && (
                        <span className="ms-2">{t('sms.status_' + msg.status)}</span>
                      )}
                    </p>
                  </div>
                </div>
              ))}
            </div>
            {active_conversation.opted_out_at && <p role="status" className="px-3 text-sm text-nx-secondary">{t('sms.opted_out')}</p>}
            {errors.body && <p role="alert" className="px-3 text-sm text-nx-secondary">{t(['sms.rate_limited', 'sms.policy_blocked'].includes(errors.body) ? errors.body : 'sms.send_error')}</p>}
            <form onSubmit={sendMessage} className="p-3 border-t border-nx flex gap-2">
              <input
                className="nx-input flex-1 text-sm"
                value={data.body}
                onChange={e => setData('body', e.target.value)}
                aria-label={t('sms.body')}
                maxLength={1600}
                disabled={!canReply}
                placeholder={t('sms.body')}
              />
              <button type="submit" disabled={processing || !data.body.trim() || !canReply}
                aria-label={t('sms.review')} className="nx-btn-primary px-3">
                <Send className="w-4 h-4" aria-hidden="true" />
              </button>
            </form>
          </div>
        ) : (
          <div className="flex-1 flex items-center justify-center text-nx-muted">
            <div className="text-center">
              <MessageSquare className="w-10 h-10 mx-auto mb-3 opacity-20" />
              <p className="text-sm">{t('sms.select_conversation')}</p>
            </div>
          </div>
        )}
      </div>
    </AppLayout>
  );
};

export default SmsPage;
