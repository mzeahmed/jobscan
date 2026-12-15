import {type SubmitEvent, useState} from 'react';
import {Link, useNavigate, useParams} from 'react-router-dom';
import {useTranslation} from 'react-i18next';
import {useMutation, useQueryClient} from '@tanstack/react-query';
import {useAuth} from '@/auth/useAuth.ts';
import {Button} from '@/design-system/components/Button.tsx';
import {Card} from '@/design-system/components/Card.tsx';
import {InlineAlert} from '@/design-system/components/InlineAlert.tsx';
import {SelectField} from '@/design-system/components/SelectField.tsx';
import {Skeleton} from '@/design-system/components/Skeleton.tsx';
import {TextField} from '@/design-system/components/TextField.tsx';
import {formatDateTime, todayInput} from '@/i18n/format.ts';
import {NotFoundPage} from '@/layout/pages/NotFoundPage.tsx';
import {changeOutreachStatus, deleteOutreach, updateOutreach} from '@/modules/Prospecting/api/outreachApi.ts';
import {FollowUpCard} from '@/modules/Prospecting/components/FollowUpCard.tsx';
import {MessageForm} from '@/modules/Prospecting/components/MessageForm.tsx';
import type {Outreach, OutreachPatch} from '@/modules/Prospecting/domain/outreach.ts';
import {useOutreach, useOutreachAction} from '@/modules/Prospecting/hooks/useOutreach.ts';

export function OutreachPage() {
  const id = Number(useParams().id);

  return Number.isInteger(id) && id > 0 ? <Loaded id={id} /> : <NotFoundPage />;
}

function Loaded({id}: {id: number}) {
  const {t} = useTranslation();
  const {data, error} = useOutreach(id);
  const outreach = data?.outreach;

  return (
    <>
      <div className="js-page-header">
        <div className="js-page-eyebrow">
          {outreach ? (
            <Link to={`/companies/${outreach.company.id}`}>← {outreach.company.name}</Link>
          ) : (
            t('prospecting.eyebrow')
          )}
        </div>
        <h1 className="js-page-title">{outreach?.target_role ?? t('prospecting.outreach.single')}</h1>
        {outreach && <p className="js-page-subtitle">{outreach.status.label}</p>}
      </div>

      {error && <InlineAlert tone="danger">{error.message}</InlineAlert>}
      {!error && !outreach && <Skeleton shape="block" />}

      {outreach && (
        <div className="js-detail-layout">
          <div className="js-stack">
            <Card title={t('prospecting.outreach.message')}>
              {outreach.editable ? (
                // La clé suit ce qui est enregistré : le formulaire repart de la version du serveur.
                <MessageForm
                  key={JSON.stringify([outreach.subject, outreach.body, outreach.contact_id, outreach.target_role])}
                  outreach={outreach}
                />
              ) : (
                <div className="js-stack">
                  <p>
                    <strong>{outreach.subject}</strong>
                  </p>
                  <p className="js-sent-body">{outreach.body}</p>
                </div>
              )}
            </Card>
          </div>
          <div className="js-stack">
            {!outreach.editable && (
              <FollowUpCard
                key={`${outreach.follow_up_at}-${outreach.follow_up.count}-${outreach.status.value}`}
                outreach={outreach}
              />
            )}
            {!outreach.editable && (
              <Card title={t('prospecting.outreach.next')}>
                <StatusForm key={outreach.status.value} outreach={outreach} />
              </Card>
            )}
            <Card title={t('prospecting.outreach.tracking')}>
              <TrackingForm key={outreach.updated_at} outreach={outreach} />
            </Card>
            <Card title={t('prospecting.outreach.history')}>
              <ul className="js-contact-list">
                {outreach.history.map((change, index) => (
                  <li key={index} className="js-contact">
                    <strong>{change.to.label}</strong>
                    <span className="js-form-hint">{formatDateTime(change.at)}</span>
                    {change.note && <span>{change.note}</span>}
                  </li>
                ))}
              </ul>
            </Card>
            {outreach.editable && <DeleteDraft outreach={outreach} />}
          </div>
        </div>
      )}
    </>
  );
}

function TrackingForm({outreach}: {outreach: Outreach}) {
  const {t} = useTranslation();
  const save = useOutreachAction<OutreachPatch>(outreach.id, (token, patch) =>
    updateOutreach(token, outreach.id, patch)
  );
  const none = {value: '', label: t('prospecting.outreach.none')};

  function handleSubmit(event: SubmitEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    const read = (name: string) => String(data.get(name) ?? '').trim() || null;

    save.mutate({
      channel: read('channel'),
      notes: read('notes'),
      ...(outreach.options.cv_versions.length > 0 ? {cv: read('cv')} : {})
    });
  }

  return (
    <form className="js-form" onSubmit={handleSubmit} aria-label={t('prospecting.outreach.tracking')}>
      <SelectField
        name="channel"
        label={t('prospecting.outreach.channel')}
        defaultValue={outreach.channel ?? ''}
        options={[none, ...outreach.options.channels]}
      />
      {outreach.options.cv_versions.length > 0 && (
        <SelectField
          name="cv"
          label={t('prospecting.outreach.cv')}
          defaultValue={outreach.cv?.id ?? ''}
          options={[none, ...outreach.options.cv_versions.map((cv) => ({value: cv.id, label: cv.label}))]}
        />
      )}
      {outreach.cv && <p className="js-form-hint">{t('prospecting.outreach.attach', {cv: outreach.cv.label})}</p>}
      <div className="js-field">
        <label className="js-field-label" htmlFor="outreach-notes">
          {t('prospecting.detail.notes')}
        </label>
        <textarea
          id="outreach-notes"
          name="notes"
          className="js-input js-textarea"
          rows={4}
          maxLength={20000}
          defaultValue={outreach.notes ?? ''}
        />
      </div>
      {save.isError && <InlineAlert tone="danger">{save.error.message}</InlineAlert>}
      <div>
        <Button type="submit" size="sm" disabled={save.isPending}>
          {t('prospecting.outreach.saveTracking')}
        </Button>
      </div>
    </form>
  );
}

/** Seules les transitions que l'API autorise sont proposées. */
function StatusForm({outreach}: {outreach: Outreach}) {
  const {t} = useTranslation();
  const change = useOutreachAction<{status: string; at?: string; note?: string}>(outreach.id, (token, input) =>
    changeOutreachStatus(token, outreach.id, input)
  );

  if (outreach.allowed_transitions.length === 0) {
    return <p>{t('prospecting.outreach.final')}</p>;
  }

  function handleSubmit(event: SubmitEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    const at = String(data.get('at') ?? '');
    const note = String(data.get('note') ?? '').trim();

    change.mutate({
      status: String(data.get('status')),
      ...(at === '' ? {} : {at}),
      ...(note === '' ? {} : {note})
    });
  }

  return (
    <form className="js-form" onSubmit={handleSubmit} aria-label={t('prospecting.outreach.next')}>
      <SelectField
        name="status"
        label={t('prospecting.outreach.newStatus')}
        required
        defaultValue=""
        options={[{value: '', label: t('prospecting.outreach.none')}, ...outreach.allowed_transitions]}
      />
      <TextField name="at" type="date" label={t('prospecting.outreach.statusDate')} max={todayInput()} />
      <TextField name="note" label={t('prospecting.outreach.note')} maxLength={500} />
      {change.isError && <InlineAlert tone="danger">{change.error.message}</InlineAlert>}
      <div>
        <Button type="submit" variant="primary" size="sm" disabled={change.isPending}>
          {t('prospecting.outreach.record')}
        </Button>
      </div>
    </form>
  );
}

function DeleteDraft({outreach}: {outreach: Outreach}) {
  const {t} = useTranslation();
  const {token} = useAuth();
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const [asking, setAsking] = useState(false);
  const remove = useMutation({
    mutationFn: () => deleteOutreach(token, outreach.id),
    onSuccess: async () => {
      await navigate(`/companies/${outreach.company.id}`);
      queryClient.removeQueries({queryKey: ['prospecting', 'outreach', outreach.id]});
      await queryClient.invalidateQueries({queryKey: ['prospecting']});
    }
  });

  if (!asking) {
    return (
      <div>
        <Button size="sm" variant="danger-ghost" onClick={() => setAsking(true)}>
          {t('prospecting.outreach.delete')}
        </Button>
      </div>
    );
  }

  return (
    <div className="js-stack">
      <InlineAlert tone="warning">{t('prospecting.outreach.confirmDelete')}</InlineAlert>
      {remove.isError && <InlineAlert tone="danger">{remove.error.message}</InlineAlert>}
      <div className="js-contact-actions">
        <Button size="sm" variant="danger" disabled={remove.isPending} onClick={() => remove.mutate()}>
          {t('prospecting.contacts.confirm')}
        </Button>
        <Button size="sm" variant="ghost" onClick={() => setAsking(false)}>
          {t('prospecting.contacts.cancel')}
        </Button>
      </div>
    </div>
  );
}
