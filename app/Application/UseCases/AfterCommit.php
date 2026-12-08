<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Application\Ports\ChapterWritingQueue;
use App\Application\Ports\EventPublisher;
use App\Application\Ports\IllustrationQueue;
use App\Domain\Events\ChapterOpened;
use App\Domain\Events\DomainEvent;
use App\Domain\Events\ShowCreated;
use App\Domain\Events\VotingClosed;

/**
 * Lo que pasa después de cada commit: publicar los hechos a las pantallas y avanzar la
 * historia. Una función nueva o una votación cerrada piden escribir el siguiente capítulo.
 * Nunca se llama dentro de una transacción: si el commit falla, nada sale.
 */
final readonly class AfterCommit
{
    public function __construct(
        private EventPublisher $publisher,
        private ChapterWritingQueue $writingQueue,
        private IllustrationQueue $illustrationQueue,
    ) {}

    /** @param list<DomainEvent> $events */
    public function dispatch(array $events): void
    {
        if ($events === []) {
            return;
        }
        $this->publisher->publish($events);

        $showsToAdvance = [];
        foreach ($events as $event) {
            if ($event instanceof ShowCreated || $event instanceof VotingClosed) {
                $showsToAdvance[$event->showId()] = true;
            }
        }
        foreach (array_keys($showsToAdvance) as $showId) {
            $this->writingQueue->enqueue((string) $showId);
        }
        foreach ($events as $event) {
            if ($event instanceof ChapterOpened) {
                $this->illustrationQueue->enqueue($event->chapterId);
            }
        }
    }
}
