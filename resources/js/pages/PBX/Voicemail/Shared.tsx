import { Head, Link, router, usePoll } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';
import type { Message } from './Messages';

export default function Shared({ forwarded = [], boxes, selected, manage, messages }: {
  forwarded?: string[];
  boxes: { id: string; number: string }[]; selected: string | null; manage: boolean; messages: Message[];
}) {
  const { t, i18n } = useTranslation();
  const ar = i18n.language.startsWith('ar');
  const title = ar ? 'الصناديق المشتركة' : 'Shared voicemail';
  const names = ar ? { inbox: 'الوارد', saved: 'المحفوظات', archive: 'الأرشيف', trash: 'المحذوفات' }
    : { inbox: 'Inbox', saved: 'Saved', archive: 'Archive', trash: 'Trash' };
  usePoll(30000);
  return <AppLayout title={title}>
    <Head title={title} />
    <div className="max-w-3xl space-y-4 p-5">
      <h1 className="nx-page-title"><Link href="/shared-voicemail">{title}</Link></h1>
      {boxes.length === 0 && <p>{ar ? 'لا توجد صناديق مشتركة معك.' : 'No mailboxes have been shared with you.'}</p>}
      {boxes.map(box => <Link key={box.id} href={'/shared-voicemail/' + box.id} className="nx-card block p-4">
        {t('voicemail.box', { extension: box.number })}
      </Link>)}
      {selected && !messages.length && <p>{t('voicemail.no_messages')}</p>}
      {messages.slice().sort((a,b) => Number(forwarded.includes(b.id)) - Number(forwarded.includes(a.id))).map(message => {
        const url = '/shared-voicemail/' + selected + '/' + message.id;
        return <article key={message.id} className="nx-card space-y-3 p-4">
          {forwarded.includes(message.id) && <strong>{ar ? 'مُعاد توجيهها إليك' : 'Forwarded to you'}</strong>}
          <p><bdi>{message.caller_name || message.caller_number || t('voicemail.unknown_caller')}</bdi> · {names[message.folder]}</p>
          <time dateTime={message.created_at}>{new Date(message.created_at).toLocaleString(i18n.language)}</time>
          <audio controls preload="none" src={url + '/audio'} className="w-full" />
          {manage && <div className="flex flex-wrap gap-2">{(Object.keys(names) as Message['folder'][])
            .filter(folder => folder !== message.folder && (message.folder !== 'trash' || folder === 'inbox'))
            .map(folder => <button className="nx-btn-secondary" key={folder} onClick={() => router.patch(url + '/folder',
              { revision: message.revision, folder }, { preserveScroll: true })}>
              {ar ? 'نقل إلى ' : 'Move to '}{names[folder]}
            </button>)}</div>}
        </article>;
      })}
    </div>
  </AppLayout>;
}
