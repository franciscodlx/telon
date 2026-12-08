<?php

/** Iteración 10 (ADR 0019): endurecimiento antes de abrir al público. */
it('CORS no da permiso a sitios ajenos', function () {
    $allowed = $this->call('OPTIONS', '/api/shows', [], [], [], [
        'HTTP_ORIGIN' => 'https://evil.example',
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
    ])->headers->get('Access-Control-Allow-Origin');

    expect($allowed)->not->toBe('*')->not->toBe('https://evil.example');
});

it('no deja inundar de cobros el celular de otra persona', function () {
    config(['telon.push_per_phone_per_10_minutes' => 2]);
    $chapterId = createShow()['chapters'][0]['id'];

    vote($chapterId, 'a', 'push', '5512345678')->assertCreated();
    vote($chapterId, 'b', 'push', '55 1234 5678')->assertCreated();
    vote($chapterId, 'c', 'push', '5512345678')->assertStatus(429)
        ->assertJson(['error' => 'Ya enviamos varios cobros a ese celular. Espera unos minutos o paga con el QR.']);
    vote($chapterId, 'c', 'push', '5598765432')->assertCreated();
});

it('limita los intentos fallidos del token de operador', function () {
    config(['telon.admin_failures_per_minute' => 3]);
    foreach (range(1, 3) as $_) {
        $this->getJson('/api/shows', ['Authorization' => 'Bearer malo'])->assertUnauthorized();
    }
    $this->getJson('/api/shows', ['Authorization' => 'Bearer malo'])->assertStatus(429);
});

it('rechaza avisos demasiado grandes sin verificarlos', function () {
    config(['telon.webhook_max_bytes' => 100]);
    $this->call('POST', '/webhooks/pey', [], [], [], ['CONTENT_TYPE' => 'application/json'], str_repeat('x', 200))
        ->assertStatus(413);
    $this->assertDatabaseCount('webhook_deliveries', 0);
});
