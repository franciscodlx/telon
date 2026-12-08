<?php

declare(strict_types=1);

namespace App\Domain;

use App\Domain\Events\ChapterOpened;
use App\Domain\Events\DomainEvent;
use App\Domain\Events\LateSupportReceived;
use App\Domain\Events\VoteCounted;
use App\Domain\Events\VotingClosed;

/**
 * Un capítulo de la historia. Mientras vota, cada pago confirmado suma a una opción;
 * al cerrar se elige la ganadora y la historia sigue por ahí.
 *
 * Regla de desempate (ADR 0001): más dinero → más votos → orden de la opción (a, b, c).
 * Sin ningún voto gana la opción «a»: el autor decide cuando el público calla.
 */
final class Chapter
{
    /** @var array<string, OptionTally> */
    private array $tallies = [];

    /**
     * @param  list<StoryOption>  $options
     * @param  array<string, OptionTally>  $tallies
     */
    public function __construct(
        public readonly string $id,
        public readonly string $showId,
        public readonly int $number,
        public readonly string $title,
        public readonly string $text,
        public readonly array $options,
        private ChapterStatus $status,
        public readonly ?\DateTimeImmutable $votingEndsAt,
        public readonly ?Money $goal,
        private ?string $decidedKey,
        private ?CloseReason $closeReason,
        public readonly \DateTimeImmutable $createdAt,
        array $tallies = [],
        /** Encargo del público que este capítulo cumple (si la opción ganadora tenía uno). */
        public readonly ?string $wish = null,
    ) {
        if ($number < 1) {
            throw new DomainError('El número de capítulo empieza en 1');
        }
        if (trim($title) === '' || trim($text) === '') {
            throw new DomainError('El capítulo necesita título y texto');
        }
        foreach ($options as $option) {
            $this->tallies[$option->key] = $tallies[$option->key] ?? OptionTally::empty($option->key);
        }
    }

    /**
     * Abre un capítulo recién escrito. Sin opciones es el final de la historia.
     *
     * @param  list<StoryOption>  $options
     * @return array{0: self, 1: ChapterOpened}
     */
    public static function open(
        string $id,
        string $showId,
        int $number,
        string $title,
        string $text,
        array $options,
        \DateTimeImmutable $now,
        ?int $voteSeconds = null,
        ?Money $goal = null,
        ?string $wish = null,
    ): array {
        $isFinal = $options === [];
        if (! $isFinal && count($options) < 2) {
            throw new DomainError('Un capítulo con votación necesita al menos dos opciones');
        }
        $endsAt = ! $isFinal && $voteSeconds !== null ? $now->modify("+{$voteSeconds} seconds") : null;
        $chapter = new self(
            $id, $showId, $number, $title, $text, $options,
            $isFinal ? ChapterStatus::Final : ChapterStatus::Voting,
            $endsAt, $isFinal ? null : $goal, null, null, $now, [], $wish,
        );

        return [$chapter, new ChapterOpened($showId, $id, $number, $title, $text, $options, $endsAt, $isFinal, $now, $wish)];
    }

    public function status(): ChapterStatus
    {
        return $this->status;
    }

    public function isVoting(): bool
    {
        return $this->status === ChapterStatus::Voting;
    }

    public function isFinal(): bool
    {
        return $this->status === ChapterStatus::Final;
    }

    public function decidedKey(): ?string
    {
        return $this->decidedKey;
    }

    public function closeReason(): ?CloseReason
    {
        return $this->closeReason;
    }

    public function decidedOption(): ?StoryOption
    {
        return $this->decidedKey === null ? null : $this->option($this->decidedKey);
    }

    public function hasOption(string $key): bool
    {
        return isset($this->tallies[$key]);
    }

    public function option(string $key): StoryOption
    {
        foreach ($this->options as $option) {
            if ($option->key === $key) {
                return $option;
            }
        }
        throw new DomainError("El capítulo {$this->number} no tiene la opción «{$key}»");
    }

    /** @return list<OptionTally> */
    public function tallies(): array
    {
        return array_values($this->tallies);
    }

    public function totalRaised(): Money
    {
        return array_reduce($this->tallies, fn (Money $sum, OptionTally $t): Money => $sum->plus($t->amount), Money::zero());
    }

    public function isDue(\DateTimeImmutable $now): bool
    {
        return $this->isVoting() && $this->votingEndsAt !== null && $now >= $this->votingEndsAt;
    }

    /**
     * Aplica un pago confirmado a una opción. Durante la votación suma (y puede cerrar por meta);
     * después solo se agradece como apoyo, sin cambiar la decisión.
     *
     * @return list<DomainEvent>
     */
    public function recordVote(string $optionKey, Money $amount, \DateTimeImmutable $at): array
    {
        $this->option($optionKey);
        if (! $this->isVoting()) {
            return [new LateSupportReceived($this->showId, $this->id, $optionKey, $amount, $at)];
        }

        $this->tallies[$optionKey] = $this->tallies[$optionKey]->add($amount);
        $events = [new VoteCounted($this->showId, $this->id, $optionKey, $amount, $this->tallies(), $at)];

        if ($this->goal !== null && $this->tallies[$optionKey]->amount->greaterThanOrEqual($this->goal)) {
            $events = [...$events, ...$this->close(CloseReason::Goal, $at)];
        }

        return $events;
    }

    /**
     * Cierra la votación y elige la ganadora. Idempotente: cerrar dos veces no hace nada.
     *
     * @return list<DomainEvent>
     */
    public function close(CloseReason $reason, \DateTimeImmutable $at): array
    {
        if (! $this->isVoting()) {
            return [];
        }
        $winner = $this->leader();
        $this->status = ChapterStatus::Decided;
        $this->decidedKey = $winner->key;
        $this->closeReason = $reason;

        return [new VotingClosed($this->showId, $this->id, $winner, $reason, $this->tallies(), $at)];
    }

    /** La opción que va ganando ahora mismo (misma regla que al cerrar). */
    public function leader(): StoryOption
    {
        $ranked = $this->options;
        usort($ranked, function (StoryOption $x, StoryOption $y): int {
            $a = $this->tallies[$x->key];
            $b = $this->tallies[$y->key];

            return [$b->amount->cents, $b->votes, $x->key] <=> [$a->amount->cents, $a->votes, $y->key];
        });

        return $ranked[0] ?? throw new DomainError('El capítulo final no tiene opciones');
    }
}
