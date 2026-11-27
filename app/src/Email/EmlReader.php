<?php

declare(strict_types=1);

namespace App\Email;

use DirectoryTree\ImapEngine\FileMessage;

/** Lit un email enregistré dans un fichier `.eml`, comme le client IMAP le ferait depuis la boîte. */
final class EmlReader
{
    private const int MAX_BYTES = 5_000_000;

    /** @throws \RuntimeException fichier illisible ou trop gros */
    public function read(string $path): EmailMessage
    {
        if (!is_file($path) || !is_readable($path) || filesize($path) > self::MAX_BYTES) {
            throw new \RuntimeException('Fichier illisible, ou de plus de 5 Mo.');
        }

        $message = new FileMessage((string) file_get_contents($path));
        $from = $message->from()?->email() ?? '';
        if ($from === '') {
            throw new \RuntimeException('Ce fichier n\'a pas d\'expéditeur : est-ce bien un email au format .eml ?');
        }

        $date = $message->date();

        return new EmailMessage(
            folder: 'fichier',
            uidValidity: null,
            uid: 0,
            messageId: $message->messageId(),
            fromAddress: $from,
            subject: (string) $message->subject(),
            receivedAt: $date === null ? null : \DateTimeImmutable::createFromInterface($date),
            html: $message->html(),
            text: $message->text(),
        );
    }
}
