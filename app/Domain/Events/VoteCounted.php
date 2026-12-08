<?php

declare(strict_types=1);

namespace App\Domain\Events;

use App\Domain\Money;
use App\Domain\OptionTally;

final readonly class VoteCounted implements DomainEvent
{
    /** @param list<OptionTally> $tallies */
    public function __construct(
        private string $showId,
        public string $chapterId,
        public string $optionKey,
        public Money $amount,
        public array $tallies,
        private \DateTimeImmutable $occurredAt,
    ) {}

    public function showId(): string
    {
        return $this->showId;
    }

    public function type(): string
    {
        return 'VoteCounted';
    }

    public function occurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function payload(): array
    {
        return [
            'chapterId' => $this->chapterId,
            'optionKey' => $this->optionKey,
            'amountCents' => $this->amount->cents,
            'tallies' => array_map(fn (OptionTally $t): array => $t->toArray(), $this->tallies),
        ];
    }
}
