<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Errors\NotFound;
use App\Application\Ports\PaymentRequestRepository;
use App\Http\Requests\SimulatePaymentRequest;
use App\Infrastructure\Queue\SimulatePaymentJob;
use App\Providers\TelonServiceProvider;
use Illuminate\Http\JsonResponse;

/** Solo en modo simulador: «paga» un cobro emitido. En live responde 404. */
final class SimulatorController
{
    public function pay(SimulatePaymentRequest $request, PaymentRequestRepository $requests): JsonResponse
    {
        abort_if(TelonServiceProvider::isLive(), 404);
        $ref = $request->string('ref')->toString();
        if ($ref === '') {
            // Desde la web: el id del voto basta (QR → codiQrId, notificación → transacción).
            $voteId = $request->string('paymentRequestId')->toString();
            $vote = $requests->find($voteId) ?? throw NotFound::of('el voto', $voteId);
            $ref = (string) ($vote->codiQrId ?? $vote->providerTransactionId);
        }
        SimulatePaymentJob::dispatch(
            $ref,
            $request->filled('amount') ? $request->float('amount') : null,
            $request->filled('deliveries') ? $request->integer('deliveries') : 1,
        );

        return response()->json(['queued' => true], 202);
    }
}
