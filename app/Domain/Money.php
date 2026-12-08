<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Dinero en centavos (enteros) para no arrastrar errores de punto flotante.
 * Solo en los bordes (Pey, HTTP) se convierte a pesos con decimales.
 */
final readonly class Money
{
    private function __construct(public int $cents)
    {
        if ($cents < 0) {
            throw new DomainError('El monto no puede ser negativo');
        }
    }

    public static function cents(int $cents): self
    {
        return new self($cents);
    }

    public static function zero(): self
    {
        return new self(0);
    }

    public static function fromPesos(float|int|string $pesos): self
    {
        if (! is_numeric($pesos)) {
            throw new DomainError('Monto inválido');
        }

        return new self((int) round(((float) $pesos) * 100));
    }

    public function toPesos(): float
    {
        return $this->cents / 100;
    }

    public function plus(self $other): self
    {
        return new self($this->cents + $other->cents);
    }

    public function times(int $factor): self
    {
        return new self($this->cents * $factor);
    }

    public function isZero(): bool
    {
        return $this->cents === 0;
    }

    public function greaterThanOrEqual(self $other): bool
    {
        return $this->cents >= $other->cents;
    }

    public function equals(self $other): bool
    {
        return $this->cents === $other->cents;
    }

    /** «$12.50 MXN» — para pantallas y lectores de pantalla. */
    public function format(): string
    {
        return '$'.number_format($this->toPesos(), 2).' MXN';
    }
}
