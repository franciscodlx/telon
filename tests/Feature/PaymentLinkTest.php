<?php

use App\Application\Ports\PaymentLinkCharge;
use App\Domain\Money;
use App\Infrastructure\Pey\PeyHttpGateway;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** Iteración 7 (ADR 0016): pagar con tarjeta por la liga de pago de Pey, para quien no tiene CoDi. */
function linkId(string $paymentRequestId): string
{
    return (string) DB::table('payment_requests')->where('id', $paymentRequestId)->value('payment_link_id');
}

it('votar con tarjeta emite una liga de pago que regresa a la página de voto', function () {
    config(['app.url' => 'https://telon.example']);
    $show = createShow();

    $ticket = vote($show['chapters'][0]['id'], 'b', 'link')->assertCreated()->json();

    expect($ticket['channel'])->toBe('LINK')
        ->and($ticket['qrString'])->toBeNull()
        ->and($ticket['phone'])->toBeNull()
        ->and($ticket['paymentUrl'])->toBe("https://telon.example/v/{$show['id']}?voto={$ticket['paymentRequestId']}")
        ->and(linkId($ticket['paymentRequestId']))->not->toBe('');
});

it('pagar la liga cuenta el voto una vez aunque Pey avise varias veces', function () {
    $show = createShow();
    $ticket = vote($show['chapters'][0]['id'], 'c', 'link')->json();

    $result = simulator()->pay(linkId($ticket['paymentRequestId']), deliveries: 3);

    expect($result['statuses'])->toBe([200, 200, 200])
        ->and(currentChapter($show['id'])['tallies'][2])->toBe(['key' => 'c', 'amountCents' => 500, 'votes' => 1])
        ->and($this->getJson("/api/votes/{$ticket['paymentRequestId']}")->json())
        ->toMatchArray(['channel' => 'LINK', 'optionKey' => 'c', 'paid' => true, 'amountLabel' => '$5.00 MXN']);
    $this->assertDatabaseHas('charges', ['payment_request_id' => $ticket['paymentRequestId'], 'channel' => 'LINK']);
});

it('una liga se paga una sola vez', function () {
    $ticket = vote(createShow()['chapters'][0]['id'], 'a', 'link')->json();
    simulator()->pay(linkId($ticket['paymentRequestId']));

    expect(fn () => simulator()->pay(linkId($ticket['paymentRequestId'])))
        ->toThrow(InvalidArgumentException::class, 'Esa liga de pago ya se pagó');
});

it('el celular puede «pagar» su liga en el simulador con el id del voto', function () {
    $show = createShow();
    $ticket = vote($show['chapters'][0]['id'], 'a', 'link')->json();
    simulator();

    $this->postJson('/api/simulator/payments', ['paymentRequestId' => $ticket['paymentRequestId']])->assertAccepted();

    expect(currentChapter($show['id'])['tallies'][0]['votes'])->toBe(1);
});

it('si el aviso de la liga se pierde, la conciliación lo encuentra', function () {
    $show = createShow();
    $ticket = vote($show['chapters'][0]['id'], 'b', 'link')->json();

    simulator()->pay(linkId($ticket['paymentRequestId']), deliveries: 0);
    $this->postJson('/api/operator/reconcile', [], admin())->assertJson(['applied' => 1]);
    $this->postJson('/api/operator/reconcile', [], admin())->assertJson(['applied' => 0]);

    expect(currentChapter($show['id'])['tallies'][1]['votes'])->toBe(1);
    $this->assertDatabaseHas('payment_requests', ['id' => $ticket['paymentRequestId'], 'paid' => true]);
});

it('crea la liga con el contrato de Pey (pesos, URLs de regreso, referencia)', function () {
    Http::fake(['api.pey.mx/payment-link/create' => Http::response(['id' => '01LINK', 'url' => 'https://app.pey.mx/payment-link/01LINK'])]);
    $gateway = new PeyHttpGateway(app(Factory::class), 'https://api.pey.mx', 'pey_test_key', 5);

    $link = $gateway->createPaymentLink(new PaymentLinkCharge(
        Money::cents(550), 'pr1', 'https://t.example/v/s1?voto=pr1', 'https://t.example/v/s1', ['paymentRequestId' => 'pr1'],
    ));

    expect($link)->toBe(['paymentLinkId' => '01LINK', 'url' => 'https://app.pey.mx/payment-link/01LINK']);
    Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Bearer pey_test_key')
        && $r['amount'] === 5.5
        && $r['clientReferenceId'] === 'pr1'
        && $r['successUrl'] === 'https://t.example/v/s1?voto=pr1'
        && $r['backUrl'] === 'https://t.example/v/s1'
        && ! isset($r['isMultiplePayments']));
});

it('al conciliar una liga confirma cada transacción en Pey y solo cuenta las pagadas', function () {
    Http::fake([
        'api.pey.mx/payment-link/01LINK' => Http::response(['id' => '01LINK', 'status' => 'PAID', 'transactions' => [
            ['transactionId' => 'TXA'], ['transactionId' => 'TXB'],
        ]]),
        'api.pey.mx/transaction/TXA' => Http::response(['id' => 'TXA', 'status' => 'DECLINED', 'amount' => 5]),
        'api.pey.mx/transaction/TXB' => Http::response(['id' => 'TXB', 'status' => 'PAID', 'amount' => 5.8, 'amountBreakdown' => ['base' => 5]]),
    ]);
    $gateway = new PeyHttpGateway(app(Factory::class), 'https://api.pey.mx', 'pey_test_key', 5);

    $txs = $gateway->listPaymentLinkTransactions('01LINK');

    expect(array_map(fn ($t) => [$t->id, $t->paid, $t->amount->cents], $txs))->toBe([['TXA', false, 500], ['TXB', true, 500]]);
});
