import {type SubmitEvent} from 'react';
import {useTranslation} from 'react-i18next';
import {fieldErrors} from '@/api/apiErrors.ts';
import {Button} from '@/design-system/components/Button.tsx';
import {InlineAlert} from '@/design-system/components/InlineAlert.tsx';
import {TextField} from '@/design-system/components/TextField.tsx';
import type {Contact, ContactInput} from '@/modules/Prospecting/domain/contact.ts';

interface ContactFormProps {
  contact?: Contact;
  label: string;
  submitLabel: string;
  pending: boolean;
  error: Error | null;
  onSubmit: (input: ContactInput, reset: () => void) => void;
  onCancel?: () => void;
}

const FIELDS = [
  {name: 'first_name', max: 100, type: 'text'},
  {name: 'last_name', max: 100, type: 'text'},
  {name: 'role', max: 150, type: 'text'},
  {name: 'email', max: 180, type: 'email'},
  {name: 'linkedin_url', max: 255, type: 'url'}
] as const;

/** Ajout ou modification d'un contact. La saisie est conservée en cas de refus. */
export function ContactForm({contact, label, submitLabel, pending, error, onSubmit, onCancel}: ContactFormProps) {
  const {t} = useTranslation();
  const errors = fieldErrors(error);

  function handleSubmit(event: SubmitEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    const data = new FormData(form);
    const input: ContactInput = {};

    for (const {name} of FIELDS) {
      input[name] = String(data.get(name) ?? '').trim() || null;
    }

    onSubmit(input, () => form.reset());
  }

  return (
    // La validation est celle du serveur : ses messages s'affichent sous chaque champ.
    <form className="js-form" onSubmit={handleSubmit} aria-label={label} noValidate>
      <div className="js-form-grid">
        {FIELDS.map(({name, max, type}) => (
          <TextField
            key={name}
            name={name}
            type={type}
            maxLength={max}
            autoComplete="off"
            label={t(`prospecting.contacts.${name}`)}
            defaultValue={contact?.[name] ?? ''}
            error={errors[name]}
          />
        ))}
      </div>
      {error && !Object.keys(errors).length && <InlineAlert tone="danger">{error.message}</InlineAlert>}
      <div className="js-contact-actions">
        <Button type="submit" variant="primary" size="sm" disabled={pending}>
          {submitLabel}
        </Button>
        {onCancel && (
          <Button size="sm" variant="ghost" onClick={onCancel}>
            {t('prospecting.contacts.cancel')}
          </Button>
        )}
      </div>
    </form>
  );
}
