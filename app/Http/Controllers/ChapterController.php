<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\UseCases\CloseVoting;
use App\Domain\CloseReason;
use Illuminate\Http\JsonResponse;

final class ChapterController
{
    public function close(string $chapterId, CloseVoting $closeVoting): JsonResponse
    {
        return response()->json(['closed' => $closeVoting->execute($chapterId, CloseReason::Manual)]);
    }
}
