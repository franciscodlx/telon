<?php

use App\Infrastructure\Queue\WriteChapterJob;
use Illuminate\Support\Facades\Queue;

it('crear una función escribe el capítulo 1 y abre la votación', function () {
    $show = createShow(['voteSeconds' => 90, 'goal' => 15]);

    expect($show['stage'])->toBe('voting')
        ->and($show['chapters'])->toHaveCount(1)
        ->and($show['chapters'][0]['options'])->toHaveCount(3)
        ->and($show['chapters'][0]['goalCents'])->toBe(1500)
        ->and($show['chapters'][0]['votingEndsAt'])->not->toBeNull()
        ->and($show['votePriceLabel'])->toBe('$5.00 MXN');
});

it('escribir el capítulo va a la cola, fuera de la petición', function () {
    Queue::fake();
    $show = createShow();

    expect($show['stage'])->toBe('writing');
    Queue::assertPushed(WriteChapterJob::class, fn (WriteChapterJob $job) => $job->showId === $show['id']);
});

it('valida la función de entrada', function () {
    $this->postJson('/api/shows', ['title' => '', 'votePrice' => 0], admin())
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['title', 'premise', 'votePrice', 'maxChapters']);
});

it('solo quien conduce crea funciones, cierra votaciones o concilia', function (string $method, string $uri) {
    $this->json($method, $uri)->assertUnauthorized();
    $this->json($method, $uri, [], ['Authorization' => 'Bearer otro'])->assertUnauthorized();
})->with([
    ['POST', '/api/shows'],
    ['GET', '/api/shows'],
    ['POST', '/api/chapters/x/close'],
    ['POST', '/api/operator/reconcile'],
    ['GET', '/api/operator/webhooks'],
    ['POST', '/api/shows/x/advance'],
]);

it('lista las funciones al operador', function () {
    createShow(['title' => 'Primera']);

    expect($this->getJson('/api/shows', admin())->assertOk()->json('shows.0.title'))->toBe('Primera');
});

it('responde 404 en funciones o capítulos que no existen', function () {
    $this->getJson('/api/shows/no-existe')->assertNotFound();
    vote('no-existe', 'a')->assertNotFound();
});

it('la bitácora permite a una pantalla ponerse al día', function () {
    $show = createShow();
    $events = $this->getJson("/api/shows/{$show['id']}/events")->assertOk()->json('events');

    expect(array_column($events, 'type'))->toBe(['ShowCreated', 'ChapterOpened']);

    $after = $events[0]['sequence'];
    expect($this->getJson("/api/shows/{$show['id']}/events?after={$after}")->json('events'))->toHaveCount(1);
});

it('reporta su salud y modo', function () {
    $this->getJson('/healthz')->assertOk()->assertJson(['ok' => true, 'pey' => 'simulator', 'writer' => 'scripted']);
});
