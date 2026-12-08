<?php

declare(strict_types=1);

namespace App\Domain;

use App\Domain\Events\ShowCreated;
use App\Domain\Events\ShowFinished;

/**
 * Una función: una historia en vivo de N capítulos donde el público decide pagando.
 */
final class Show
{
    public const int MIN_CHAPTERS = 2;

    public const int MAX_CHAPTERS = 12;

    public function __construct(
        public readonly string $id,
        public readonly string $title,
        public readonly string $premise,
        public readonly Money $votePrice,
        public readonly int $maxChapters,
        public readonly ?int $voteSeconds,
        public readonly ?Money $goal,
        private ShowStatus $status,
        public readonly \DateTimeImmutable $createdAt,
    ) {
        if (trim($title) === '' || mb_strlen($title) > 120) {
            throw new DomainError('El título debe tener entre 1 y 120 caracteres');
        }
        if (mb_strlen(trim($premise)) < 10 || mb_strlen($premise) > 1000) {
            throw new DomainError('La premisa debe tener entre 10 y 1000 caracteres');
        }
        if ($votePrice->isZero()) {
            throw new DomainError('El voto debe costar algo');
        }
        if ($maxChapters < self::MIN_CHAPTERS || $maxChapters > self::MAX_CHAPTERS) {
            throw new DomainError('La función debe tener entre '.self::MIN_CHAPTERS.' y '.self::MAX_CHAPTERS.' capítulos');
        }
        if ($voteSeconds !== null && ($voteSeconds < 15 || $voteSeconds > 3600)) {
            throw new DomainError('La votación dura entre 15 segundos y una hora');
        }
        if ($goal !== null && ! $goal->greaterThanOrEqual($votePrice)) {
            throw new DomainError('La meta debe ser al menos el precio de un voto');
        }
    }

    /** @return array{0: self, 1: ShowCreated} */
    public static function create(
        string $id,
        string $title,
        string $premise,
        Money $votePrice,
        int $maxChapters,
        ?int $voteSeconds,
        ?Money $goal,
        \DateTimeImmutable $now,
    ): array {
        $show = new self($id, trim($title), trim($premise), $votePrice, $maxChapters, $voteSeconds, $goal, ShowStatus::Live, $now);

        return [$show, new ShowCreated($id, $show->title, $now)];
    }

    public function status(): ShowStatus
    {
        return $this->status;
    }

    public function isFinished(): bool
    {
        return $this->status === ShowStatus::Finished;
    }

    public function isFinalChapter(int $number): bool
    {
        return $number >= $this->maxChapters;
    }

    public function finish(\DateTimeImmutable $at): ?ShowFinished
    {
        if ($this->isFinished()) {
            return null;
        }
        $this->status = ShowStatus::Finished;

        return new ShowFinished($this->id, $at);
    }
}
