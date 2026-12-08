<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\SimulatePaymentRequest;
use App\Infrastructure\Queue\SimulatePaymentJob;
use App\Providers\TelonServiceProvider;
use Illuminate\Http\JsonResponse;

/** Solo en modo simulador: «paga» un cobro emitido. En live responde 404. */
final class SimulatorController
{
    public function pay(SimulatePaymentRequest $request): JsonResponse
    {
        abort_if(TelonServiceProvider::isLive(), 404);
        SimulatePaymentJob::dispatch(
            $request->string('ref')->toString(),
            $request->filled('amount') ? $request->float('amount') : null,
            $request->filled('deliveries') ? $request->integer('deliveries') : 1,
        );

        return response()->json(['queued' => true], 202);
    }
}
