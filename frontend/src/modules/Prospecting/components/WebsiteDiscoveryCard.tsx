import {useState} from 'react';
import {useTranslation} from 'react-i18next';
import {useMutation} from '@tanstack/react-query';
import {useAuth} from '@/auth/useAuth.ts';
import {Button} from '@/design-system/components/Button.tsx';
import {Card} from '@/design-system/components/Card.tsx';
import {InlineAlert} from '@/design-system/components/InlineAlert.tsx';
import {findWebsites} from '@/modules/Prospecting/api/prospectingApi.ts';
import type {CompanyDetail} from '@/modules/Prospecting/domain/company.ts';
import {useUpdateCompany} from '@/modules/Prospecting/hooks/useProspecting.ts';

/** Propose des sites possibles, à votre demande. Aucun n’est enregistré sans que vous le choisissiez. */
export function WebsiteDiscoveryCard({company}: {company: CompanyDetail}) {
  const {t} = useTranslation();
  const {token} = useAuth();
  const [confirmed, setConfirmed] = useState(false);
  const search = useMutation({mutationFn: () => findWebsites(token, company.id, confirmed)});
  const save = useUpdateCompany(company.id);

  return (
    <Card title={t('prospecting.discovery.title')}>
      <div className="js-stack">
        <p className="js-form-hint">{t('prospecting.discovery.hint')}</p>
        {company.website !== null && <p className="js-form-hint">{t('prospecting.discovery.replace')}</p>}
        {company.sole_trader && (
          <label>
            <input type="checkbox" checked={confirmed} onChange={(event) => setConfirmed(event.target.checked)} />{' '}
            {t('prospecting.discovery.personalName')}
          </label>
        )}
        <div>
          <Button
            size="sm"
            disabled={search.isPending || (company.sole_trader && !confirmed)}
            onClick={() => search.mutate()}
          >
            {t(search.isPending ? 'prospecting.discovery.searching' : 'prospecting.discovery.search')}
          </Button>
        </div>
        {search.isError && <InlineAlert tone="danger">{search.error.message}</InlineAlert>}
        {search.data && search.data.candidates.length === 0 && (
          <InlineAlert>{t('prospecting.discovery.none', {query: search.data.query})}</InlineAlert>
        )}
        {search.data && search.data.candidates.length > 0 && (
          <ul className="js-contact-list">
            {search.data.candidates.map((candidate) => (
              <li key={candidate.url} className="js-contact" aria-label={candidate.url}>
                <a href={candidate.url} target="_blank" rel="noopener noreferrer">
                  {candidate.url}
                </a>
                <span>{candidate.title}</span>
                <span className="js-form-hint">
                  {t(`prospecting.discovery.confidence.${candidate.confidence}`)} —{' '}
                  {candidate.reasons.map((reason) => t(`prospecting.discovery.reason.${reason}`)).join(', ')}
                </span>
                <div>
                  <Button
                    size="sm"
                    disabled={save.isPending || company.website === candidate.url}
                    onClick={() => save.mutate({website: candidate.url})}
                  >
                    {t(company.website === candidate.url ? 'prospecting.discovery.saved' : 'prospecting.discovery.use')}
                  </Button>
                </div>
              </li>
            ))}
          </ul>
        )}
        {save.isError && <InlineAlert tone="danger">{save.error.message}</InlineAlert>}
      </div>
    </Card>
  );
}
