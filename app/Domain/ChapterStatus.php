<?php

declare(strict_types=1);

namespace App\Domain;

enum ChapterStatus: string
{
    /** El público está votando (pagando) por la siguiente salida. */
    case Voting = 'voting';
    /** Ya se eligió la salida; el siguiente capítulo se está escribiendo o ya existe. */
    case Decided = 'decided';
    /** Último capítulo: sin opciones, la historia terminó. */
    case Final = 'final';
}
