<?php

use App\Application\UseCases\GetShowStats;
use App\Infrastructure\Pey\StandardWebhooks;
use App\Providers\TelonServiceProvider;
use Illuminate\Support\Facades\DB;

/** Iteración 9 (ADR 0018): los números de la función. */
it('cuenta pagos por canal, avisos repetidos bloqueados y encargos', function () {
    $show = createShow();
    $chapterId = $show['chapters'][0]['id'];

    payVote($chapterId, 'a', deliveries: 3);              // QR: Pey avisa 3 veces → 2 bloqueados
    $push = vote($chapterId, 'b', 'push', '5512345678')->json();
    simulator()->pay((string) DB::table('payment_requests')->where('id', $push['paymentRequestId'])->value('provider_transaction_id'));
    $link = $this->postJson("/api/chapters/{$chapterId}/votes", ['option' => 'b', 'channel' => 'link', 'wish' => 'que llueva confeti'])->json();
    simulator()->pay((string) DB::table('payment_requests')->where('id', $link['paymentRequestId'])->value('payment_link_id'), deliveries: 2);

    $stats = $this->getJson("/api/shows/{$show['id']}/stats")->assertOk()->json();

    expect($stats)->toMatchArray([
        'payments' => 3,
        'raisedCents' => 500 + 500 + 1500,
        'raisedLabel' => '$25.00 MXN',
        'byChannel' => ['qr' => 1, 'push' => 1, 'link' => 1],
        'duplicatesBlocked' => 3,
        'countedTwice' => 0,
        'lateSupport' => 0,
        'chapters' => 1,
        'wishesPaid' => 1,
        'wishesFulfilled' => 0,
    ])->and($stats['secondsToCount']['p50'])->toBe(0);
});

it('un aviso que llega después de conciliar cuenta como repetido de esa función, no como voto', function () {
    $show = createShow();
    $ticket = vote($show['chapters'][0]['id'], 'c')->json();
    $paid = simulator()->pay($ticket['codiQrId'], deliveries: 0);
    $this->postJson('/api/operator/reconcile', [], admin())->assertJson(['applied' => 1]);

    // Pey entrega tarde el aviso de ese mismo cargo (webhook-id nuevo): el libro lo reconoce.
    $body = (string) json_encode([
        'type' => 'codi.qr.payment_received', 'amount' => 5, 'codiQrId' => $ticket['codiQrId'],
        'transactionId' => $paid['transactionId'], 'datePaid' => now()->getTimestamp(), 'numRef' => '1234567',
        'metadata' => ['externalMetadata' => ['paymentRequestId' => $ticket['paymentRequestId']]],
    ]);
    $ts = now()->getTimestamp();
    $this->call('POST', '/webhooks/pey', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_WEBHOOK_ID' => 'msg_tarde',
        'HTTP_WEBHOOK_TIMESTAMP' => (string) $ts,
        'HTTP_WEBHOOK_SIGNATURE' => (new StandardWebhooks(TelonServiceProvider::DEV_WEBHOOK_SECRET))->sign('msg_tarde', $ts, $body),
    ], $body)->assertOk()->assertJson(['outcome' => 'duplicate']);

    expect($this->getJson("/api/shows/{$show['id']}/stats")->json())->toMatchArray(['payments' => 1, 'duplicatesBlocked' => 1]);
});

it('al cerrar, el encargo cumplido aparece en los números', function () {
    $show = createShow();
    $chapterId = $show['chapters'][0]['id'];
    $wish = $this->postJson("/api/chapters/{$chapterId}/votes", ['option' => 'a', 'channel' => 'link', 'wish' => 'que aparezca una ballena'])->json();
    simulator()->pay((string) DB::table('payment_requests')->where('id', $wish['paymentRequestId'])->value('payment_link_id'));
    $this->postJson("/api/chapters/{$chapterId}/close", [], admin())->assertOk();

    expect($this->getJson("/api/shows/{$show['id']}/stats")->json())->toMatchArray(['chapters' => 2, 'wishesPaid' => 1, 'wishesFulfilled' => 1]);
});

it('calcula percentiles sin sorpresas', function () {
    expect(GetShowStats::percentile([], 50))->toBeNull()
        ->and(GetShowStats::percentile([3, 1, 2], 50))->toBe(2)
        ->and(GetShowStats::percentile(range(1, 100), 95))->toBe(95)
        ->and(GetShowStats::percentile([7], 95))->toBe(7);
});

it('una función que no existe responde 404', function () {
    $this->getJson('/api/shows/no-existe/stats')->assertNotFound();
});
