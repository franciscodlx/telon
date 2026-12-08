<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Ports\ServiceHealth;
use App\Application\Ports\WebhookInbox;
use App\Application\UseCases\ReconcilePayments;
use App\Providers\TelonServiceProvider;
use Illuminate\Http\JsonResponse;

final class OperatorController
{
    /** «Conciliar ahora»: pregunta a Pey por pagos cuyo webhook no ha llegado. */
    public function reconcile(ReconcilePayments $reconcile): JsonResponse
    {
        return response()->json($reconcile->execute());
    }

    /** Panel «Notificaciones del banco»: últimas entregas y qué se hizo con cada una. */
    public function webhooks(WebhookInbox $inbox): JsonResponse
    {
        return response()->json([
            'mode' => TelonServiceProvider::isLive() ? 'live' : 'simulator',
            'deliveries' => $inbox->recent(50),
        ]);
    }

    /**
     * «Estado de los servicios»: último resultado de Pey, del narrador y del ilustrador.
     * Sirve para ver antes de la demo que CoDi está activo y que Muse responde.
     */
    public function health(ServiceHealth $health): JsonResponse
    {
        $state = fn (string $service, array $extra): array => [
            ...$extra,
            ...($health->last($service) ?? ['ok' => null, 'kind' => null, 'message' => null, 'at' => null]),
        ];

        return response()->json([
            'pey' => $state('pey', ['mode' => TelonServiceProvider::isLive() ? 'live' : 'simulator']),
            'narrator' => $state('narrator', ['writer' => (string) config('telon.story.writer')]),
            'illustrator' => $state('illustrator', ['driver' => (string) config('telon.illustrations.driver')]),
            'moderator' => $state('moderator', ['driver' => (string) config('telon.wishes.moderator')]),
            'realtime' => (string) config('broadcasting.default'),
        ]);
    }
}
