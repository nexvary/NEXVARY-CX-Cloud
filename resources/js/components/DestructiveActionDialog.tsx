import { useId, useLayoutEffect, useRef } from 'react';

interface Props {
  title: string;
  body: string;
  cancelLabel: string;
  confirmLabel: string;
  workingLabel: string;
  retryLabel: string;
  working: boolean;
  error?: string;
  onCancel: () => void;
  onConfirm: () => void;
}

export default function DestructiveActionDialog({
  title, body, cancelLabel, confirmLabel, workingLabel, retryLabel, working, error, onCancel, onConfirm,
}: Props) {
  const id = useId();
  const dialog = useRef<HTMLDialogElement>(null);
  const cancel = useRef<HTMLButtonElement>(null);
  const opener = useRef<HTMLElement | null>(null);
  useLayoutEffect(() => {
    const field = dialog.current;
    if (!field || field.open) return;
    opener.current = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    field.showModal();
    cancel.current?.focus();
    return () => field.close();
  }, []);

  function dismiss() {
    if (working) return;
    // Restore focus before React removes the native dialog from the document.
    dialog.current?.close();
    opener.current?.focus();
    onCancel();
  }

  return (
    <dialog ref={dialog} aria-labelledby={id + "-title"} aria-describedby={id + "-body"}
      className="nx-card m-auto w-[calc(100%-2rem)] max-w-md p-5 text-nx-primary backdrop:bg-black/60"
      onCancel={event => { event.preventDefault(); dismiss(); }}>
      <h2 id={id + "-title"} className="text-lg font-semibold">{title}</h2>
      <p id={id + "-body"} className="mt-2 text-sm text-nx-secondary">{body}</p>
      <p role="status" className="sr-only">{working ? workingLabel : ''}</p>
      {error && <p role="alert" className="mt-3 rounded border border-nx p-2 text-sm text-nx-primary">{error}</p>}
      <div className="mt-5 flex flex-wrap justify-end gap-2">
        <button ref={cancel} type="button" className="nx-btn-secondary" disabled={working} onClick={dismiss}>{cancelLabel}</button>
        <button type="button" className="nx-btn-danger" disabled={working} onClick={onConfirm}>
          {working ? workingLabel : error ? retryLabel : confirmLabel}
        </button>
      </div>
    </dialog>
  );
}
