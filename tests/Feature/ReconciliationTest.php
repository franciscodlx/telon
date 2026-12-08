<?php

it('si el webhook se pierde, la conciliación encuentra el pago', function () {
    $show = createShow();
    $ticket = vote($show['chapters'][0]['id'], 'b')->json();

    simulator()->pay($ticket['codiQrId'], deliveries: 0);
    expect(currentChapter($show['id'])['tallies'][1]['votes'])->toBe(0);

    $this->postJson('/api/operator/reconcile', [], admin())
        ->assertOk()
        ->assertJson(['applied' => 1, 'failed' => 0]);
    expect(currentChapter($show['id'])['tallies'][1]['votes'])->toBe(1);
});

it('si el webhook llega después de conciliar, no cuenta dos veces', function () {
    $show = createShow();
    $ticket = vote($show['chapters'][0]['id'], 'a')->json();
    simulator()->pay($ticket['codiQrId'], deliveries: 0);
    $this->postJson('/api/operator/reconcile', [], admin());

    // Reenviar la misma transacción: Pey reintenta tarde.
    $this->postJson('/api/operator/reconcile', [], admin())->assertJson(['applied' => 0]);

    expect(currentChapter($show['id'])['tallies'][0]['votes'])->toBe(1);
});

it('concilia también notificaciones al celular sin aviso', function () {
    $show = createShow();
    $ticket = vote($show['chapters'][0]['id'], 'c', 'push', '5512345678')->json();
    $tx = (string) DB::table('payment_requests')->where('id', $ticket['paymentRequestId'])->value('provider_transaction_id');

    simulator()->pay($tx, deliveries: 0);
    $this->postJson('/api/operator/reconcile', [], admin())->assertJson(['applied' => 1]);

    expect(currentChapter($show['id'])['tallies'][2]['votes'])->toBe(1);
    $this->assertDatabaseHas('payment_requests', ['id' => $ticket['paymentRequestId'], 'paid' => true]);
});

it('ignora cobros que expiraron hace mucho', function () {
    $show = createShow();
    vote($show['chapters'][0]['id'], 'a');

    $this->travel(2)->hours();

    $this->postJson('/api/operator/reconcile', [], admin())->assertJson(['checked' => 0]);
});
