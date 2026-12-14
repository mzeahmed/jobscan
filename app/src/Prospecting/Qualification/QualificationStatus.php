<?php

declare(strict_types=1);

namespace App\Prospecting\Qualification;

/** Issue d'une tentative de qualification. Seul `Qualified` écrit un résultat. */
enum QualificationStatus
{
    case Qualified;
    case NoWebsite;
    /** Site illisible ou refusé : rien n'est noté, un résultat antérieur est gardé. */
    case Unreadable;
    /** Le site a changé (ou la fiche a disparu) pendant la lecture. */
    case Outdated;
}
