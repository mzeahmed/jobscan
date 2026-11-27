<?php

declare(strict_types=1);

namespace App\Prospecting\Travel;

/** `precise` : trouvé à la rue près ; sinon, seul le centre de la commune ou du lieu-dit est connu. */
final readonly class Point
{
    public function __construct(
        public float $lat,
        public float $lon,
        public bool $precise,
    ) {
    }
}
