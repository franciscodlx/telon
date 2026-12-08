<?php

use App\Infrastructure\Pey\PeySimulator;
use App\Infrastructure\Pey\WebhookDelivery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Support\KernelWebhookDelivery;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

const ADMIN_TOKEN = 'test-admin-token';

/** @return array<string, string> */
function admin(): array
{
    return ['Authorization' => 'Bearer '.ADMIN_TOKEN];
}

/**
 * Crea una función por la API (el capítulo 1 se escribe con la cola síncrona).
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function createShow(array $overrides = []): array
{
    return test()->postJson('/api/shows', [
        'title' => 'La noche del faro',
        'premise' => 'Una farera descubre que su faro guía barcos que no existen.',
        'votePrice' => 5,
        'maxChapters' => 3,
        ...$overrides,
    ], admin())->assertCreated()->json();
}

/** @return array<string, mixed> */
function showView(string $showId): array
{
    return test()->getJson("/api/shows/{$showId}")->assertOk()->json();
}

/** @return array<string, mixed> */
function currentChapter(string $showId): array
{
    $view = showView($showId);

    return collect($view['chapters'])->firstWhere('id', $view['currentChapterId']);
}

function vote(string $chapterId, string $option, string $channel = 'qr', ?string $phone = null): TestResponse
{
    return test()->postJson("/api/chapters/{$chapterId}/votes", array_filter([
        'option' => $option,
        'channel' => $channel,
        'phone' => $phone,
    ]));
}

/** El simulador entrega los webhooks al kernel de la app (mismo camino que producción). */
function simulator(): PeySimulator
{
    app()->instance(WebhookDelivery::class, new KernelWebhookDelivery);

    return app(PeySimulator::class);
}

/**
 * Paga un voto en el simulador y devuelve los HTTP status de las entregas.
 *
 * @return array{transactionId: string, statuses: list<int>}
 */
function payVote(string $chapterId, string $option, int $deliveries = 1): array
{
    $ticket = vote($chapterId, $option)->assertCreated()->json();

    return simulator()->pay($ticket['codiQrId'], deliveries: $deliveries);
}
