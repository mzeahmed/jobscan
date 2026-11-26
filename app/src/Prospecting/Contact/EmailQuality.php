<?php

declare(strict_types=1);

namespace App\Prospecting\Contact;

/** `bad` : à ne pas utiliser. `warn` : à vérifier avant de s'en servir. */
final readonly class EmailQuality
{
    /** @param 'ok'|'warn'|'bad' $level */
    public function __construct(
        public string $level,
        public ?string $note = null,
    ) {
    }
}
