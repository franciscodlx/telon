<?php

use App\Infrastructure\Pey\StandardWebhooks;
use App\Providers\TelonServiceProvider;
use Illuminate\Testing\TestResponse;

function postWebhook(array|string $payload, ?string $secret = null, ?int $timestamp = null, string $id = 'msg_test'): TestResponse
{
    $body = is_string($payload) ? $payload : json_encode($payload);
    $timestamp ??= now()->getTimestamp();
    $signature = (new StandardWebhooks($secret ?? TelonServiceProvider::DEV_WEBHOOK_SECRET))->sign($id, $timestamp, $body);

    return test()->call('POST', '/webhooks/pey', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_WEBHOOK_ID' => $id,
        'HTTP_WEBHOOK_TIMESTAMP' => (string) $timestamp,
        'HTTP_WEBHOOK_SIGNATURE' => $signature,
    ], $body);
}

it('rechaza firmas que no son de Pey', function () {
    postWebhook(['type' => 'codi.qr.payment_received'], 'whsec_'.base64_encode('impostor'))
        ->assertUnauthorized();
    $this->assertDatabaseCount('webhook_deliveries', 0);
});

it('rechaza entregas repetidas fuera de la ventana de tiempo', function () {
    postWebhook(['type' => 'bank.account.updated'], timestamp: now()->subMinutes(10)->getTimestamp())->assertUnauthorized();
});

it('acepta e ignora eventos que no son pagos', function () {
    postWebhook(['type' => 'bank.account.updated', 'clabe' => '000'])->assertOk()->assertJson(['outcome' => 'ignored']);
    $this->assertDatabaseHas('webhook_deliveries', ['delivery_id' => 'msg_test', 'outcome' => 'ignored']);
});

it('responde 400 a un contrato roto con firma válida', function () {
    postWebhook(['type' => 'codi.qr.payment_received', 'amount' => 5])->assertBadRequest();
});

it('pide reintento (503) si Pey aún no confirma la transacción', function () {
    postWebhook([
        'type' => 'codi.qr.payment_received', 'amount' => 5, 'transactionId' => 'NO-EXISTE',
        'datePaid' => now()->getTimestamp(), 'codiQrId' => 'abc',
    ])->assertStatus(503)->assertJson(['outcome' => 'unconfirmed']);
    // No se registra: el reintento de Pey vuelve a intentar.
    $this->assertDatabaseCount('webhook_deliveries', 0);
});

it('registra como «unmatched» un pago real que no es de un voto nuestro', function () {
    config(['telon.pey.confirm_with_provider' => false]);

    postWebhook([
        'type' => 'codi.pn.payment_received', 'amount' => 5, 'transactionId' => 'AJENO',
        'datePaid' => now()->getTimestamp(),
    ])->assertOk()->assertJson(['outcome' => 'unmatched']);
    $this->assertDatabaseCount('charges', 0);
});

it('no acepta un pago cuya metadata apunta a otro capítulo', function () {
    config(['telon.pey.confirm_with_provider' => false]);
    $show = createShow();
    $ticket = vote($show['chapters'][0]['id'], 'a')->json();

    postWebhook([
        'type' => 'codi.qr.payment_received', 'amount' => 5, 'transactionId' => 'TX-X', 'codiQrId' => $ticket['codiQrId'],
        'datePaid' => now()->getTimestamp(), 'metadata' => ['externalMetadata' => ['chapterId' => 'otro']],
    ])->assertOk()->assertJson(['outcome' => 'unmatched']);
});

it('el webhook vive fuera del grupo web: sin CSRF, sesión ni cookies (Pey no tiene token)', function () {
    $route = app('router')->getRoutes()->getByName('webhooks.pey');

    expect($route)->not->toBeNull()
        ->and($route->gatherMiddleware())->not->toContain('web');
});
