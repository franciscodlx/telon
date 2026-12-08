<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Ports\ChapterWritingQueue;
use App\Application\Ports\ShowRepository;
use App\Application\UseCases\CreateShow;
use App\Application\UseCases\GetMural;
use App\Application\UseCases\GetShowStats;
use App\Application\UseCases\GetShowView;
use App\Domain\Show;
use App\Http\Requests\CreateShowRequest;
use App\Infrastructure\Events\ShowEventFeed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ShowController
{
    public function index(ShowRepository $shows): JsonResponse
    {
        return response()->json(['shows' => array_map(fn (Show $s): array => [
            'id' => $s->id,
            'title' => $s->title,
            'status' => $s->status()->value,
            'createdAt' => $s->createdAt->format(DATE_ATOM),
        ], $shows->recent(20))]);
    }

    public function store(CreateShowRequest $request, CreateShow $createShow, GetShowView $view): JsonResponse
    {
        $show = $createShow->execute(
            title: $request->string('title')->toString(),
            premise: $request->string('premise')->toString(),
            votePricePesos: $request->float('votePrice'),
            maxChapters: $request->integer('maxChapters'),
            voteSeconds: $request->filled('voteSeconds') ? $request->integer('voteSeconds') : null,
            goalPesos: $request->filled('goal') ? $request->float('goal') : null,
        );

        return response()->json($view->execute($show->id), 201);
    }

    /**
     * Vista + la secuencia de la bitácora a partir de la cual escuchar. La secuencia se lee ANTES
     * que la vista: un evento que caiga en medio se vuelve a recibir (inofensivo), nunca se pierde.
     */
    public function show(string $showId, GetShowView $view, ShowEventFeed $feed): JsonResponse
    {
        $sequence = $feed->lastSequence($showId);

        return response()->json([...$view->execute($showId), 'lastSequence' => $sequence]);
    }

    /** Mural colectivo: un trazo por pago, agrupados por capítulo. */
    public function mural(string $showId, GetMural $mural): JsonResponse
    {
        return response()->json($mural->execute($showId));
    }

    /** Los números de la función: agregados, sin datos personales (ADR 0018). */
    public function stats(string $showId, GetShowStats $stats): JsonResponse
    {
        return response()->json($stats->execute($showId));
    }

    /** Bitácora para ponerse al día (o para sondear si no hay WebSockets). */
    public function events(string $showId, Request $request, ShowEventFeed $feed, GetShowView $view): JsonResponse
    {
        $view->execute($showId); // 404 si no existe

        return response()->json(['events' => $feed->after($showId, max(0, $request->integer('after')))]);
    }

    /** Red de seguridad del operador: pide escribir el siguiente capítulo (idempotente). */
    public function advance(string $showId, ChapterWritingQueue $queue, GetShowView $view): JsonResponse
    {
        $view->execute($showId);
        $queue->enqueue($showId);

        return response()->json(['queued' => true], 202);
    }
}
