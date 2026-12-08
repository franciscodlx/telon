<?php

use App\Application\UseCases\CloseDueVotings;
use App\Infrastructure\Queue\SimulatePaymentJob;
use Illuminate\Support\Facades\Queue;

it('el reloj cierra las votaciones vencidas y la historia avanza', function () {
    $show = createShow(['voteSeconds' => 60]);
    payVote($show['chapters'][0]['id'], 'b');

    $this->travel(59)->seconds();
    expect(app(CloseDueVotings::class)->execute())->toBe(0);

    $this->travel(2)->seconds();
    expect(app(CloseDueVotings::class)->execute())->toBe(1);

    $view = showView($show['id']);
    expect($view['chapters'][0]['closeReason'])->toBe('deadline')
        ->and($view['chapters'][0]['decided'])->toBe('b')
        ->and($view['chapters'])->toHaveCount(2);
});

it('cerrar a mano dos veces no escribe dos capítulos', function () {
    $show = createShow();
    $chapterId = $show['chapters'][0]['id'];

    $this->postJson("/api/chapters/{$chapterId}/close", [], admin())->assertJson(['closed' => true]);
    $this->postJson("/api/chapters/{$chapterId}/close", [], admin())->assertJson(['closed' => false]);
    $this->postJson("/api/shows/{$show['id']}/advance", [], admin())->assertAccepted();

    expect(showView($show['id'])['chapters'])->toHaveCount(2);
});

it('el simulador encola el pago como lo haría el banco', function () {
    Queue::fake();

    $this->postJson('/api/simulator/payments', ['ref' => 'abc', 'deliveries' => 2])->assertAccepted();

    Queue::assertPushed(SimulatePaymentJob::class, fn (SimulatePaymentJob $job) => $job->ref === 'abc' && $job->deliveries === 2);
});

it('en modo live el simulador no existe', function () {
    config(['telon.pey.mode' => 'live', 'telon.pey.webhook_secret' => 'whsec_'.base64_encode('x')]);

    $this->postJson('/api/simulator/payments', ['ref' => 'abc'])->assertNotFound();
});
