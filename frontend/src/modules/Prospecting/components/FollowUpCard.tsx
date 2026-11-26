import {type SubmitEvent, useState} from 'react';
import {useTranslation} from 'react-i18next';
import {Button} from '@/design-system/components/Button.tsx';
import {Card} from '@/design-system/components/Card.tsx';
import {InlineAlert} from '@/design-system/components/InlineAlert.tsx';
import {TextField} from '@/design-system/components/TextField.tsx';
import {formatCalendarDay} from '@/i18n/format.ts';
import {followUp} from '@/modules/Prospecting/api/outreachApi.ts';
import type {FollowUpAction, Outreach} from '@/modules/Prospecting/domain/outreach.ts';
import {useOutreachAction} from '@/modules/Prospecting/hooks/useOutreach.ts';

/** La date est proposée, jamais planifiée sans votre validation. Le message de relance est à copier : rien n'est envoyé. */
export function FollowUpCard({outreach}: {outreach: Outreach}) {
  const {t} = useTranslation();
  const {follow_up: rules, follow_up_at: planned} = outreach;
  const [date, setDate] = useState(planned ?? rules.proposed ?? '');
  const [copied, setCopied] = useState<'subject' | 'body' | 'failed' | null>(null);
  const act = useOutreachAction<FollowUpAction>(outreach.id, (token, action) => followUp(token, outreach.id, action));

  function handleSubmit(event: SubmitEvent<HTMLFormElement>) {
    event.preventDefault();
    act.mutate({action: 'plan', at: date});
  }

  async function copy(what: 'subject' | 'body') {
    try {
      await navigator.clipboard.writeText(rules.message?.[what] ?? '');
      setCopied(what);
    } catch {
      setCopied('failed');
    }
  }

  return (
    <Card title={t('prospecting.followUp.title')}>
      <div className="js-stack">
        <p className="js-form-hint">{t('prospecting.followUp.count', {count: rules.count, max: rules.max})}</p>

        {rules.blocked_reason && <p>{rules.blocked_reason}</p>}

        {!rules.blocked_reason && (
          <>
            {planned ? (
              <InlineAlert tone={outreach.follow_up_due ? 'warning' : 'info'}>
                {t(outreach.follow_up_due ? 'prospecting.followUp.due' : 'prospecting.followUp.planned', {
                  date: formatCalendarDay(planned)
                })}
              </InlineAlert>
            ) : (
              <p>{t('prospecting.followUp.notPlanned')}</p>
            )}

            <form className="js-form" onSubmit={handleSubmit} aria-label={t('prospecting.followUp.title')} noValidate>
              <TextField
                type="date"
                label={t('prospecting.followUp.date')}
                value={date}
                onChange={(event) => setDate(event.target.value)}
              />
              <div className="js-contact-actions">
                <Button type="submit" variant="primary" size="sm" disabled={act.isPending || date === ''}>
                  {t(planned ? 'prospecting.followUp.move' : 'prospecting.followUp.plan')}
                </Button>
                {planned && (
                  <>
                    <Button size="sm" disabled={act.isPending} onClick={() => act.mutate({action: 'done'})}>
                      {t('prospecting.followUp.done')}
                    </Button>
                    <Button
                      size="sm"
                      variant="ghost"
                      disabled={act.isPending}
                      onClick={() => act.mutate({action: 'cancel'})}
                    >
                      {t('prospecting.followUp.cancel')}
                    </Button>
                  </>
                )}
              </div>
            </form>
          </>
        )}

        {act.isError && <InlineAlert tone="danger">{act.error.message}</InlineAlert>}

        {rules.message && (
          <div className="js-stack">
            <h3 className="js-contact-heading">{t('prospecting.followUp.message')}</h3>
            <p>
              <strong>{rules.message.subject}</strong>
            </p>
            <p className="js-sent-body">{rules.message.body}</p>
            <div className="js-contact-actions">
              <Button size="sm" onClick={() => void copy('subject')}>
                {t('prospecting.followUp.copySubject')}
              </Button>
              <Button size="sm" onClick={() => void copy('body')}>
                {t('prospecting.followUp.copyBody')}
              </Button>
            </div>
            {copied && (
              <InlineAlert tone={copied === 'failed' ? 'danger' : 'success'}>
                {t(`prospecting.outreach.copied.${copied}`)}
              </InlineAlert>
            )}
          </div>
        )}
      </div>
    </Card>
  );
}
