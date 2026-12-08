<?php

use App\Domain\DomainError;
use App\Domain\Money;
use App\Domain\Wish;

it('normaliza espacios y acepta una idea corta', function () {
    expect(Wish::parse("  que aparezca   un perro\nastronauta ")->text)->toBe('que aparezca un perro astronauta');
});

it('exige entre 3 y 80 caracteres', function (string $raw) {
    Wish::parse($raw);
})->with(['ok', str_repeat('a', 81)])->throws(DomainError::class, 'entre 3 y 80');

it('no acepta ligas, correos, usuarios ni teléfonos (se lee frente a la sala)', function (string $raw) {
    Wish::parse($raw);
})->with([
    'visiten https://spam.example',
    'mi tienda www.tienda.mx',
    'saludos a ana@correo.com',
    'síganme en @usuario',
    'llámenme al 55 1234 5678',
])->throws(DomainError::class, 'ligas, correos');

it('un encargo cuesta un múltiplo del voto', function () {
    expect(Money::cents(500)->times(3)->cents)->toBe(1500);
});
