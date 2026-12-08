<?php

/*
| Operación: revisión previa del contenedor, salud y IP real detrás del túnel.
*/

it('la revisión previa pasa en simulador y no imprime secretos', function () {
    config(['telon.admin_token' => 'un-token-de-operador-largo', 'app.key' => 'base64:'.base64_encode(random_bytes(32))]);

    $this->artisan('telon:preflight')
        ->expectsOutputToContain('✓ ADMIN_TOKEN de 16+ caracteres')
        ->expectsOutputToContain('Pey: simulador')
        ->doesntExpectOutputToContain('un-token-de-operador-largo')
        ->assertSuccessful();
});

it('en live falla rápido si falta la configuración de Pey', function () {
    config([
        'telon.pey.mode' => 'live', 'telon.pey.api_key' => '', 'telon.pey.webhook_secret' => 'otro',
        'telon.admin_token' => 'corto', 'app.url' => 'http://telon.test',
    ]);

    $this->artisan('telon:preflight')
        ->expectsOutputToContain('✗ PEY_API_KEY (modo live)')
        ->expectsOutputToContain('✗ PEY_WEBHOOK_SECRET con prefijo whsec_')
        ->expectsOutputToContain('✗ ADMIN_TOKEN de 16+ caracteres')
        ->expectsOutputToContain('✗ APP_URL con https')
        ->assertFailed();
});

it('sin clave del narrador solo avisa: la función sigue con el guion', function () {
    config(['telon.admin_token' => str_repeat('x', 20), 'app.key' => 'base64:x', 'telon.story.writer' => 'muse', 'telon.story.muse.api_key' => '']);

    $this->artisan('telon:preflight')->expectsOutputToContain('! MODEL_API_KEY para Muse')->assertSuccessful();
});

it('/healthz informa base, Pey, narrador y tiempo real', function () {
    $this->getJson('/healthz')->assertOk()->assertJson(['ok' => true, 'db' => true, 'pey' => 'simulator', 'writer' => 'scripted']);
});

it('el límite de votos usa la IP real que manda el túnel', function () {
    config(['telon.vote_rate_per_minute' => 1]);
    $show = createShow();
    $chapter = currentChapter($show['id'])['id'];
    $from = fn (string $ip) => $this->withHeader('X-Forwarded-For', $ip)
        ->postJson("/api/chapters/{$chapter}/votes", ['option' => 'a', 'channel' => 'push', 'phone' => '5512345678']);

    $from('203.0.113.1')->assertCreated();
    $from('203.0.113.1')->assertTooManyRequests();
    $from('203.0.113.2')->assertCreated(); // otra persona en la sala no paga el límite ajeno
});

it('el público simulado vota por la ruta real (QR → webhook firmado → voto)', function () {
    simulator();
    $show = createShow();
    $chapter = currentChapter($show['id']);

    $planned = $this->postJson('/api/simulator/crowd', ['chapterId' => $chapter['id'], 'votes' => 6, 'seconds' => 0, 'weights' => ['b' => 1]], admin())
        ->assertAccepted()->json('planned');

    expect($planned)->toBe(['b' => 6])
        ->and(showView($show['id'])['payments'])->toBe(6)
        ->and(currentChapter($show['id'])['tallies'][1])->toMatchArray(['key' => 'b', 'votes' => 6]);
});

it('el público simulado es solo para el operador y no existe en live', function () {
    $show = createShow();
    $body = ['chapterId' => currentChapter($show['id'])['id'], 'votes' => 1, 'seconds' => 0];

    $this->postJson('/api/simulator/crowd', $body)->assertUnauthorized();
    $this->postJson('/api/simulator/crowd', [...$body, 'votes' => 500], admin())->assertUnprocessable();
    config(['telon.pey.mode' => 'live', 'telon.pey.api_key' => 'k', 'telon.pey.webhook_secret' => 'whsec_x']);
    $this->postJson('/api/simulator/crowd', $body, admin())->assertNotFound();
});
