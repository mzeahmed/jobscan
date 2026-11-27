<?php

declare(strict_types=1);

namespace App\Prospecting\Travel;

use App\Prospecting\Config\ProspectingSettings;

/** Point de départ des trajets. Les temps calculés depuis un autre départ ne sont ni affichés ni triés. */
final class Origin
{
    public static function address(ProspectingSettings $settings): string
    {
        return $settings->travelOrigin ?? $settings->pointReference;
    }

    public static function key(ProspectingSettings $settings): string
    {
        return hash('sha256', mb_strtolower(trim(self::address($settings))));
    }
}
