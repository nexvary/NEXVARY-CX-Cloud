import { Head, Link, useForm } from '@inertiajs/react';
import { useRef, useState, type FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';

type Announcement = { id: string; name: string; duration_ms: number };

export default function AnnouncementsIndex({ announcements, available }: {
  announcements: { data: Announcement[]; prev_page_url: string | null; next_page_url: string | null };
  available: boolean;
}) {
  const { t, i18n } = useTranslation();
  const title = t('announcements.title');
  const upload = useRef<HTMLInputElement>(null);
  const [selected, setSelected] = useState<string>();
  const [audioFailed, setAudioFailed] = useState(false);
  const { data, errors, setData, post, processing, reset } = useForm<{name: string; audio: File | null}>({
    name: '', audio: null,
  });
  const formatSeconds = new Intl.NumberFormat(i18n.language, {maximumFractionDigits: 1});

  function submit(event: FormEvent) {
    event.preventDefault();
    post('/pbx/announcements', { preserveScroll: true, onSuccess: () => {
      reset();
      if (upload.current) upload.current.value = '';
    } });
  }

  return (
    <AppLayout title={title}>
      <Head title={title} />
      <header className="nx-page-header"><h1 className="nx-page-title">{title}</h1></header>
      <div className="max-w-4xl space-y-4 p-4 md:p-6">
        {available ? <form onSubmit={submit} className="nx-card space-y-3 p-4">
          <div>
            <label htmlFor="announcement-name" className="block">{t('announcements.name')}</label>
            <input id="announcement-name" className="nx-input" value={data.name} required maxLength={120}
              onChange={event => setData('name', event.target.value)} />
            {errors.name && <p role="alert">{errors.name}</p>}
          </div>
          <div>
            <label htmlFor="announcement-audio" className="block">{t('announcements.file')}</label>
            <input id="announcement-audio" className="nx-input" type="file" accept=".wav,audio/wav"
              ref={upload} required aria-describedby="announcement-format" onChange={event => setData('audio', event.target.files?.[0] ?? null)} />
            <p id="announcement-format" className="text-sm text-nx-secondary">{t('announcements.format')}</p>
            {errors.audio && <p role="alert">{errors.audio}</p>}
          </div>
          <button type="submit" className="nx-btn-primary" disabled={processing}>{t('announcements.upload')}</button>
        </form> : <p role="status" className="nx-card p-4">{t('announcements.unavailable')}</p>}
        {announcements.data.length === 0 && <p className="nx-card p-4">{t('announcements.empty')}</p>}
        <ul className="space-y-3">
          {announcements.data.map(entry => (
            <li key={entry.id} className="nx-card space-y-3 p-4">
              <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="min-w-0">
                  <p dir="auto" className="break-words font-semibold">{entry.name}</p>
                  <p className="text-sm text-nx-secondary">{t('announcements.seconds', {duration: formatSeconds.format(entry.duration_ms / 1000)})}</p>
                </div>
                <button type="button" className="nx-btn-secondary" aria-expanded={selected === entry.id} onClick={() => {
                  setSelected(entry.id === selected ? undefined : entry.id);
                  setAudioFailed(false);
                }}>{t(entry.id === selected ? 'announcements.close_preview' : 'announcements.preview')}</button>
              </div>
              {selected === entry.id && <div>
                <audio controls className="w-full" preload="metadata" src={`/pbx/announcements/${entry.id}/audio`}
                  aria-label={t('announcements.preview_name', {name: entry.name})} onError={() => setAudioFailed(true)} />
                {audioFailed && <p role="alert">{t('announcements.missing_audio')}</p>}
              </div>}
            </li>
          ))}
        </ul>
        {(announcements.prev_page_url || announcements.next_page_url) && (
          <nav className="flex gap-2" aria-label={t('announcements.pages')}>
            {announcements.prev_page_url && <Link className="nx-btn-secondary" href={announcements.prev_page_url}>{t('voicemail.previous')}</Link>}
            {announcements.next_page_url && <Link className="nx-btn-secondary" href={announcements.next_page_url}>{t('voicemail.next')}</Link>}
          </nav>
        )}
      </div>
    </AppLayout>
  );
}
