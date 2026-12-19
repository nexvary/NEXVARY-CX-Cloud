import { useState, type ButtonHTMLAttributes, type HTMLAttributes } from 'react';
import DestructiveActionDialog from '@/components/DestructiveActionDialog';

export function NxCard({ className, ...props }: HTMLAttributes<HTMLElement>) {
    return <section className={['nx-card p-4 sm:p-5 space-y-3', className].filter(Boolean).join(' ')} {...props} />;
}

export function StatusBadge({ children, tone = 'neutral' }: HTMLAttributes<HTMLSpanElement> & { tone?: string }) {
    const color = tone === 'good' ? 'green' : tone === 'critical' ? 'red' : 'gray';
    return <span className={'nx-badge nx-badge-' + color}>{children}</span>;
}

export function Button({ loading, loadingLabel, children, ...props }: ButtonHTMLAttributes<HTMLButtonElement> & {
    loading?: boolean; loadingLabel?: string;
}) {
    return <button type="button" className="nx-btn-secondary inline-flex items-center gap-2" {...props}>
        {loading ? loadingLabel : children}
    </button>;
}

export function Progress({ label, value }: { label: string; value: number }) {
    return <progress aria-label={label} value={value} max={100} />;
}

export function ConfirmAction({ trigger, title, description, confirm, cancel, disabled, onConfirm, onError }: {
    trigger: string; title: string; description: string; confirm: string; cancel: string; disabled?: boolean;
    onConfirm: () => void | Promise<void>; onError?: () => void;
}) {
    const [open, setOpen] = useState(false);
    const [working, setWorking] = useState(false);

    async function run() {
        setWorking(true);
        try {
            await onConfirm();
            setOpen(false);
        } catch {
            setOpen(false);
            onError?.();
        } finally {
            setWorking(false);
        }
    }

    return <>
        <Button disabled={disabled} onClick={() => setOpen(true)}>{trigger}</Button>
        {open && <DestructiveActionDialog title={title} body={description} cancelLabel={cancel}
            confirmLabel={confirm} retryLabel={confirm} workingLabel={confirm} working={working}
            onCancel={() => setOpen(false)} onConfirm={() => void run()} />}
    </>;
}
