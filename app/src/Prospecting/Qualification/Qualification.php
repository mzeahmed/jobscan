<?php

declare(strict_types=1);

namespace App\Prospecting\Qualification;

/** Pertinence d'une entreprise d'après son site : toujours accompagnée de ce qui la justifie et de ce qui manque. */
final readonly class Qualification
{
    /**
     * @param list<array{label: string, weight: int, evidence: string}> $signals
     * @param list<string> $unknown
     */
    public function __construct(
        public int $score,
        public array $signals,
        public array $unknown,
        public int $pages,
    ) {
    }
}
