<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Ports\Clock;
use App\Application\UseCases\GetVoteStatus;
use App\Application\UseCases\RequestVote;
use App\Http\Requests\RequestVoteRequest;
use Illuminate\Http\JsonResponse;

final class VoteController
{
    public function store(string $chapterId, RequestVoteRequest $request, RequestVote $requestVote): JsonResponse
    {
        $ticket = $requestVote->execute(
            $chapterId,
            $request->string('option')->toString(),
            $request->channel(),
            $request->filled('phone') ? $request->string('phone')->toString() : null,
            $request->filled('wish') ? $request->string('wish')->toString() : null,
        );

        return response()->json($ticket->toArray(), 201);
    }

    /** El celular pregunta si su notificación ya se pagó (además de escuchar los eventos). */
    public function show(string $paymentRequestId, GetVoteStatus $status, Clock $clock): JsonResponse
    {
        return response()->json($status->execute($paymentRequestId, $clock->now()));
    }
}
