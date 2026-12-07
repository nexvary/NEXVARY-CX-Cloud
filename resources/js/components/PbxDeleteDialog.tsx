import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import axios from 'axios';
import DestructiveActionDialog from '@/components/DestructiveActionDialog';

interface Props {
  url: string;
  title: string;
  onCancel: () => void;
  onDeleted: () => void;
}

export default function PbxDeleteDialog({ url, title, onCancel, onDeleted }: Props) {
  const { t } = useTranslation();
  const [working, setWorking] = useState(false);
  const [error, setError] = useState<'denied' | 'failed' | undefined>();

  async function remove() {
    if (working) return;
    setWorking(true);
    setError(undefined);
    try {
      await axios.delete(url, { headers: { Accept: 'application/json' } });
    } catch (failure) {
      const status = axios.isAxiosError(failure) ? failure.response?.status : undefined;
      setError(status === 401 || status === 403 || status === 419 ? 'denied' : 'failed');
      return;
    } finally {
      setWorking(false);
    }
    onDeleted();
  }

  return <DestructiveActionDialog title={title} body={t('pbx_lists.delete_body')}
    cancelLabel={t('common.cancel')} confirmLabel={t('common.delete')} workingLabel={t('queue_page.deleting')}
    retryLabel={t('queue_page.retry')} working={working}
    error={error ? t('pbx_lists.delete_' + error) : undefined}
    onCancel={onCancel} onConfirm={() => void remove()} />;
}
