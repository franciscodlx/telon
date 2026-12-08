<?php

declare(strict_types=1);

namespace App\Domain\Events;

final readonly class ShowFinished implements DomainEvent
{
    public function __construct(
        private string $showId,
        private \DateTimeImmutable $occurredAt,
    ) {}

    public function showId(): string
    {
        return $this->showId;
    }

    public function type(): string
    {
        return 'ShowFinished';
    }

    public function occurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function payload(): array
    {
        return [];
    }
}
