<?php

declare(strict_types=1);

namespace App\Reminder;

use App\Entity\Outreach;
use Psr\Log\LoggerInterface;
use App\Notification\TelegramHtml;
use App\Telegram\OutreachKeyboard;
use App\Notification\TelegramNotifier;
use App\Repository\OutreachRepository;

/**
 * Rappels des relances de prospection **que vous avez planifiées**, une seule fois par date. Ni nom, ni adresse, ni
 * texte adressé au contact ne passe par Telegram (un entrepreneur individuel n'est pas nommé). Rien si le module est
 * désactivé.
 */
final readonly class OutreachReminder
{
    public function __construct(
        private OutreachRepository $outreaches,
        private TelegramNotifier $telegram,
        private LoggerInterface $logger,
        private bool $enabled,
    ) {
    }

    public function send(\DateTimeImmutable $now, bool $dryRun = false, int $limit = 10): ReminderResult
    {
        $due = $this->enabled ? $this->outreaches->findDueFollowUps($now, $limit) : [];
        $sent = 0;
        $previews = [];

        foreach ($due as $outreach) {
            $previews[] = $message = $this->message($outreach);
            if ($dryRun) {
                continue;
            }

            if (!$this->telegram->send($message, false, false, OutreachKeyboard::forOutreach((int) $outreach->getId()))) {
                $this->logger->warning('Rappel de relance non marqué : envoi Telegram en échec.', ['outreach' => $outreach->getId()]);

                continue;
            }

            $outreach->markReminded($now);
            ++$sent;
        }

        return new ReminderResult(count($due), $sent, $previews);
    }

    private function message(Outreach $outreach): string
    {
        $lines = [
            '⏰ <b>Relance à faire — candidature spontanée</b>',
            sprintf('<b>%s</b>', TelegramHtml::escape(mb_substr($outreach->getTargetRole(), 0, 150))),
            TelegramHtml::escape($outreach->getCompany()->isSoleTrader()
                ? sprintf('Entrepreneur individuel (démarche n° %d)', $outreach->getId())
                : mb_substr($outreach->getCompany()->getName(), 0, 80)),
        ];

        $sentAt = $outreach->getSentAt();
        if ($sentAt !== null) {
            $lines[] = sprintf('Envoyée le %s · relance n°%d', $sentAt->format('d/m/Y'), $outreach->getFollowUpCount() + 1);
        }

        $lines[] = 'Le message de relance à copier est sur la page de la démarche.';

        return implode("\n", $lines);
    }
}
