import {useTranslation} from 'react-i18next';
import {Button} from '@/design-system/components/Button.tsx';
import {Card} from '@/design-system/components/Card.tsx';
import {InlineAlert} from '@/design-system/components/InlineAlert.tsx';
import {formatDateTime} from '@/i18n/format.ts';
import {isActive, type ProspectingStatus} from '@/modules/Prospecting/domain/company.ts';
import {useTask} from '@/modules/Prospecting/hooks/useProspecting.ts';

/** Zone recherchée (lue dans `prospecting.yaml`), lancement du scan et état du dernier. */
export function ScanPanel({status}: {status: ProspectingStatus}) {
  const {t} = useTranslation();
  const {latest, start} = useTask('scan', true);
  const ready = status.search !== null && status.sirene_key && status.settings_error === null;

  return (
    <Card title={t('prospecting.scan.title')} className="js-scan">
      <div className="js-stack">
        {status.search && (
          <p>
            {t('prospecting.scan.zone', {
              radius: status.search.radius_km,
              commune: status.search.point_reference,
              departments: status.search.departments.join(', ')
            })}
          </p>
        )}
        {status.settings_error && <InlineAlert tone="danger">{status.settings_error}</InlineAlert>}
        {!status.search && !status.settings_error && (
          <InlineAlert tone="warning">{t('prospecting.scan.noSettings')}</InlineAlert>
        )}
        {!status.sirene_key && <InlineAlert tone="warning">{t('prospecting.scan.noKey')}</InlineAlert>}

        {latest?.status === 'queued' && <InlineAlert>{t('prospecting.scan.queued')}</InlineAlert>}
        {latest?.status === 'running' && (
          <InlineAlert>
            {t('prospecting.scan.running', {processed: latest.processed, total: latest.total ?? '?'})}
          </InlineAlert>
        )}
        {latest?.status === 'done' && (
          <InlineAlert tone="success">
            {t('prospecting.scan.done', {
              date: formatDateTime(latest.finished_at),
              added: latest.result?.added ?? 0,
              communes: latest.result?.communes ?? 0
            })}
            {(latest.result?.rejected_queries ?? 0) > 0 &&
              ` ${t('prospecting.scan.rejected', {count: latest.result?.rejected_queries})}`}
          </InlineAlert>
        )}
        {latest?.status === 'failed' && (
          <InlineAlert tone="danger">{t('prospecting.scan.failed', {message: latest.error})}</InlineAlert>
        )}
        {start.isError && <InlineAlert tone="danger">{start.error.message}</InlineAlert>}

        <div>
          <Button
            variant="primary"
            size="sm"
            disabled={!ready || start.isPending || isActive(latest)}
            onClick={() => start.mutate()}
          >
            {t('prospecting.scan.start')}
          </Button>
        </div>
      </div>
    </Card>
  );
}
