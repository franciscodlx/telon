<?php

declare(strict_types=1);

namespace App\Http\Controllers;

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
}
