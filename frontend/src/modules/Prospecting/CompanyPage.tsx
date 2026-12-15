import {type SubmitEvent} from 'react';
import {Link, useParams} from 'react-router-dom';
import {useTranslation} from 'react-i18next';
import {fieldErrors} from '@/api/apiErrors.ts';
import {Button} from '@/design-system/components/Button.tsx';
import {Card} from '@/design-system/components/Card.tsx';
import {InlineAlert} from '@/design-system/components/InlineAlert.tsx';
import {SelectField} from '@/design-system/components/SelectField.tsx';
import {Skeleton} from '@/design-system/components/Skeleton.tsx';
import {TextField} from '@/design-system/components/TextField.tsx';
import {NotFoundPage} from '@/layout/pages/NotFoundPage.tsx';
import {ContactsCard} from '@/modules/Prospecting/components/ContactsCard.tsx';
import {OutreachCard} from '@/modules/Prospecting/components/OutreachCard.tsx';
import {QualificationCard} from '@/modules/Prospecting/components/QualificationCard.tsx';
import {WebsiteDiscoveryCard} from '@/modules/Prospecting/components/WebsiteDiscoveryCard.tsx';
import type {CompanyDetail} from '@/modules/Prospecting/domain/company.ts';
import {useCompany, useUpdateCompany} from '@/modules/Prospecting/hooks/useProspecting.ts';

export function CompanyPage() {
  const id = Number(useParams().id);

  // Un identifiant invalide n'appelle jamais l'API.
  return Number.isInteger(id) && id > 0 ? <Company id={id} /> : <NotFoundPage />;
}

function Company({id}: {id: number}) {
  const {t} = useTranslation();
  const {data, error} = useCompany(id);
  const company = data?.company;

  return (
    <>
      <div className="js-page-header">
        <div className="js-page-eyebrow">
          <Link to="/companies">← {t('prospecting.title')}</Link>
        </div>
        <h1 className="js-page-title">{company?.name ?? t('prospecting.detail.title')}</h1>
        {company && <p className="js-page-subtitle">{company.nature.label}</p>}
      </div>

      {error && <InlineAlert tone="danger">{t('prospecting.loadFailed', {message: error.message})}</InlineAlert>}
      {!error && !company && <Skeleton shape="block" />}

      {company && (
        <div className="js-detail-layout">
          <div className="js-stack">
            <Card title={t('prospecting.detail.yours')}>
              <CompanyForm company={company} />
            </Card>
            <WebsiteDiscoveryCard key={company.id} company={company} />
            <QualificationCard company={company} />
            <ContactsCard companyId={company.id} contacts={company.contacts} />
            <OutreachCard company={company} />
          </div>
          <Card title={t('prospecting.detail.legal')}>
            <LegalData company={company} />
          </Card>
        </div>
      )}
    </>
  );
}

function LegalData({company}: {company: CompanyDetail}) {
  const {t} = useTranslation();
  const rows: [string, string | null][] = [
    ['siret', company.siret],
    ['siren', company.siren],
    ['address', [company.address, company.postal_code, company.commune].filter(Boolean).join(' ') || null],
    ['activity', [company.naf_code, company.naf_label].filter(Boolean).join(' — ') || null],
    ['employees', company.employee_range],
    [
      'travel',
      company.travel
        ? t(company.travel.precise ? 'prospecting.travel.value' : 'prospecting.travel.approximate', {
            minutes: Math.round(company.travel.minutes),
            km: Math.round(company.travel.km)
          })
        : null
    ],
    ['headquarters', t(company.headquarters ? 'prospecting.yes' : 'prospecting.no')],
    ['foundedAt', company.founded_at]
  ];

  return (
    <dl className="js-company-data">
      {rows.map(([key, value]) => (
        <div key={key}>
          <dt>{t(`prospecting.detail.${key}`)}</dt>
          <dd>{value ?? t('prospecting.unknown')}</dd>
        </div>
      ))}
    </dl>
  );
}

/**
 * Chaque champ repart de sa valeur enregistrée quand elle change, et garde la saisie en cas d'erreur. Enregistrer un site
 * proposé n'efface pas des notes en cours de saisie.
 */
function CompanyForm({company}: {company: CompanyDetail}) {
  const {t} = useTranslation();
  const update = useUpdateCompany(company.id);
  const errors = fieldErrors(update.error);

  function handleSubmit(event: SubmitEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    const read = (name: string) => String(data.get(name) ?? '').trim();

    update.mutate({status: read('status'), website: read('website') || null, notes: read('notes') || null});
  }

  return (
    <form className="js-form" onSubmit={handleSubmit}>
      <SelectField
        key={`status-${company.status.value}`}
        name="status"
        label={t('prospecting.filters.status')}
        defaultValue={company.status.value}
        options={company.statuses}
      />
      <TextField
        key={`website-${company.website ?? ''}`}
        name="website"
        type="url"
        label={t('prospecting.detail.website')}
        maxLength={255}
        defaultValue={company.website ?? ''}
        error={errors.website}
      />
      {company.website && (
        <p className="js-form-hint">
          <a href={company.website} target="_blank" rel="noopener noreferrer">
            {t('prospecting.detail.visit')}
          </a>
        </p>
      )}
      <div className="js-field">
        <label className="js-field-label" htmlFor="notes">
          {t('prospecting.detail.notes')}
        </label>
        <textarea
          key={`notes-${company.notes ?? ''}`}
          id="notes"
          name="notes"
          className="js-input js-textarea"
          rows={6}
          maxLength={20000}
          defaultValue={company.notes ?? ''}
          aria-invalid={errors.notes ? true : undefined}
        />
        {errors.notes && <p className="js-field-error">{errors.notes}</p>}
      </div>

      {update.isError && !Object.keys(errors).length && <InlineAlert tone="danger">{update.error.message}</InlineAlert>}
      {update.isSuccess && <InlineAlert tone="success">{update.data.message}</InlineAlert>}

      <div>
        <Button type="submit" variant="primary" size="sm" disabled={update.isPending}>
          {t('prospecting.detail.save')}
        </Button>
      </div>
    </form>
  );
}
