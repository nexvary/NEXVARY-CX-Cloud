import { useEffect, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import axios from 'axios';

type Estimate = { usd_micros?: number | null; permitted?: boolean; parts: number; limit: number; units: number; encoding: 'Unicode' | 'GSM-7' };

export default function Review({ brand = false, from, to, body, cancel, confirm }: {
  brand?: boolean; from: string; to: string; body: string; cancel: () => void; confirm: (price?: number) => void;
}) {
  const { t } = useTranslation();
  const panel = useRef<HTMLDialogElement>(null);
  const [estimate, setEstimate] = useState<Estimate>();
  const [failed, setFailed] = useState(false);
  useEffect(() => {
    const controller = new AbortController();
    const current = panel.current;
    current?.showModal();
    axios.post<Estimate>('/sms/preview', { from, to, body, brand }, { signal: controller.signal, timeout: 10000 })
      .then(({ data }) => {
        if (controller.signal.aborted) return;
        if (!Number.isInteger(data?.parts) || data.parts < 1 || data.limit !== 10 ||
            !['GSM-7', 'Unicode'].includes(data.encoding)) throw new Error('Invalid estimate');
        setEstimate(data);
      })
      .catch(() => { if (!controller.signal.aborted) setFailed(true); });
    return () => { controller.abort(); current?.close(); };
  }, [from, to, body, brand]);

  const tooLong = estimate && estimate.parts > estimate.limit;
  return <dialog ref={panel} aria-labelledby="sms-review-heading" onCancel={cancel}
    className="fixed inset-0 m-auto max-h-[90dvh] w-[min(30rem,94vw)] rounded-2xl border border-nx bg-nx-base p-6 text-nx-primary shadow-xl backdrop:bg-black/65">
    <h2 className="mb-4 text-lg font-bold" id="sms-review-heading">{t('sms.review')}</h2>
    <dl className="grid grid-cols-[auto_1fr] gap-x-5 gap-y-2 text-sm">
      <dt>{t('sms.from')}</dt><dd><bdi dir="ltr">{brand ? 'NEXVARY' : from}</bdi></dd>
      <dt>{t('sms.to')}</dt><dd><bdi dir="ltr">{to}</bdi></dd>
    </dl>
    {brand && <p className="mt-2 font-semibold">{t('sms.one_way')}</p>}
    <p dir="auto" className="my-4 max-h-40 overflow-auto whitespace-pre-wrap break-words rounded-xl bg-nx-card p-3">{body}</p>
    {failed ? <p role="alert">{t('sms.preview_failed')}</p> : estimate ? <>
      <p role="status" className="font-semibold">{t('sms.segments', { parts: estimate.parts, encoding: estimate.encoding })}</p>
      <p className="mt-1 text-sm text-nx-secondary">{estimate.usd_micros == null ? t('sms.cost_unknown')
        : t('sms.cost_estimate', { price: (estimate.usd_micros / 1_000_000).toFixed(6) })}</p>
      {estimate.permitted === false && <p role="alert">{t('sms.policy_blocked')}</p>}
      {tooLong && <p role="alert">{t('sms.too_many_parts')}</p>}
    </> : <p role="status">{t('sms.calculating')}</p>}
    <div className="mt-5 flex flex-wrap justify-end gap-2">
      <button type="button" className="nx-btn-secondary" onClick={cancel}>{t('sms.cancel')}</button>
      <button type="button" className="nx-btn-primary" disabled={!estimate || tooLong || failed || estimate.permitted === false}
        onClick={() => confirm(estimate?.usd_micros ?? undefined)}>
        {t('sms.confirm_send')}
      </button>
    </div>
  </dialog>;
}
