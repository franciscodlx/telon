<?php

use App\Domain\DomainError;
use App\Domain\Money;

it('convierte pesos a centavos sin errores de punto flotante', function () {
    expect(Money::fromPesos(0.1)->plus(Money::fromPesos(0.2))->cents)->toBe(30)
        ->and(Money::fromPesos('12.345')->cents)->toBe(1235)
        ->and(Money::cents(1250)->toPesos())->toBe(12.5);
});

it('formatea para pantallas y lectores de pantalla', function () {
    expect(Money::cents(123456)->format())->toBe('$1,234.56 MXN');
});

it('rechaza montos negativos o no numéricos', function (mixed $value) {
    Money::fromPesos($value);
})->with([-1, 'abc'])->throws(DomainError::class);

it('compara montos', function () {
    expect(Money::cents(500)->greaterThanOrEqual(Money::cents(500)))->toBeTrue()
        ->and(Money::cents(499)->greaterThanOrEqual(Money::cents(500)))->toBeFalse()
        ->and(Money::zero()->isZero())->toBeTrue();
});
