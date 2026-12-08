<?php

declare(strict_types=1);

namespace App\Http\Controllers;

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
        );

        return response()->json($ticket->toArray(), 201);
    }
}
