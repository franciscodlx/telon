<?php

declare(strict_types=1);

namespace App\Domain\Events;

/** El capítulo ya tiene ilustración: las pantallas la muestran (y el mural la usa de fondo). */
final readonly class ChapterIllustrated implements DomainEvent
{
    public function __construct(
        private string $showId,
        public string $chapterId,
        public int $number,
        private \DateTimeImmutable $occurredAt,
    ) {}

    public function showId(): string
    {
        return $this->showId;
    }

    public function type(): string
    {
        return 'ChapterIllustrated';
    }

    public function occurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function payload(): array
    {
        return ['chapterId' => $this->chapterId, 'number' => $this->number];
    }
}
