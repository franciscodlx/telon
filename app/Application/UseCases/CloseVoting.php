<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Application\Errors\NotFound;
use App\Application\Ports\ChapterRepository;
use App\Application\Ports\Clock;
use App\Application\Ports\UnitOfWork;
use App\Domain\CloseReason;
use App\Domain\Events\DomainEvent;

/** Cierra la votación de un capítulo (a mano o por tiempo). Idempotente. */
final readonly class CloseVoting
{
    public function __construct(
        private ChapterRepository $chapters,
        private UnitOfWork $uow,
        private AfterCommit $afterCommit,
        private Clock $clock,
    ) {}

    public function execute(string $chapterId, CloseReason $reason): bool
    {
        /** @var list<DomainEvent> $events */
        $events = $this->uow->run(function () use ($chapterId, $reason): array {
            // Se relee dentro de la transacción: un pago pudo cerrarla por meta un instante antes.
            $chapter = $this->chapters->find($chapterId) ?? throw NotFound::of('el capítulo', $chapterId);
            $events = $chapter->close($reason, $this->clock->now());
            if ($events !== []) {
                $this->chapters->save($chapter);
            }

            return $events;
        });
        $this->afterCommit->dispatch($events);

        return $events !== [];
    }
}
