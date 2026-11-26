import {type SubmitEvent, useState} from 'react';
import {Link, useNavigate} from 'react-router-dom';
import {useTranslation} from 'react-i18next';
import {useMutation, useQuery, useQueryClient} from '@tanstack/react-query';
import {useAuth} from '@/auth/useAuth.ts';
import {Button} from '@/design-system/components/Button.tsx';
import {Card} from '@/design-system/components/Card.tsx';
import {InlineAlert} from '@/design-system/components/InlineAlert.tsx';
import {TextField} from '@/design-system/components/TextField.tsx';
import {addCompany, searchRegistry} from '@/modules/Prospecting/api/prospectingApi.ts';

/**
 * Ajout d'une entreprise que le scan n'a pas trouvée. `initial` (nom venu d'une offre) remplit le champ, mais la
 * recherche ne part qu'à votre demande, et c'est vous qui choisissez l'établissement.
 */
export function RegistryCard({initial}: {initial: string}) {
  const {t} = useTranslation();
  const {token} = useAuth();
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const [text, setText] = useState(initial);
  const [query, setQuery] = useState('');
  const results = useQuery({
    queryKey: ['prospecting', 'registry', query],
    queryFn: () => searchRegistry(token, query),
    enabled: query !== '' && token !== null,
    retry: false
  });
  const add = useMutation({
    mutationFn: (siret: string) => addCompany(token, siret),
    onSuccess: async (result) => {
      await queryClient.invalidateQueries({queryKey: ['prospecting']});
      await navigate(`/companies/${result.id}`);
    }
  });

  function handleSubmit(event: SubmitEvent<HTMLFormElement>) {
    event.preventDefault();
    setQuery(text.trim());
  }

  return (
    <Card title={t('prospecting.registry.title')}>
      <div className="js-stack">
        <p className="js-form-hint">{t('prospecting.registry.hint')}</p>
        <form className="js-form" onSubmit={handleSubmit} aria-label={t('prospecting.registry.title')} noValidate>
          <TextField
            label={t('prospecting.registry.query')}
            maxLength={100}
            value={text}
            onChange={(event) => setText(event.target.value)}
          />
          <div>
            <Button type="submit" size="sm" disabled={text.trim().length < 3 || results.isFetching}>
              {t('prospecting.registry.search')}
            </Button>
          </div>
        </form>
        {results.isError && <InlineAlert tone="danger">{results.error.message}</InlineAlert>}
        {add.isError && <InlineAlert tone="danger">{add.error.message}</InlineAlert>}
        {results.data?.items.length === 0 && <InlineAlert>{t('prospecting.registry.none')}</InlineAlert>}
        {results.data && results.data.items.length > 0 && (
          <ul className="js-contact-list">
            {results.data.items.map((item) => (
              <li key={item.siret} className="js-contact js-officer" aria-label={item.name}>
                <span>
                  <strong>{item.name}</strong>
                  <span className="js-form-hint">
                    {' '}
                    {[item.commune, item.activity, item.siret].filter(Boolean).join(' · ')}
                  </span>
                </span>
                {item.company_id === null ? (
                  <Button size="sm" disabled={add.isPending} onClick={() => add.mutate(item.siret)}>
                    {t('prospecting.registry.add')}
                  </Button>
                ) : (
                  <Link to={`/companies/${item.company_id}`}>{t('prospecting.registry.open')}</Link>
                )}
              </li>
            ))}
          </ul>
        )}
      </div>
    </Card>
  );
}
