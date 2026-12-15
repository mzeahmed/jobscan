import {Link} from 'react-router-dom';
import {useTranslation} from 'react-i18next';
import {Badge} from '@/design-system/components/Badge.tsx';
import {formatCalendarDay, formatDateTime} from '@/i18n/format.ts';
import type {OutreachSummary} from '@/modules/Prospecting/domain/outreach.ts';

export function OutreachList({items, withCompany = false}: {items: OutreachSummary[]; withCompany?: boolean}) {
  const {t} = useTranslation();

  return (
    <ul className="js-contact-list">
      {items.map((outreach) => (
        <li key={outreach.id} className="js-contact">
          <Link to={`/outreach/${outreach.id}`}>
            {withCompany ? `${outreach.company.name} — ` : ''}
            {outreach.target_role}
          </Link>
          <span className="js-form-hint">
            {outreach.status.label} · {outreach.recipient ?? t('prospecting.outreach.noRecipient')}
            {outreach.sent_at && ` · ${t('prospecting.outreach.sentOn', {date: formatDateTime(outreach.sent_at)})}`}
          </span>
          {outreach.follow_up_at && (
            <span>
              <Badge tone={outreach.follow_up_due ? 'warning' : 'info'}>
                {t(outreach.follow_up_due ? 'prospecting.followUp.due' : 'prospecting.followUp.planned', {
                  date: formatCalendarDay(outreach.follow_up_at)
                })}
              </Badge>
            </span>
          )}
        </li>
      ))}
    </ul>
  );
}
