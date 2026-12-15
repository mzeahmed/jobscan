import {useState} from 'react';
import {useTranslation} from 'react-i18next';
import {Badge} from '@/design-system/components/Badge.tsx';
import {Button} from '@/design-system/components/Button.tsx';
import {InlineAlert} from '@/design-system/components/InlineAlert.tsx';
import {formatDateTime} from '@/i18n/format.ts';
import {deleteContact, opposeContact, updateContact} from '@/modules/Prospecting/api/contactsApi.ts';
import {ContactForm} from '@/modules/Prospecting/components/ContactForm.tsx';
import type {Contact, ContactInput} from '@/modules/Prospecting/domain/contact.ts';
import {useContactAction} from '@/modules/Prospecting/hooks/useContacts.ts';

const TONES = {ok: 'success', warn: 'warning', bad: 'danger'} as const;

type Mode = 'view' | 'edit' | 'delete' | 'oppose';

/** Un contact. Effacer et « ne plus solliciter » demandent une confirmation dans la page. */
export function ContactItem({companyId, contact}: {companyId: number; contact: Contact}) {
  const {t} = useTranslation();
  const [mode, setMode] = useState<Mode>('view');
  const update = useContactAction<ContactInput>(companyId, (token, input) =>
    updateContact(token, companyId, contact.id, input)
  );
  const remove = useContactAction<'delete' | 'oppose'>(companyId, (token, kind) =>
    (kind === 'oppose' ? opposeContact : deleteContact)(token, companyId, contact.id)
  );
  const name = [contact.first_name, contact.last_name].filter(Boolean).join(' ') || (contact.email ?? '');

  if (mode === 'edit') {
    return (
      <li className="js-contact">
        <ContactForm
          contact={contact}
          label={t('prospecting.contacts.editOf', {name})}
          submitLabel={t('prospecting.contacts.save')}
          pending={update.isPending}
          error={update.error}
          onSubmit={(input) => update.mutate(input, {onSuccess: () => setMode('view')})}
          onCancel={() => setMode('view')}
        />
      </li>
    );
  }

  return (
    <li className="js-contact" aria-label={name}>
      <p className="js-contact-name">
        <strong>{name}</strong>
        {contact.role && <span> — {contact.role}</span>}
      </p>
      {contact.email && (
        <p>
          {contact.email}{' '}
          {contact.email_quality && (
            <Badge tone={TONES[contact.email_quality.level]}>
              {t(`prospecting.contacts.quality.${contact.email_quality.level}`)}
              {contact.email_quality.note && ` : ${contact.email_quality.note}`}
            </Badge>
          )}
        </p>
      )}
      {contact.linkedin_url && (
        <p>
          <a href={contact.linkedin_url} target="_blank" rel="noopener noreferrer">
            {t('prospecting.contacts.profile')}
          </a>
        </p>
      )}
      <p className="js-form-hint">
        {t('prospecting.contacts.origin', {source: contact.source, date: formatDateTime(contact.collected_at)})}
      </p>

      {remove.isError && <InlineAlert tone="danger">{remove.error.message}</InlineAlert>}

      {mode === 'view' ? (
        <div className="js-contact-actions">
          <Button size="sm" onClick={() => setMode('edit')}>
            {t('prospecting.contacts.edit')}
          </Button>
          <Button size="sm" variant="ghost" onClick={() => setMode('delete')}>
            {t('prospecting.contacts.delete')}
          </Button>
          <Button size="sm" variant="danger-ghost" onClick={() => setMode('oppose')}>
            {t('prospecting.contacts.oppose')}
          </Button>
        </div>
      ) : (
        <div className="js-stack">
          <InlineAlert tone="warning">
            {t(mode === 'oppose' ? 'prospecting.contacts.confirmOppose' : 'prospecting.contacts.confirmDelete')}
          </InlineAlert>
          <div className="js-contact-actions">
            <Button size="sm" variant="danger" disabled={remove.isPending} onClick={() => remove.mutate(mode)}>
              {t('prospecting.contacts.confirm')}
            </Button>
            <Button size="sm" variant="ghost" onClick={() => setMode('view')}>
              {t('prospecting.contacts.cancel')}
            </Button>
          </div>
        </div>
      )}
    </li>
  );
}
