<?php

declare(strict_types=1);

namespace App\Telegram;

/**
 * Boutons du rappel d'une démarche de prospection. Majuscules : les identifiants sont ceux des démarches, distincts de
 * ceux des offres (`JobKeyboard`) et des candidatures (`ReminderKeyboard`).
 */
final class OutreachKeyboard
{
    public const string DONE = 'R';
    public const string SHORT = 'P';
    public const string LONG = 'Q';

    /** @return array{inline_keyboard: list<list<array{text: string, callback_data: string}>>} */
    public static function forOutreach(int $outreachId): array
    {
        return ['inline_keyboard' => [[
            ['text' => '✅ Relancé', 'callback_data' => self::DONE . $outreachId],
            ['text' => sprintf('⏰ +%d j', ReminderKeyboard::SHORT_DAYS), 'callback_data' => self::SHORT . $outreachId],
            ['text' => sprintf('⏰ +%d j', ReminderKeyboard::LONG_DAYS), 'callback_data' => self::LONG . $outreachId],
        ]]];
    }

    /** @return array{0: string, 1: int}|null */
    public static function parse(string $data): ?array
    {
        if (preg_match('/^([RPQ])(\d{1,12})$/', $data, $matches) !== 1) {
            return null;
        }

        return [$matches[1], (int) $matches[2]];
    }
}
