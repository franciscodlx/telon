<?php

/*
| Lo que las pantallas web necesitan del servidor: configuración al arrancar, secuencia para
| escuchar en vivo, estado del voto del celular y pago simulado por id de voto.
*/

/** @return array<string, mixed> */
function bootOf(string $html): array
{
    preg_match('#<script type="application/json" id="telon-boot">(.*?)</script>#s', $html, $m);

    return json_decode($m[1] ?? 'null', true) ?? [];
}

beforeEach(function () {
    $this->withoutVite();
    simulator(); // los webhooks del simulador entran por el kernel, sin red
});

it('sirve cada pantalla con su configuración de arranque', function (string $url, string $page, ?string $showId) {
    $html = $this->get($url)->assertOk()->assertSee('Saltar al contenido')->getContent();

    expect(bootOf((string) $html))->toMatchArray([
        'page' => $page,
        'showId' => $showId,
        'simulator' => true,
        'writer' => 'scripted',
        'realtime' => null, // sin Reverb en pruebas: las pantallas sondean
    ]);
})->with([
    'portada' => ['/', 'home', null],
    'operador' => ['/operador', 'operator', null],
    'escenario' => ['/f/01JABC', 'stage', '01JABC'],
    'celular' => ['/v/01JABC', 'vote', '01JABC'],
    'mural' => ['/m/01JABC', 'mural', '01JABC'],
]);

it('entrega la conexión de Reverb al navegador cuando está activo', function () {
    config([
        'broadcasting.default' => 'reverb',
        'telon.realtime' => ['key' => 'k', 'host' => 'telon.example', 'port' => 443, 'scheme' => 'https'],
    ]);

    expect(bootOf((string) $this->get('/')->getContent())['realtime'])
        ->toBe(['key' => 'k', 'host' => 'telon.example', 'port' => 443, 'scheme' => 'https']);
});

it('no inyecta HTML con el id de la ruta', function () {
    $this->get('/f/<script>')->assertNotFound();
});

it('la vista trae la secuencia desde la cual escuchar y coincide con la bitácora', function () {
    $show = createShow();
    $view = showView($show['id']);
    $events = $this->getJson("/api/shows/{$show['id']}/events")->json('events');

    expect($view['lastSequence'])->toBe(end($events)['sequence']);

    payVote(currentChapter($show['id'])['id'], 'b');
    $after = $this->getJson("/api/shows/{$show['id']}/events?after={$view['lastSequence']}")->json('events');

    expect(collect($after)->pluck('type')->all())->toBe(['VoteCounted'])
        ->and(showView($show['id'])['lastSequence'])->toBe($after[0]['sequence']);
});

it('el celular ve su notificación pagada después del webhook', function () {
    $show = createShow();
    $chapter = currentChapter($show['id']);
    $ticket = vote($chapter['id'], 'a', 'push', '55 1234 5678')->assertCreated()->json();

    $this->getJson("/api/votes/{$ticket['paymentRequestId']}")->assertOk()
        ->assertJson(['paid' => false, 'expired' => false, 'optionKey' => 'a', 'channel' => 'CODI_PUSH']);

    $this->postJson('/api/simulator/payments', ['paymentRequestId' => $ticket['paymentRequestId']])->assertAccepted();

    $this->getJson("/api/votes/{$ticket['paymentRequestId']}")->assertJson(['paid' => true]);
    expect(currentChapter($show['id'])['tallies'][0])->toMatchArray(['key' => 'a', 'votes' => 1]);
});

it('un QR nunca se reporta «pagado» a una persona (lo comparte el público)', function () {
    $show = createShow();
    $ticket = vote(currentChapter($show['id'])['id'], 'b')->json();

    $this->postJson('/api/simulator/payments', ['paymentRequestId' => $ticket['paymentRequestId']])->assertAccepted();

    $this->getJson("/api/votes/{$ticket['paymentRequestId']}")->assertJson(['paid' => false, 'channel' => 'CODI_QR']);
    expect(showView($show['id'])['payments'])->toBe(1);
});

it('responde 404 a un voto desconocido y pide ref o id al simulador', function () {
    $this->getJson('/api/votes/nope')->assertNotFound();
    $this->postJson('/api/simulator/payments', ['paymentRequestId' => 'nope'])->assertNotFound();
    $this->postJson('/api/simulator/payments', [])->assertUnprocessable();
});

it('las pantallas llevan CSP: scripts propios y WebSocket solo a Reverb', function () {
    config([
        'broadcasting.default' => 'reverb',
        'telon.realtime' => ['key' => 'k', 'host' => 'telon.example', 'port' => 443, 'scheme' => 'https'],
    ]);

    $csp = (string) $this->get('/f/01JABC')->assertOk()->headers->get('Content-Security-Policy');

    expect($csp)->toContain("script-src 'self'")
        ->toContain("connect-src 'self' wss://telon.example:443")
        ->toContain("frame-ancestors 'none'")
        ->toContain("object-src 'none'")
        ->not->toContain('unsafe-eval');
});
