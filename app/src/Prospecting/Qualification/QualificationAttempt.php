<?php

declare(strict_types=1);

namespace App\Prospecting\Qualification;

final readonly class QualificationAttempt
{
    public function __construct(
        public QualificationStatus $status,
        public ?Qualification $result = null,
    ) {
    }
}
