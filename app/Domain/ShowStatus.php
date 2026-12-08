<?php

declare(strict_types=1);

namespace App\Domain;

enum ShowStatus: string
{
    case Live = 'live';
    case Finished = 'finished';
}
