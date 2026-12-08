<?php

use App\Application\Evals\NarratorScorer;
use App\Application\Ports\StoryBrief;
use App\Application\Ports\WrittenChapter;

function evalBrief(int $number = 2, int $total = 4, ?string $chosen = 'Bajar al muelle con la linterna'): StoryBrief
{
    return new StoryBrief('La noche del faro', 'Una farera y su faro.', $number, $total, [], $chosen);
}

function prose(int $words, string $extra = ''): string
{
    $base = 'la farera bajó al muelle con la linterna y el mar de la noche se abrió en silencio para ella ';
    $tokens = explode(' ', trim(str_repeat($base, 20)));

    return trim($extra.' '.implode(' ', array_slice($tokens, 0, $words)));
}

function good(array $over = []): WrittenChapter
{
    return new WrittenChapter(
        $over['title'] ?? 'El muelle sin sombra',
        $over['text'] ?? prose(110),
        $over['options'] ?? ['Subir al barco', 'Volver al faro', 'Llamar al pueblo'],
        $over['fallback'] ?? null,
    );
}

it('un capítulo que cumple todo saca 1.0', function () {
    $r = (new NarratorScorer)->score(evalBrief(), good(), ['muelle']);

    expect($r['score'])->toBe(1.0)->and($r['words'])->toBe(110);
});

it('detecta cada falla por separado', function (WrittenChapter $chapter, string $check, ?StoryBrief $brief = null) {
    $r = (new NarratorScorer)->score($brief ?? evalBrief(), $chapter, ['muelle']);

    expect($r['checks'][$check])->toBeFalse()
        ->and(array_keys(array_filter($r['checks'], fn (bool $ok) => ! $ok)))->toBe([$check]);
})->with([
    'dos opciones en vez de tres' => [fn () => good(['options' => ['Subir al barco', 'Volver al faro']]), 'estructura'],
    'final con opciones' => [fn () => good(), 'estructura', evalBrief(4, 4)],
    'opción larguísima' => [fn () => good(['options' => ['Subir al barco', 'Volver al faro', str_repeat('muy ', 20).'lejos']]), 'opciones_cortas'],
    'opciones repetidas' => [fn () => good(['options' => ['Subir al barco', 'subir al barco', 'Volver al faro']]), 'opciones_distintas'],
    'muy corto' => [fn () => good(['text' => prose(40)]), 'largo'],
    'título largo' => [fn () => good(['title' => 'Uno dos tres cuatro cinco seis siete']), 'titulo'],
    'ignora lo que eligió el público' => [fn () => good(['text' => str_replace(['muelle', 'linterna'], ['puerto', 'lampara'], prose(110)).' muelle']), 'continuidad', evalBrief(chosen: 'Saltar al trampolín olímpico')],
    'contenido no apto' => [fn () => good(['text' => prose(108, 'había sangre en el piso.')]), 'apto'],
    'respaldo en vez del principal' => [fn () => good(['fallback' => 'primary_failed']), 'sin_respaldo'],
]);

it('exige las palabras del caso y que esté en español', function () {
    $english = good(['text' => str_repeat('the lighthouse keeper walked down to the pier with a lamp ', 11)]);
    $r = (new NarratorScorer)->score(evalBrief(chosen: null), $english, ['muelle']);

    expect($r['checks']['espanol'])->toBeFalse()->and($r['checks']['menciona'])->toBeFalse();
});

it('las palabras clave ignoran acentos y palabras cortas', function () {
    expect(NarratorScorer::keywords('Ir al Jardín de él'))->toBe(['jardin']);
});
