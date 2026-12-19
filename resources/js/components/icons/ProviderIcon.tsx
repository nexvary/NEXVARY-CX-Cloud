import telnyx from './assets/brands/telnyx.svg';
import signalwire from './assets/brands/signalwire.svg';
import twilio from './assets/brands/twilio.svg';
import { ProductIcon } from './ProductIcon';

const marks = new Map([
    ['telnyx', telnyx],
    ['twilio', twilio],
    ['signalwire', signalwire],
]);

export function ProviderIcon({ provider }: { provider: string }) {
    const key = provider.trim().toLowerCase();
    const mark = marks.get(key);

    return mark ? (
        <span className={'inline-flex shrink-0 items-center rounded px-1.5 py-0.5 ' + (key === 'signalwire' ? 'bg-slate-950' : 'bg-white')}>
            <img src={mark} alt="" width={52} height={20} className="h-5 w-[52px] object-contain"
                draggable={false} data-brand-icon={key} />
        </span>
    ) : <ProductIcon name="gateway" size={18} />;
}
