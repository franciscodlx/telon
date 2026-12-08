<?php

declare(strict_types=1);

namespace App\Domain\Events;

use App\Domain\StoryOption;

final readonly class ChapterOpened implements DomainEvent
{
    /** @param list<StoryOption> $options */
    public function __construct(
        private string $showId,
        public string $chapterId,
        public int $number,
        public string $title,
        public string $text,
        public array $options,
        public ?\DateTimeImmutable $votingEndsAt,
        public bool $isFinal,
        private \DateTimeImmutable $occurredAt,
        public ?string $wish = null,
    ) {}

    public function showId(): string
    {
        return $this->showId;
    }

    public function type(): string
    {
        return 'ChapterOpened';
    }

    public function occurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function payload(): array
    {
        return [
            'chapterId' => $this->chapterId,
            'number' => $this->number,
            'title' => $this->title,
            'text' => $this->text,
            'options' => array_map(fn (StoryOption $o): array => $o->toArray(), $this->options),
            'votingEndsAt' => $this->votingEndsAt?->format(DATE_ATOM),
            'isFinal' => $this->isFinal,
            'wish' => $this->wish,
        ];
    }
}
