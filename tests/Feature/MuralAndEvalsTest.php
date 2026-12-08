<?php

/*
| Mural colectivo (caso 12) y gate de evals del narrador.
*/

it('cada pago pinta un trazo en el panel de su capítulo, sin exponer el cargo', function () {
    $show = createShow(['maxChapters' => 3]);
    $chapter1 = currentChapter($show['id']);
    payVote($chapter1['id'], 'a');
    payVote($chapter1['id'], 'b');
    payVote($chapter1['id'], 'b', deliveries: 3); // duplicados: un solo trazo
    $this->postJson("/api/chapters/{$chapter1['id']}/close", [], admin())->assertOk();
    payVote(currentChapter($show['id'])['id'], 'c');

    $mural = $this->getJson("/api/shows/{$show['id']}/mural")->assertOk()->json();

    expect($mural['strokeCount'])->toBe(4)
        ->and($mural['panels'])->toHaveCount(2)
        ->and(collect($mural['panels'][0]['strokes'])->pluck('optionKey')->all())->toBe(['a', 'b', 'b'])
        ->and($mural['panels'][0]['decided'])->toBe('b')
        ->and($mural['panels'][1]['strokes'][0])->toMatchArray(['optionKey' => 'c', 'amountCents' => 500, 'late' => false])
        ->and(json_encode($mural))->not->toContain('transaction');

    // Determinista: otra pantalla pinta lo mismo.
    expect($this->getJson("/api/shows/{$show['id']}/mural")->json())->toBe($mural);
});

it('un apoyo después del cierre queda marcado en el mural', function () {
    $show = createShow();
    $chapter = currentChapter($show['id']);
    $ticket = vote($chapter['id'], 'a')->json();
    $this->postJson("/api/chapters/{$chapter['id']}/close", [], admin());
    simulator()->pay($ticket['codiQrId']);

    $stroke = $this->getJson("/api/shows/{$show['id']}/mural")->json('panels.0.strokes.0');
    expect($stroke['late'])->toBeTrue();
});

it('el mural de una función inexistente es 404', function () {
    $this->getJson('/api/shows/nope/mural')->assertNotFound();
});

it('el narrador de respaldo pasa el gate de evals', function () {
    $report = storage_path('framework/testing/eval.json');
    $this->artisan('telon:eval-narrator', ['--report' => $report])
        ->expectsOutputToContain('El narrador pasa el gate.')
        ->assertSuccessful();

    $data = json_decode((string) file_get_contents($report), true);
    expect($data['summary'])->toMatchArray(['writer' => 'scripted', 'cases' => 8, 'mean' => 1]);
});

it('el gate falla bajo el umbral y rechaza escritores desconocidos', function () {
    $this->artisan('telon:eval-narrator', ['--min-score' => 1.01, '--report' => storage_path('framework/testing/eval.json')])->assertFailed();
    $this->artisan('telon:eval-narrator', ['--writer' => 'gpt'])->assertExitCode(2);
    $this->artisan('telon:eval-narrator', ['--writer' => 'claude'])
        ->expectsOutputToContain('Falta ANTHROPIC_API_KEY')->assertFailed();
    $this->artisan('telon:eval-narrator', ['--writer' => 'muse'])
        ->expectsOutputToContain('Falta MODEL_API_KEY')->assertFailed();
});
