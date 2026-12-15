import {type SubmitEvent, useState} from 'react';
import {useTranslation} from 'react-i18next';
import {fieldErrors} from '@/api/apiErrors.ts';
import {Button} from '@/design-system/components/Button.tsx';
import {InlineAlert} from '@/design-system/components/InlineAlert.tsx';
import {SelectField} from '@/design-system/components/SelectField.tsx';
import {TextField} from '@/design-system/components/TextField.tsx';
import {todayInput} from '@/i18n/format.ts';
import {changeOutreachStatus, updateOutreach} from '@/modules/Prospecting/api/outreachApi.ts';
import {mailtoLink, type Outreach, type OutreachPatch} from '@/modules/Prospecting/domain/outreach.ts';
import {useOutreachAction} from '@/modules/Prospecting/hooks/useOutreach.ts';

/**
 * Brouillon : modification, copie vers votre messagerie, puis déclaration de l'envoi. Tant que des changements ne sont
 * pas enregistrés, la copie, le lien de messagerie et la déclaration sont bloqués : vous envoyez ce qui est conservé.
 */
export function MessageForm({outreach}: {outreach: Outreach}) {
  const {t} = useTranslation();
  const [role, setRole] = useState(outreach.target_role);
  const [contactId, setContactId] = useState(outreach.contact_id === null ? '' : String(outreach.contact_id));
  const [subject, setSubject] = useState(outreach.subject);
  const [body, setBody] = useState(outreach.body);
  const [confirmed, setConfirmed] = useState(false);
  const [copied, setCopied] = useState<'subject' | 'body' | 'failed' | null>(null);
  const [sentOn, setSentOn] = useState('');
  const save = useOutreachAction<OutreachPatch>(outreach.id, (token, patch) =>
    updateOutreach(token, outreach.id, patch)
  );
  const declare = useOutreachAction<string>(outreach.id, (token, at) =>
    changeOutreachStatus(token, outreach.id, {status: 'applied', ...(at === '' ? {} : {at})})
  );
  const errors = fieldErrors(save.error);
  const recipient = contactId === '' ? null : Number(contactId);
  const dirty =
    role !== outreach.target_role ||
    recipient !== outreach.contact_id ||
    subject !== outreach.subject ||
    body !== outreach.body;
  const quality = outreach.email_quality;
  const canOpenMail = outreach.email !== null && quality?.level !== 'bad' && (quality?.level !== 'warn' || confirmed);

  async function copy(what: 'subject' | 'body') {
    try {
      await navigator.clipboard.writeText(what === 'subject' ? subject : body);
      setCopied(what);
    } catch {
      setCopied('failed');
    }
  }

  const patch = (): OutreachPatch => ({role, contact_id: recipient, subject, body});

  function handleSubmit(event: SubmitEvent<HTMLFormElement>) {
    event.preventDefault();
    save.mutate(patch());
  }

  return (
    <div className="js-stack">
      <form className="js-form" onSubmit={handleSubmit} aria-label={t('prospecting.outreach.message')} noValidate>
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
            ...outreach.options.contacts.map((contact) => ({value: String(contact.id), label: contact.label}))
          ]}
        />
        <TextField
          label={t('prospecting.outreach.subject')}
          maxLength={255}
          value={subject}
          onChange={(event) => setSubject(event.target.value)}
          error={errors.subject}
        />
        <div className="js-field">
          <label className="js-field-label" htmlFor="body">
            {t('prospecting.outreach.body')}
          </label>
          <textarea
            id="body"
            className="js-input js-textarea"
            rows={14}
            maxLength={20000}
            value={body}
            onChange={(event) => setBody(event.target.value)}
            aria-invalid={errors.body ? true : undefined}
          />
          {errors.body && <p className="js-field-error">{errors.body}</p>}
        </div>
        {save.isError && !Object.keys(errors).length && <InlineAlert tone="danger">{save.error.message}</InlineAlert>}
        {save.isSuccess && !dirty && <InlineAlert tone="success">{save.data.message}</InlineAlert>}
        <div className="js-contact-actions">
          <Button type="submit" variant="primary" size="sm" disabled={save.isPending || !dirty}>
            {t('prospecting.outreach.save')}
          </Button>
          <Button size="sm" disabled={save.isPending} onClick={() => save.mutate({...patch(), regenerate: true})}>
            {t('prospecting.outreach.regenerate')}
          </Button>
        </div>
      </form>

      <h3 className="js-contact-heading">{t('prospecting.outreach.sendTitle')}</h3>
      <p className="js-form-hint">{t('prospecting.outreach.sendHint')}</p>
      {dirty && <InlineAlert tone="warning">{t('prospecting.outreach.saveFirst')}</InlineAlert>}
      {outreach.email && (
        <p>
          {outreach.email}
          {quality?.note && ` — ${quality.note}`}
        </p>
      )}
      {quality?.level === 'bad' && <InlineAlert tone="danger">{t('prospecting.outreach.badAddress')}</InlineAlert>}
      {quality?.level === 'warn' && (
        <label className="js-checkbox">
          <input type="checkbox" checked={confirmed} onChange={(event) => setConfirmed(event.target.checked)} />
          {t('prospecting.outreach.confirmWarn')}
        </label>
      )}
      <div className="js-contact-actions">
        <Button size="sm" disabled={dirty} onClick={() => void copy('subject')}>
          {t('prospecting.outreach.copySubject')}
        </Button>
        <Button size="sm" disabled={dirty} onClick={() => void copy('body')}>
          {t('prospecting.outreach.copyBody')}
        </Button>
        {canOpenMail && !dirty && (
          <a className="js-btn js-btn-secondary js-btn-sm" href={mailtoLink(outreach.email!, subject, body)}>
            {t('prospecting.outreach.openMail')}
          </a>
        )}
      </div>
      {copied && (
        <InlineAlert tone={copied === 'failed' ? 'danger' : 'success'}>
          {t(`prospecting.outreach.copied.${copied}`)}
        </InlineAlert>
      )}

      <div className="js-form-grid">
        <TextField
          type="date"
          label={t('prospecting.outreach.sentDate')}
          max={todayInput()}
          value={sentOn}
          onChange={(event) => setSentOn(event.target.value)}
        />
      </div>
      {declare.isError && <InlineAlert tone="danger">{declare.error.message}</InlineAlert>}
      <div>
        <Button
          variant="primary"
          size="sm"
          disabled={dirty || declare.isPending}
          onClick={() => declare.mutate(sentOn)}
        >
          {t('prospecting.outreach.declare')}
        </Button>
      </div>
    </div>
  );
}
