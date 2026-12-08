<?php

declare(strict_types=1);

namespace App\Domain;

enum CloseReason: string
{
    /** Una opción alcanzó la meta de dinero del capítulo. */
    case Goal = 'goal';
    /** Venció el tiempo de votación. */
    case Deadline = 'deadline';
    /** La persona que conduce la función cerró la votación. */
    case Manual = 'manual';
}
