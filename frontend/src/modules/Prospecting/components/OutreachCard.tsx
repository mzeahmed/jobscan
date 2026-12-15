import {type SubmitEvent, useState} from 'react';
import {useNavigate} from 'react-router-dom';
import {useTranslation} from 'react-i18next';
import {useMutation, useQueryClient} from '@tanstack/react-query';
import {fieldErrors} from '@/api/apiErrors.ts';
import {useAuth} from '@/auth/useAuth.ts';
import {Button} from '@/design-system/components/Button.tsx';
import {Card} from '@/design-system/components/Card.tsx';
import {InlineAlert} from '@/design-system/components/InlineAlert.tsx';
import {SelectField} from '@/design-system/components/SelectField.tsx';
import {TextField} from '@/design-system/components/TextField.tsx';
import {createOutreach, suggestHook} from '@/modules/Prospecting/api/outreachApi.ts';
import {OutreachList} from '@/modules/Prospecting/components/OutreachList.tsx';
import type {CompanyDetail} from '@/modules/Prospecting/domain/company.ts';

/** Démarches d'une entreprise et préparation d'un nouveau brouillon. Rien n'est envoyé. */
export function OutreachCard({company}: {company: CompanyDetail}) {
  const {t} = useTranslation();
  const {token} = useAuth();
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const [role, setRole] = useState('');
  const [hook, setHook] = useState('');
  const [contactId, setContactId] = useState('');
  const suggestion = useMutation({
    mutationFn: () => suggestHook(token, company.id, role.trim()),
    onSuccess: (result) => result.hook && setHook(result.hook)
  });
  const create = useMutation({
    mutationFn: () =>
      createOutreach(token, company.id, {
        role: role.trim(),
        contact_id: contactId === '' ? null : Number(contactId),
        hook: hook.trim() || null
      }),
    onSuccess: async (result) => {
      await queryClient.invalidateQueries({queryKey: ['prospecting']});
      await navigate(`/outreach/${result.outreach.id}`);
    }
  });
  const errors = fieldErrors(create.error);

  function handleSubmit(event: SubmitEvent<HTMLFormElement>) {
    event.preventDefault();
    create.mutate();
  }

  return (
    <Card title={t('prospecting.outreach.title')}>
      <div className="js-stack">
        {company.outreach.length > 0 && <OutreachList items={company.outreach} />}

        <form className="js-form" onSubmit={handleSubmit} aria-label={t('prospecting.outreach.new')} noValidate>
          <h3 className="js-contact-heading">{t('prospecting.outreach.new')}</h3>
          <TextField
            label={t('prospecting.outreach.role')}
            maxLength={150}
            value={role}
            onChange={(event) => setRole(event.target.value)}
            error={errors.role}
          />
          <SelectField
            label={t('prospecting.outreach.recipient')}
            value={contactId}
            onChange={(event) => setContactId(event.target.value)}
            options={[
              {value: '', label: t('prospecting.outreach.noRecipient')},
              ...company.contacts.map((contact) => ({
                value: String(contact.id),
                label: [contact.first_name, contact.last_name].filter(Boolean).join(' ') || (contact.email ?? '')
              }))
            ]}
          />
          <div className="js-field">
            <label className="js-field-label" htmlFor="hook">
              {t('prospecting.outreach.hook')}
            </label>
            <textarea
              id="hook"
              className="js-input js-textarea"
              rows={3}
              maxLength={1000}
              value={hook}
              onChange={(event) => setHook(event.target.value)}
            />
          </div>
          {suggestion.data && (
            <InlineAlert tone={suggestion.data.hook ? 'info' : 'warning'}>{suggestion.data.message}</InlineAlert>
          )}
          {suggestion.isError && <InlineAlert tone="danger">{suggestion.error.message}</InlineAlert>}
          {create.isError && !Object.keys(errors).length && (
            <InlineAlert tone="danger">{create.error.message}</InlineAlert>
          )}
          <div className="js-contact-actions">
            <Button type="submit" variant="primary" size="sm" disabled={create.isPending}>
              {t('prospecting.outreach.create')}
            </Button>
            <Button size="sm" disabled={suggestion.isPending || role.trim() === ''} onClick={() => suggestion.mutate()}>
              {t(suggestion.isPending ? 'prospecting.outreach.suggesting' : 'prospecting.outreach.suggest')}
            </Button>
          </div>
        </form>
      </div>
    </Card>
  );
}
