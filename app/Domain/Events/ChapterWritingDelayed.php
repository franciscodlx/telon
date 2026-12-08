<?php

declare(strict_types=1);

namespace App\Domain\Events;

/** El escritor principal falló y se usó el de respaldo: la función no se detiene. */
final readonly class ChapterWritingDelayed implements DomainEvent
{
    public function __construct(
        private string $showId,
        public int $number,
        public string $reason,
        private \DateTimeImmutable $occurredAt,
    ) {}

    public function showId(): string
    {
        return $this->showId;
    }

    public function type(): string
    {
        return 'ChapterWritingDelayed';
    }

    public function occurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function payload(): array
    {
        return ['number' => $this->number, 'reason' => $this->reason];
    }
}
