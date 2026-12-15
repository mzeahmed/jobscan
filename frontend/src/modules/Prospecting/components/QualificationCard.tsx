import {useTranslation} from 'react-i18next';
import {useMutation, useQueryClient} from '@tanstack/react-query';
import {useAuth} from '@/auth/useAuth.ts';
import {Button} from '@/design-system/components/Button.tsx';
import {Card} from '@/design-system/components/Card.tsx';
import {InlineAlert} from '@/design-system/components/InlineAlert.tsx';
import {formatDateTime} from '@/i18n/format.ts';
import {qualifyCompany} from '@/modules/Prospecting/api/prospectingApi.ts';
import type {CompanyDetail} from '@/modules/Prospecting/domain/company.ts';
import {companyKey} from '@/modules/Prospecting/hooks/useProspecting.ts';

/** Score d'après le site officiel, lu à la demande. Chaque point est justifié ; ce qui manque est dit « non trouvé ». */
export function QualificationCard({company}: {company: CompanyDetail}) {
  const {t} = useTranslation();
  const {token} = useAuth();
  const queryClient = useQueryClient();
  const analyse = useMutation({
    mutationFn: () => qualifyCompany(token, company.id),
    onSuccess: async (result) => {
      queryClient.setQueryData(companyKey(company.id), {company: result.company});
      await queryClient.invalidateQueries({queryKey: ['prospecting', 'companies']});
    }
  });
  const result = company.qualification;

  return (
    <Card title={t('prospecting.qualification.title')}>
      <div className="js-stack">
        <p className="js-form-hint">{t('prospecting.qualification.hint')}</p>
        {result && (
          <>
            <p>
              <strong>{t('prospecting.qualification.score', {score: result.score})}</strong>{' '}
              <span className="js-form-hint">
                {t('prospecting.qualification.read', {count: result.pages, date: formatDateTime(result.at)})}
              </span>
            </p>
            <ul className="js-contact-list">
              {result.signals.map((signal) => (
                <li key={signal.label} className="js-contact">
                  <strong>
                    {signal.label} (+{signal.weight})
                  </strong>
                  <span className="js-form-hint">{signal.evidence}</span>
                </li>
              ))}
            </ul>
            {result.unknown.length > 0 && (
              <p>{t('prospecting.qualification.unknown', {items: result.unknown.join(', ')})}</p>
            )}
          </>
        )}
        {analyse.isError && <InlineAlert tone="danger">{analyse.error.message}</InlineAlert>}
        <div>
          <Button size="sm" disabled={company.website === null || analyse.isPending} onClick={() => analyse.mutate()}>
            {t(analyse.isPending ? 'prospecting.qualification.running' : 'prospecting.qualification.run')}
          </Button>
        </div>
        {company.website === null && <p className="js-form-hint">{t('prospecting.qualification.noWebsite')}</p>}
      </div>
    </Card>
  );
}
