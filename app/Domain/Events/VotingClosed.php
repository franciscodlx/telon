<?php

declare(strict_types=1);

namespace App\Domain\Events;

use App\Domain\CloseReason;
use App\Domain\OptionTally;
use App\Domain\StoryOption;

final readonly class VotingClosed implements DomainEvent
{
    /** @param list<OptionTally> $tallies */
    public function __construct(
        private string $showId,
        public string $chapterId,
        public StoryOption $winner,
        public CloseReason $reason,
        public array $tallies,
        private \DateTimeImmutable $occurredAt,
    ) {}

    public function showId(): string
    {
        return $this->showId;
    }

    public function type(): string
    {
        return 'VotingClosed';
    }

    public function occurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function payload(): array
    {
        return [
            'chapterId' => $this->chapterId,
            'winner' => $this->winner->toArray(),
            'reason' => $this->reason->value,
            'tallies' => array_map(fn (OptionTally $t): array => $t->toArray(), $this->tallies),
        ];
    }
}
