import {type SubmitEvent, useMemo} from 'react';
import {Link, useSearchParams} from 'react-router-dom';
import {useTranslation} from 'react-i18next';
import {faBuilding} from '@fortawesome/free-solid-svg-icons';
import {Button} from '@/design-system/components/Button.tsx';
import {Card} from '@/design-system/components/Card.tsx';
import {EmptyState} from '@/design-system/components/EmptyState.tsx';
import {InlineAlert} from '@/design-system/components/InlineAlert.tsx';
import {Pagination} from '@/design-system/components/Pagination.tsx';
import {SelectField} from '@/design-system/components/SelectField.tsx';
import {Skeleton} from '@/design-system/components/Skeleton.tsx';
import {TextField} from '@/design-system/components/TextField.tsx';
import {DistancePanel} from '@/modules/Prospecting/components/DistancePanel.tsx';
import {OutreachList} from '@/modules/Prospecting/components/OutreachList.tsx';
import {QualificationPanel} from '@/modules/Prospecting/components/QualificationPanel.tsx';
import {RegistryCard} from '@/modules/Prospecting/components/RegistryCard.tsx';
import {ScanPanel} from '@/modules/Prospecting/components/ScanPanel.tsx';
import {
  type CompanyFilters,
  companyFiltersToParams,
  defaultCompanyFilters,
  employeeValues,
  minuteValues,
  natureValues,
  parseCompanyFilters,
  statusValues
} from '@/modules/Prospecting/domain/company.ts';
import {useOutreachList} from '@/modules/Prospecting/hooks/useOutreach.ts';
import {useCompanies, useProspectingStatus} from '@/modules/Prospecting/hooks/useProspecting.ts';

export function CompaniesPage() {
  const {t} = useTranslation();
  const [searchParams, setSearchParams] = useSearchParams();
  const filters = useMemo(() => parseCompanyFilters(searchParams), [searchParams]);
  const status = useProspectingStatus();
  const companies = useCompanies(filters, status.data?.enabled === true);
  const outreach = useOutreachList(status.data?.enabled === true).data?.items ?? [];
  const filtered = ['q', 'commune', 'naf', 'nature', 'status', 'employees', 'max_minutes'].some((name) =>
    searchParams.has(name)
  );
  const all = {value: '', label: t('prospecting.filters.all')};

  const apply = (next: CompanyFilters) => setSearchParams(companyFiltersToParams(next));

  function handleSubmit(event: SubmitEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    const params = new URLSearchParams();
    data.forEach((value, name) => params.set(name, String(value)));
    apply(parseCompanyFilters(params));
  }

  const header = (
    <div className="js-page-header">
      <div className="js-page-eyebrow">{t('prospecting.eyebrow')}</div>
      <h1 className="js-page-title">{t('prospecting.title')}</h1>
      {companies.data && (
        <p className="js-page-subtitle" aria-live="polite">
          {t('prospecting.count', {count: companies.data.pagination.total})}
        </p>
      )}
    </div>
  );

  if (status.data && !status.data.enabled) {
    return (
      <>
        {header}
        <EmptyState icon={faBuilding} title={t('prospecting.disabled.title')} text={t('prospecting.disabled.text')} />
      </>
    );
  }

  const error = status.error ?? companies.error;

  return (
    <>
      {header}

      <div className="js-stack">
        {outreach.length > 0 && (
          <Card title={t('prospecting.outreach.mine')}>
            <OutreachList items={outreach} withCompany />
          </Card>
        )}

        {status.data && <ScanPanel status={status.data} />}
        {status.data && <DistancePanel />}
        {status.data && <QualificationPanel />}
        <RegistryCard key={searchParams.get('find') ?? ''} initial={(searchParams.get('find') ?? '').slice(0, 100)} />

        <form
          key={JSON.stringify(filters)}
          className="js-filters"
          onSubmit={handleSubmit}
          aria-label={t('prospecting.filters.label')}
        >
          <TextField
            name="q"
            type="search"
            label={t('prospecting.filters.name')}
            maxLength={100}
            autoComplete="off"
            defaultValue={filters.q}
          />
          <SelectField
            name="commune"
            label={t('prospecting.filters.commune')}
            defaultValue={filters.commune}
            options={[all, ...(companies.data?.communes ?? []).map((value) => ({value, label: value}))]}
          />
          <SelectField
            name="naf"
            label={t('prospecting.filters.naf')}
            defaultValue={filters.naf}
            options={[all, ...(companies.data?.naf_codes ?? []).map((value) => ({value, label: value}))]}
          />
          <SelectField
            name="nature"
            label={t('prospecting.filters.nature')}
            defaultValue={filters.nature}
            options={[all, ...natureValues.map((value) => ({value, label: t(`prospecting.nature.${value}`)}))]}
          />
          <SelectField
            name="employees"
            label={t('prospecting.filters.employees')}
            defaultValue={filters.employees}
            options={[all, ...employeeValues.map((value) => ({value, label: t(`prospecting.employees.${value}`)}))]}
          />
          <SelectField
            name="status"
            label={t('prospecting.filters.status')}
            defaultValue={filters.status}
            options={[all, ...statusValues.map((value) => ({value, label: t(`prospecting.status.${value}`)}))]}
          />
          <SelectField
            name="max_minutes"
            label={t('prospecting.filters.maxMinutes')}
            defaultValue={filters.max_minutes}
            options={[
              all,
              ...minuteValues.map((value) => ({value, label: t('prospecting.filters.minutes', {count: Number(value)})}))
            ]}
          />
          <SelectField
            name="sort"
            label={t('prospecting.filters.sort')}
            defaultValue={filters.sort}
            options={[
              {value: 'name', label: t('prospecting.filters.sortName')},
              {value: 'recent', label: t('prospecting.filters.sortRecent')},
              {value: 'score', label: t('prospecting.filters.sortScore')},
              {value: 'distance', label: t('prospecting.filters.sortDistance')}
            ]}
          />
          <div className="js-filters-actions">
            <Button type="submit" variant="primary" size="sm">
              {t('prospecting.filters.apply')}
            </Button>
            {filtered && (
              <Button size="sm" variant="ghost" onClick={() => apply({...defaultCompanyFilters, sort: filters.sort})}>
                {t('prospecting.filters.reset')}
              </Button>
            )}
          </div>
        </form>

        {error && <InlineAlert tone="danger">{t('prospecting.loadFailed', {message: error.message})}</InlineAlert>}
        {!error && !companies.data && (
          <div role="status" aria-label={t('common.loading')}>
            <Skeleton shape="block" />
          </div>
        )}

        {companies.data && companies.data.items.length === 0 && (
          <EmptyState
            icon={faBuilding}
            title={t('prospecting.empty.title')}
            text={t(filtered ? 'prospecting.empty.filtered' : 'prospecting.empty.none')}
          />
        )}

        {companies.data && companies.data.items.length > 0 && (
          <div aria-busy={companies.isPlaceholderData}>
            <div className="js-table-wrap">
              <table className="js-table js-table-text">
                <caption className="js-visually-hidden">{t('prospecting.table.caption')}</caption>
                <thead>
                  <tr>
                    <th scope="col">{t('prospecting.table.name')}</th>
                    <th scope="col">{t('prospecting.filters.commune')}</th>
                    <th scope="col">{t('prospecting.table.activity')}</th>
                    <th scope="col">{t('prospecting.table.employees')}</th>
                    <th scope="col">{t('prospecting.table.travel')}</th>
                    <th scope="col">{t('prospecting.table.score')}</th>
                    <th scope="col">{t('prospecting.filters.status')}</th>
                  </tr>
                </thead>
                <tbody>
                  {companies.data.items.map((company) => (
                    <tr key={company.id}>
                      <th scope="row">
                        <Link to={`/companies/${company.id}`}>{company.name}</Link>
                      </th>
                      <td>{company.commune ?? t('prospecting.unknown')}</td>
                      <td>{company.naf_label ?? company.naf_code ?? t('prospecting.unknown')}</td>
                      <td>{company.employee_range ?? t('prospecting.unknown')}</td>
                      <td>
                        {company.travel
                          ? t(company.travel.precise ? 'prospecting.travel.value' : 'prospecting.travel.approximate', {
                              minutes: Math.round(company.travel.minutes),
                              km: Math.round(company.travel.km)
                            })
                          : t('prospecting.unknown')}
                      </td>
                      <td>{company.score === null ? t('prospecting.table.unscored') : `${company.score}/10`}</td>
                      <td>{company.status.label}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <Pagination
              page={companies.data.pagination.page}
              totalPages={companies.data.pagination.total_pages}
              onChange={(page) => apply({...filters, page})}
            />
          </div>
        )}
      </div>
    </>
  );
}
