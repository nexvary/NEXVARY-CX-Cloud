import { useEffect, useRef, useState } from 'react';
import { Activity } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { assessAudio, type AudioWindow, type Quality } from './audioMetrics';

export function LiveAudio({ peer }: { peer: RTCPeerConnection }) {
  const ar = useTranslation().i18n.resolvedLanguage === 'ar';
  const [q, set] = useState<Quality>({});
  useEffect(() => {
    let last: AudioWindow | undefined, stopped = false;
    let timer: number;
    async function measure() {
      try {
        const { quality, current } = assessAudio(await peer.getStats(), last);
        if (stopped) return;
        last = current;
        set(quality);
      } catch {
        last = undefined;
        if (!stopped) set({});
      }
      if (!stopped) timer = window.setTimeout(measure, 5000);
    }
    void measure();
    return () => { stopped = true; window.clearTimeout(timer); };
  }, [peer]);
  return <section className="nx-card space-y-2 p-4" aria-label="WebRTC">
    <h2 className="font-semibold">{ar ? 'جودة المكالمة من المتصفح' : 'Browser call quality'} · WebRTC</h2>
    <p>{ar ? 'زمن الذهاب والعودة' : 'Round trip'} <bdi>{q.rttMs == null ? '—' : q.rttMs+' ms'}</bdi></p>
    <p>{ar ? 'تذبذب الاستقبال' : 'Receive jitter'} <bdi>{q.jitterMs == null ? '—' : q.jitterMs+' ms'}</bdi></p>
    <p>{ar ? 'فقد الحزم الواردة' : 'Inbound packet loss'} <bdi>{q.loss == null ? '—' : q.loss+'%'}</bdi></p>
    {[q.loss, q.rttMs, q.jitterMs].includes(undefined) && <p className="text-sm text-nx-secondary">
      {ar ? 'تحتاج القيم الناقصة إلى إحصاءات إضافية من المتصفح.' : 'Missing values require additional browser samples.'}</p>}
    {q.stalled && <p role="status">{ar ? 'خرجت حزم صوت دون استقبال حزم. تحقّق من الصوت الوارد.' : 'Audio packets were sent with none received. Check incoming audio.'}</p>}
  </section>;
}

export function AudioCheck() {
  const ar = useTranslation().i18n.resolvedLanguage === 'ar';
  const [state, set] = useState<'idle' | 'testing' | 'playback' | 'done' | 'failed'>('idle');
  const [delay, setDelay] = useState<number>();
  const active = useRef<AbortController | null>(null);
  useEffect(() => () => active.current?.abort(), []);
  const busy = state === 'testing' || state === 'playback';
  async function test() {
    active.current?.abort();
    const work = new AbortController();
    active.current = work;
    setDelay(undefined);
    set('testing');
    const start = performance.now();
    void fetch('/settings/clock', { cache: 'no-store', signal: work.signal, redirect: 'error' })
      .then(async response => {
        if (response.ok && Number.isFinite((await response.json()).timestampMs) && !work.signal.aborted)
          setDelay(Math.round(performance.now() - start));
      }).catch(() => {});
    let stream: MediaStream | undefined;
    let context: AudioContext | undefined;
    const stop = () => {
      stream?.getTracks().forEach(track => track.stop());
      if (context && context.state !== 'closed') void context.close().catch(() => {});
    };
    work.signal.addEventListener('abort', stop, { once: true });
    const timeout = window.setTimeout(() => { set('failed'); work.abort(); }, 15000);
    work.signal.addEventListener('abort', () => window.clearTimeout(timeout), { once: true });
    try {
      context = new AudioContext();
      await context.resume();
      if (work.signal.aborted) return;
      stream = await navigator.mediaDevices.getUserMedia({ audio: true });
      if (work.signal.aborted) return;
      const recorder = new MediaRecorder(stream);
      const clip = await new Promise<Blob>((resolve, reject) => {
        recorder.ondataavailable = event => resolve(event.data);
        recorder.onerror = reject;
        recorder.start();
        const timer = window.setTimeout(() => { if (recorder.state === 'recording') recorder.stop(); }, 2000);
        work.signal.addEventListener('abort', () => { window.clearTimeout(timer); reject(); }, { once: true });
      });
      stream.getTracks().forEach(track => track.stop());
      if (work.signal.aborted) return;
      const audio = await context.decodeAudioData(await clip.arrayBuffer());
      if (work.signal.aborted) return;
      const source = context.createBufferSource();
      source.buffer = audio;
      source.connect(context.destination);
      set('playback');
      await new Promise<void>((resolve, reject) => {
        source.onended = () => resolve();
        work.signal.addEventListener('abort', () => reject(), { once: true });
        source.start();
      });
      if (!work.signal.aborted) set('done');
    } catch {
      if (!work.signal.aborted) set('failed');
    } finally {
      window.clearTimeout(timeout);
      stop();
    }
  }
  return <section className="nx-card space-y-3 p-5" aria-label="Nexvary Call Quality Center">
    <h2 className="flex items-center gap-2 font-semibold"><Activity aria-hidden size={20} className="text-teal-500" />
      {ar ? 'فحص جودة المكالمة' : 'Call quality check'}</h2>
    <p className="text-sm">{ar ? 'تحدّث لمدة ثانيتين بعد السماح بالميكروفون. سيُشغّل المتصفح التسجيل محليًا ثم يتخلّص منه.' : 'Speak for two seconds after allowing the microphone. Your browser plays the clip locally and discards it.'}</p>
    <button type="button" className="nx-btn-secondary" onClick={() => {
      if (busy) { active.current?.abort(); set('idle'); } else void test();
    }}>{busy ? (ar ? 'إلغاء' : 'Cancel') : (ar ? 'اختبر الميكروفون والصوت' : 'Test microphone and playback')}</button>
    <p role="status">{state === 'testing' ? (ar ? 'تحدّث الآن' : 'Speak now') : state === 'playback' ? (ar ? 'استمع الآن' : 'Listen now')
      : state === 'failed' ? (ar ? 'تعذّر اختبار الصوت. راجع الإذن والجهاز.' : 'Audio test unavailable. Check permissions and device.')
      : state === 'done' ? (ar ? 'انتهى التشغيل. إن لم تسمع صوتك، راجع جهاز الصوت.' : 'Playback ended. Check your audio device if you could not hear yourself.') : ''}</p>
    {state !== 'idle' && <p className="text-sm text-nx-secondary">{ar ? 'زمن طلب HTTPS للخادم' : 'Server HTTPS request time'} · <bdi>{delay === undefined
      ? (ar ? 'لا توجد استجابة قابلة للقياس' : 'No measurable response') : delay+' ms'}</bdi></p>}
  </section>;
}
