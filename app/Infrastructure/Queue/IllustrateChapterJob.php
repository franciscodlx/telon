<?php

declare(strict_types=1);

namespace App\Infrastructure\Queue;

use App\Application\UseCases\IllustrateChapter;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Ilustra un capítulo en la cola, sin bloquear la votación. Un solo intento útil: si falla, sin imagen. */
final class IllustrateChapterJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 150;

    public int $uniqueFor = 300;

    /** Cola propia y de menor prioridad: una imagen lenta nunca retrasa el siguiente capítulo. */
    public const string QUEUE = 'illustrations';

    public function __construct(public readonly string $chapterId)
    {
        $this->onQueue(self::QUEUE);
    }

    public function uniqueId(): string
    {
        return $this->chapterId;
    }

    public function handle(IllustrateChapter $illustrate): void
    {
        $illustrate->execute($this->chapterId);
    }
}
