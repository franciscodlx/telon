<?php

declare(strict_types=1);

namespace App\Infrastructure\Queue;

use App\Application\UseCases\WriteNextChapter;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Escribe el siguiente capítulo fuera de la petición. La unicidad evita encolar dos veces la misma
 * función mientras espera, y se libera AL EMPEZAR: si una votación cierra mientras se escribe, su
 * encolado no se pierde. La idempotencia real está en WriteNextChapter y en la llave (función, número).
 */
final class WriteChapterJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [2, 5];

    public int $timeout = 90;

    public int $uniqueFor = 120;

    public function __construct(public readonly string $showId) {}

    public function uniqueId(): string
    {
        return $this->showId;
    }

    public function handle(WriteNextChapter $writeNextChapter): void
    {
        $writeNextChapter->execute($this->showId);
    }
}
