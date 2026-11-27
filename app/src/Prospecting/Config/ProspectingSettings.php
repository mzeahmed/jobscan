<?php

declare(strict_types=1);

namespace App\Prospecting\Config;

/** Réglages validés de `prospecting.yaml`. */
final readonly class ProspectingSettings
{
    /**
     * @param list<string> $departments
     * @param list<string> $nafCodes vide : liste de référence informatique
     */
    public function __construct(
        public string $pointReference,
        public float $radiusKm,
        public array $departments,
        public array $nafCodes,
        public bool $includeTownHalls,
        public bool $includeAssociations,
        public string $subjectTemplate,
        public string $bodyTemplate,
        public int $firstFollowUpDays,
        public int $secondFollowUpDays,
        public int $maxFollowUps,
        public string $followUpSubjectTemplate,
        public string $followUpBodyTemplate,
        public ?string $travelOrigin,
    ) {
    }
}
