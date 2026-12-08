<?php

use App\Domain\Money;

it('pagar el QR de una opción cuenta un voto con el monto confirmado', function () {
    $show = createShow();
    $chapter = $show['chapters'][0];

    $result = payVote($chapter['id'], 'b');

    $current = currentChapter($show['id']);
    expect($result['statuses'])->toBe([200])
        ->and($current['tallies'][1])->toBe(['key' => 'b', 'amountCents' => 500, 'votes' => 1])
        ->and($current['leader'])->toBe('b')
        ->and(showView($show['id'])['raisedCents'])->toBe(500);
});

it('la pantalla reutiliza el QR vigente de cada opción', function () {
    $chapter = createShow()['chapters'][0];

    $first = vote($chapter['id'], 'a')->assertCreated()->json();
    $second = vote($chapter['id'], 'a')->assertCreated()->json();
    $other = vote($chapter['id'], 'b')->assertCreated()->json();

    expect($second['codiQrId'])->toBe($first['codiQrId'])
        ->and($other['codiQrId'])->not->toBe($first['codiQrId'])
        ->and($first['amountLabel'])->toBe('$5.00 MXN')
        ->and(mb_strlen($first['qrString']))->toBeGreaterThan(10);
});

it('muchas personas pagan el mismo QR y cada pago cuenta', function () {
    $show = createShow();
    $chapterId = $show['chapters'][0]['id'];
    $ticket = vote($chapterId, 'c')->json();

    simulator()->pay($ticket['codiQrId']);
    simulator()->pay($ticket['codiQrId']);
    simulator()->pay($ticket['codiQrId']);

    expect(currentChapter($show['id'])['tallies'][2]['votes'])->toBe(3);
});

it('la misma notificación entregada varias veces cuenta UNA vez', function () {
    $show = createShow();

    $result = payVote($show['chapters'][0]['id'], 'a', deliveries: 3);

    expect($result['statuses'])->toBe([200, 200, 200])
        ->and(currentChapter($show['id'])['tallies'][0]['votes'])->toBe(1)
        ->and($this->getJson('/api/operator/webhooks', admin())->json('deliveries'))->toHaveCount(1);
});

it('votar por notificación al celular guarda solo los últimos 4 dígitos', function () {
    $show = createShow();
    $chapterId = $show['chapters'][0]['id'];

    $ticket = vote($chapterId, 'b', 'push', '55 1234 5678')->assertCreated()->json();
    simulator()->pay(providerTx($ticket['paymentRequestId']));

    expect($ticket['phone'])->toBe('••••5678')
        ->and($ticket['qrString'])->toBeNull()
        ->and(currentChapter($show['id'])['tallies'][1]['votes'])->toBe(1);
    $this->assertDatabaseMissing('payment_requests', ['phone_masked' => '5512345678']);
});

it('valida el voto de entrada', function () {
    $chapterId = createShow()['chapters'][0]['id'];

    vote($chapterId, 'z')->assertUnprocessable()->assertJsonValidationErrors('option');
    vote($chapterId, 'a', 'push')->assertUnprocessable()->assertJsonValidationErrors('phone');
    vote($chapterId, 'a', 'push', '123')->assertUnprocessable()->assertJson(['error' => 'El celular debe tener 10 dígitos']);
});

it('al llegar a la meta la votación cierra y se escribe el siguiente capítulo', function () {
    $show = createShow(['goal' => 10]);
    $first = $show['chapters'][0];

    payVote($first['id'], 'c');
    payVote($first['id'], 'c');

    $view = showView($show['id']);
    expect($view['chapters'])->toHaveCount(2)
        ->and($view['chapters'][0]['decided'])->toBe('c')
        ->and($view['chapters'][0]['closeReason'])->toBe('goal')
        ->and($view['chapters'][1]['text'])->toContain($first['options'][2]['label'])
        ->and($view['stage'])->toBe('voting');
});

it('la historia termina en el último capítulo y la función acaba', function () {
    $show = createShow(['maxChapters' => 2]);
    $this->postJson("/api/chapters/{$show['chapters'][0]['id']}/close", [], admin())->assertOk()->assertJson(['closed' => true]);

    $view = showView($show['id']);
    expect($view['status'])->toBe('finished')
        ->and($view['stage'])->toBe('finished')
        ->and($view['chapters'][1]['status'])->toBe('final')
        ->and($view['chapters'][1]['options'])->toBe([]);
    $types = array_column($this->getJson("/api/shows/{$show['id']}/events")->json('events'), 'type');
    expect(end($types))->toBe('ShowFinished');
});

it('no se puede votar en un capítulo que ya cerró', function () {
    $show = createShow();
    $chapterId = $show['chapters'][0]['id'];
    $this->postJson("/api/chapters/{$chapterId}/close", [], admin());

    vote($chapterId, 'a')->assertUnprocessable()->assertJson(['error' => 'La votación de este capítulo ya cerró']);
});

it('un pago que llega tarde se registra como apoyo sin cambiar la decisión', function () {
    $show = createShow();
    $chapterId = $show['chapters'][0]['id'];
    $ticket = vote($chapterId, 'b')->json();
    $this->postJson("/api/chapters/{$chapterId}/close", [], admin());

    simulator()->pay($ticket['codiQrId']);

    $first = showView($show['id'])['chapters'][0];
    expect($first['decided'])->toBe('a')
        ->and($first['raisedCents'])->toBe(0)
        ->and(showView($show['id'])['raisedCents'])->toBe(500);
    $this->assertDatabaseHas('charges', ['chapter_id' => $chapterId, 'late' => true]);
    expect(array_column($this->getJson("/api/shows/{$show['id']}/events")->json('events'), 'type'))->toContain('LateSupportReceived');
});

it('cuenta el monto base que reporta Pey, no el que dice el webhook', function () {
    $show = createShow();
    $ticket = vote($show['chapters'][0]['id'], 'a')->json();

    simulator()->pay($ticket['codiQrId'], amountPesos: 7.5);

    expect(currentChapter($show['id'])['tallies'][0]['amountCents'])->toBe(Money::fromPesos(7.5)->cents);
});

function providerTx(string $paymentRequestId): string
{
    return (string) DB::table('payment_requests')->where('id', $paymentRequestId)->value('provider_transaction_id');
}
