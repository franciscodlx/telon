<?php

declare(strict_types=1);

namespace App\Domain;

/** Lo que juntó una opción: dinero y número de pagos (votos). */
final readonly class OptionTally
{
    public function __construct(
        public string $key,
        public Money $amount,
        public int $votes,
    ) {}

    public static function empty(string $key): self
    {
        return new self($key, Money::zero(), 0);
    }

    public function add(Money $amount): self
    {
        return new self($this->key, $this->amount->plus($amount), $this->votes + 1);
    }

    /** @return array{key: string, amountCents: int, votes: int} */
    public function toArray(): array
    {
        return ['key' => $this->key, 'amountCents' => $this->amount->cents, 'votes' => $this->votes];
    }
}
