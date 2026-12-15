import {useState} from 'react';
import {useTranslation} from 'react-i18next';
import {Button} from '@/design-system/components/Button.tsx';
import {Card} from '@/design-system/components/Card.tsx';
import {InlineAlert} from '@/design-system/components/InlineAlert.tsx';
import {formatDateTime} from '@/i18n/format.ts';
import {isActive} from '@/modules/Prospecting/domain/company.ts';
import {useTask} from '@/modules/Prospecting/hooks/useProspecting.ts';

/** Qualification en lot des sites que vous avez enregistrés, après confirmation du périmètre. */
export function QualificationPanel() {
  const {t} = useTranslation();
  const {latest, start} = useTask('qualification', true);
  const [confirming, setConfirming] = useState(false);

  return (
    <Card title={t('prospecting.batch.title')}>
      <div className="js-stack">
        <p className="js-form-hint">{t('prospecting.batch.hint')}</p>
        {latest?.status === 'queued' && <InlineAlert>{t('prospecting.batch.queued')}</InlineAlert>}
        {latest?.status === 'running' && (
          <InlineAlert>
            {t('prospecting.batch.running', {processed: latest.processed, total: latest.total ?? '?'})}
          </InlineAlert>
        )}
        {latest?.status === 'done' && (
          <InlineAlert tone="success">
            {t('prospecting.batch.done', {
              date: formatDateTime(latest.finished_at),
              evaluated: latest.result?.evaluated ?? 0,
              unreadable: latest.result?.unreadable ?? 0,
              skipped: latest.result?.skipped ?? 0,
              errors: latest.result?.errors ?? 0
            })}
          </InlineAlert>
        )}
        {latest?.status === 'failed' && <InlineAlert tone="danger">{latest.error}</InlineAlert>}
        {start.isError && <InlineAlert tone="danger">{start.error.message}</InlineAlert>}
        {confirming ? (
          <>
            <p>{t('prospecting.batch.scope')}</p>
            <div className="js-filters-actions">
              <Button
                size="sm"
                variant="primary"
                onClick={() => {
                  setConfirming(false);
                  start.mutate();
                }}
              >
                {t('prospecting.batch.confirm')}
              </Button>
              <Button size="sm" variant="ghost" onClick={() => setConfirming(false)}>
                {t('prospecting.batch.cancel')}
              </Button>
            </div>
          </>
        ) : (
          <div>
            <Button size="sm" disabled={start.isPending || isActive(latest)} onClick={() => setConfirming(true)}>
              {t('prospecting.batch.start')}
            </Button>
          </div>
        )}
      </div>
    </Card>
  );
}
