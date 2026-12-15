import {useState} from 'react';
import {useTranslation} from 'react-i18next';
import {Button} from '@/design-system/components/Button.tsx';
import {Card} from '@/design-system/components/Card.tsx';
import {InlineAlert} from '@/design-system/components/InlineAlert.tsx';
import {addContact} from '@/modules/Prospecting/api/contactsApi.ts';
import {ContactForm} from '@/modules/Prospecting/components/ContactForm.tsx';
import {ContactItem} from '@/modules/Prospecting/components/ContactItem.tsx';
import type {Contact, ContactInput} from '@/modules/Prospecting/domain/contact.ts';
import {useContactAction, useOfficers} from '@/modules/Prospecting/hooks/useContacts.ts';

export function ContactsCard({companyId, contacts}: {companyId: number; contacts: Contact[]}) {
  const {t} = useTranslation();
  const [requested, setRequested] = useState(false);
  const officers = useOfficers(companyId, requested);
  const add = useContactAction<ContactInput>(companyId, (token, input) => addContact(token, companyId, input));
  const fromRegistry = useContactAction<ContactInput>(companyId, (token, input) => addContact(token, companyId, input));

  return (
    <Card title={t('prospecting.contacts.title')}>
      <div className="js-stack">
        {contacts.length === 0 && <p>{t('prospecting.contacts.none')}</p>}
        {contacts.length > 0 && (
          <ul className="js-contact-list">
            {contacts.map((contact) => (
              <ContactItem key={contact.id} companyId={companyId} contact={contact} />
            ))}
          </ul>
        )}

        <p className="js-form-hint">{t('prospecting.contacts.officersHint')}</p>
        <div>
          <Button
            size="sm"
            disabled={officers.isFetching}
            onClick={() => (requested ? officers.refetch() : setRequested(true))}
          >
            {t('prospecting.contacts.officers')}
          </Button>
        </div>
        {officers.isError && <InlineAlert tone="danger">{officers.error.message}</InlineAlert>}
        {officers.data?.items.length === 0 && <InlineAlert>{t('prospecting.contacts.noOfficer')}</InlineAlert>}
        {fromRegistry.isError && <InlineAlert tone="danger">{fromRegistry.error.message}</InlineAlert>}
        {officers.data && officers.data.items.length > 0 && (
          <ul className="js-contact-list">
            {officers.data.items.map((officer) => {
              const name = `${officer.first_name} ${officer.last_name}`;

              return (
                <li key={`${name}-${officer.role}`} className="js-contact js-officer" aria-label={name}>
                  <span>
                    <strong>{name}</strong>
                    {officer.role && ` — ${officer.role}`}
                  </span>
                  <Button
                    size="sm"
                    disabled={officer.already_added || fromRegistry.isPending}
                    onClick={() =>
                      fromRegistry.mutate({
                        first_name: officer.first_name,
                        last_name: officer.last_name,
                        role: officer.role,
                        source: 'recherche_entreprises'
                      })
                    }
                  >
                    {t(officer.already_added ? 'prospecting.contacts.added' : 'prospecting.contacts.add')}
                  </Button>
                </li>
              );
            })}
          </ul>
        )}

        <h3 className="js-contact-heading">{t('prospecting.contacts.new')}</h3>
        <ContactForm
          label={t('prospecting.contacts.new')}
          submitLabel={t('prospecting.contacts.add')}
          pending={add.isPending}
          error={add.error}
          onSubmit={(input, reset) => add.mutate(input, {onSuccess: reset})}
        />
        {add.isSuccess && <InlineAlert tone="success">{add.data.message}</InlineAlert>}
      </div>
    </Card>
  );
}
