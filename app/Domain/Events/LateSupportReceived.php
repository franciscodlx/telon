<?php

declare(strict_types=1);

namespace App\Domain\Events;

use App\Domain\Money;

/**
 * Llegó un pago para un capítulo cuya votación ya cerró. El dinero es real y se registra,
 * pero no cambia una decisión ya tomada: se agradece en pantalla como «apoyo».
 */
final readonly class LateSupportReceived implements DomainEvent
{
    public function __construct(
        private string $showId,
        public string $chapterId,
        public string $optionKey,
        public Money $amount,
        private \DateTimeImmutable $occurredAt,
    ) {}

    public function showId(): string
    {
        return $this->showId;
    }

    public function type(): string
    {
        return 'LateSupportReceived';
    }

    public function occurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function payload(): array
    {
        return ['chapterId' => $this->chapterId, 'optionKey' => $this->optionKey, 'amountCents' => $this->amount->cents];
    }
}
