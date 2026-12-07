import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import axios from 'axios';
import DestructiveActionDialog from '@/components/DestructiveActionDialog';

interface Props {
  url: string;
  title: string;
  confirmLabel?: string;
  body?: string;
  onCancel: () => void;
  onDeleted: () => void;
}

export default function PbxDeleteDialog({ url, title, confirmLabel, body, onCancel, onDeleted }: Props) {
  const { t } = useTranslation();
  const [working, setWorking] = useState(false);
  const [error, setError] = useState<string>();

  async function remove() {
    if (working) return;
    setWorking(true);
    setError(undefined);
    try {
      await axios.delete(url, { headers: { Accept: 'application/json', Prefer: 'return=minimal' } });
    } catch (failure) {
      const response = axios.isAxiosError<{ errors?: Record<string, string[]> }>(failure)
        ? failure.response : undefined;
      const status = response?.status;
      const validation = status === 422 ? Object.values(response?.data?.errors ?? {}).flat()[0] : undefined;
      setError(validation || t(status === 401 || status === 403 || status === 419
        ? 'pbx_lists.delete_denied' : 'pbx_lists.delete_failed'));
      return;
    } finally {
      setWorking(false);
    }
    onDeleted();
  }

  return <DestructiveActionDialog title={title} body={body ?? t('pbx_lists.delete_body')}
    cancelLabel={t('common.cancel')} confirmLabel={confirmLabel ?? t('common.delete')} workingLabel={t('common.loading')}
    retryLabel={t('queue_page.retry')} working={working}
    error={error}
    onCancel={onCancel} onConfirm={() => void remove()} />;
}
