<?php

declare(strict_types=1);

namespace App\Prospecting;

enum RunStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Done = 'done';
    case Failed = 'failed';
}
