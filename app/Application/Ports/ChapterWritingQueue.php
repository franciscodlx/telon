<?php

declare(strict_types=1);

namespace App\Application\Ports;

/** Escribir con IA tarda: se hace fuera de la petición que cerró la votación. */
interface ChapterWritingQueue
{
    public function enqueue(string $showId): void;
}
