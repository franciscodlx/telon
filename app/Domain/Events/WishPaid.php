<?php

declare(strict_types=1);

namespace App\Domain\Events;

/** Alguien pagó un encargo para una opción: se cumple si esa opción gana. */
final readonly class WishPaid implements DomainEvent
{
    public function __construct(
        private string $showId,
        public string $chapterId,
        public string $optionKey,
        public string $wish,
        private \DateTimeImmutable $occurredAt,
    ) {}

    public function showId(): string
    {
        return $this->showId;
    }

    public function type(): string
    {
        return 'WishPaid';
    }

    public function occurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function payload(): array
    {
        return ['chapterId' => $this->chapterId, 'optionKey' => $this->optionKey, 'wish' => $this->wish];
    }
}
