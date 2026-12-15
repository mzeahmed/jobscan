import {useTranslation} from 'react-i18next';
import {Button} from '@/design-system/components/Button.tsx';
import {Card} from '@/design-system/components/Card.tsx';
import {InlineAlert} from '@/design-system/components/InlineAlert.tsx';
import {formatDateTime} from '@/i18n/format.ts';
import {isActive} from '@/modules/Prospecting/domain/company.ts';
import {useTask} from '@/modules/Prospecting/hooks/useProspecting.ts';

/** Calcul des trajets en voiture, à la demande. Les adresses des entreprises sont envoyées à des services publics. */
export function DistancePanel() {
  const {t} = useTranslation();
  const {latest, start} = useTask('distances', true);

  return (
    <Card title={t('prospecting.travel.title')}>
      <div className="js-stack">
        <p className="js-form-hint">{t('prospecting.travel.hint')}</p>
        {latest?.status === 'queued' && <InlineAlert>{t('prospecting.travel.queued')}</InlineAlert>}
        {latest?.status === 'running' && (
          <InlineAlert>
            {t('prospecting.travel.running', {processed: latest.processed, total: latest.total ?? '?'})}
          </InlineAlert>
        )}
        {latest?.status === 'done' && (
          <InlineAlert tone="success">
            {t('prospecting.travel.done', {
              date: formatDateTime(latest.finished_at),
              located: latest.result?.located ?? 0,
              unknown: latest.result?.unknown ?? 0
            })}
          </InlineAlert>
        )}
        {latest?.status === 'failed' && <InlineAlert tone="danger">{latest.error}</InlineAlert>}
        {start.isError && <InlineAlert tone="danger">{start.error.message}</InlineAlert>}
        <div>
          <Button size="sm" disabled={start.isPending || isActive(latest)} onClick={() => start.mutate()}>
            {t('prospecting.travel.start')}
          </Button>
        </div>
      </div>
    </Card>
  );
}
