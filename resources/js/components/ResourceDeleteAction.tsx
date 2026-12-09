import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Trash2 } from '@/components/icons/ProductIcon';
import { useTranslation } from 'react-i18next';
import PbxDeleteDialog from '@/components/PbxDeleteDialog';

interface Props {
  url: string;
  subject: string;
  disabled?: boolean;
  iconOnly?: boolean;
  title?: string;
  afterDelete?: string;
  confirmLabel?: string;
  body?: string;
}

export default function ResourceDeleteAction({ url, subject, disabled, iconOnly, title, afterDelete, confirmLabel, body }: Props) {
  const { t } = useTranslation();
  const [open, setOpen] = useState(false);
  const actionTitle = title ?? t('pbx_lists.delete_named', { name: subject });
  const actionLabel = confirmLabel ?? t('common.delete');

  function reload() {
    setOpen(false);
    const options = {
      onSuccess() {
        requestAnimationFrame(() => {
          const heading = document.querySelector<HTMLElement>('main h1');
          heading?.setAttribute('tabindex', '-1');
          heading?.focus({ preventScroll: true });
        });
      },
    };
    if (afterDelete) {
      router.visit(afterDelete, options);
    } else {
      router.reload(options);
    }
  }

  return <>
    <button type="button" className="nx-btn-ghost text-[var(--nx-danger-text)]" aria-label={actionTitle} disabled={disabled}
      onClick={() => setOpen(true)}>
      {iconOnly ? <Trash2 aria-hidden="true" className="h-4 w-4" /> : actionLabel}
    </button>
    {open && <PbxDeleteDialog url={url} title={actionTitle} confirmLabel={actionLabel} body={body}
      onCancel={() => setOpen(false)} onDeleted={reload} />}
  </>;
}
