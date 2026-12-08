<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Errors\NotFound;
use App\Application\Ports\PaymentRequestRepository;
use App\Http\Requests\SimulatePaymentRequest;
use App\Infrastructure\Pey\SimulatedCrowd;
use App\Infrastructure\Queue\SimulatePaymentJob;
use App\Providers\TelonServiceProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Solo en modo simulador: «paga» un cobro emitido. En live responde 404. */
final class SimulatorController
{
    public function pay(SimulatePaymentRequest $request, PaymentRequestRepository $requests): JsonResponse
    {
        abort_if(TelonServiceProvider::isLive(), 404);
        $ref = $request->string('ref')->toString();
        if ($ref === '') {
            // Desde la web: el id del voto basta (QR → codiQrId, notificación → transacción, liga → su id).
            $voteId = $request->string('paymentRequestId')->toString();
            $vote = $requests->find($voteId) ?? throw NotFound::of('el voto', $voteId);
            $ref = (string) ($vote->codiQrId ?? $vote->providerTransactionId ?? $vote->paymentLinkId);
        }
        SimulatePaymentJob::dispatch(
            $ref,
            $request->filled('amount') ? $request->float('amount') : null,
            $request->filled('deliveries') ? $request->integer('deliveries') : 1,
        );

        return response()->json(['queued' => true], 202);
    }

    /** «Público simulado» (operador): reparte N pagos entre las opciones a lo largo de unos segundos. */
    public function crowd(Request $request, SimulatedCrowd $crowd): JsonResponse
    {
        abort_if(TelonServiceProvider::isLive(), 404);
        $data = $request->validate([
            'chapterId' => ['required', 'string', 'max:64'],
            'votes' => ['required', 'integer', 'min:1', 'max:100'],
            'seconds' => ['required', 'integer', 'min:0', 'max:300'],
            'weights' => ['nullable', 'array:a,b,c'],
            'weights.*' => ['integer', 'min:0', 'max:100'],
        ]);
        /** @var array<string, int> $weights */
        $weights = array_filter($data['weights'] ?? [], fn (int $w): bool => $w > 0);

        return response()->json(['planned' => $crowd->cheer($data['chapterId'], (int) $data['votes'], (int) $data['seconds'], $weights)], 202);
    }
}
