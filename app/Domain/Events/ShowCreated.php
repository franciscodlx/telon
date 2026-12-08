<?php

declare(strict_types=1);

namespace App\Domain\Events;

final readonly class ShowCreated implements DomainEvent
{
    public function __construct(
        private string $showId,
        public string $title,
        private \DateTimeImmutable $occurredAt,
    ) {}

    public function showId(): string
    {
        return $this->showId;
    }

    public function type(): string
    {
        return 'ShowCreated';
    }

    public function occurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function payload(): array
    {
        return ['title' => $this->title];
    }
}
