<?php

use App\Domain\DomainError;
use App\Domain\Events\ShowCreated;
use App\Domain\Money;
use App\Domain\Phone;
use App\Domain\Show;
use App\Domain\StoryOption;

function makeShow(array $o = []): Show
{
    [$show] = Show::create('s1', $o['title'] ?? 'Función', $o['premise'] ?? 'Una premisa suficientemente larga',
        $o['price'] ?? Money::cents(500), $o['chapters'] ?? 3, $o['seconds'] ?? null, $o['goal'] ?? null, new DateTimeImmutable);

    return $show;
}

it('crea la función en vivo y emite ShowCreated', function () {
    [$show, $event] = Show::create('s1', '  Faro  ', 'Una premisa suficientemente larga', Money::cents(500), 3, 60, Money::cents(1500), new DateTimeImmutable);

    expect($show->title)->toBe('Faro')
        ->and($show->isFinished())->toBeFalse()
        ->and($event)->toBeInstanceOf(ShowCreated::class)
        ->and($show->isFinalChapter(3))->toBeTrue()
        ->and($show->isFinalChapter(2))->toBeFalse();
});

it('valida sus reglas', function (array $overrides, string $message) {
    expect(fn () => makeShow($overrides))->toThrow(DomainError::class, $message);
})->with([
    [['title' => ''], 'título'],
    [['premise' => 'corta'], 'premisa'],
    [['price' => Money::zero()], 'costar'],
    [['chapters' => 1], 'capítulos'],
    [['chapters' => 13], 'capítulos'],
    [['seconds' => 5], 'votación'],
    [['goal' => Money::cents(100)], 'meta'],
]);

it('termina una sola vez', function () {
    $show = makeShow();
    expect($show->finish(new DateTimeImmutable))->not->toBeNull()
        ->and($show->finish(new DateTimeImmutable))->toBeNull()
        ->and($show->isFinished())->toBeTrue();
});

it('arma opciones con llaves a, b, c', function () {
    expect(array_map(fn ($o) => $o->key, StoryOption::fromLabels(['x', 'y', 'z'])))->toBe(['a', 'b', 'c']);
    expect(fn () => StoryOption::fromLabels(['1', '2', '3', '4']))->toThrow(DomainError::class);
    expect(fn () => new StoryOption('a', str_repeat('x', 91)))->toThrow(DomainError::class);
});

it('normaliza celulares mexicanos y solo expone los últimos 4 dígitos', function () {
    expect(Phone::parse('+52 (55) 1234-5678')->digits)->toBe('5512345678')
        ->and(Phone::parse('5512345678')->masked())->toBe('••••5678');
    expect(fn () => Phone::parse('12345'))->toThrow(DomainError::class);
});
