<?php

declare(strict_types=1);

namespace App\Infrastructure\Queue;

use App\Application\Ports\IllustrationQueue;
use Illuminate\Contracts\Bus\Dispatcher;

final readonly class LaravelIllustrationQueue implements IllustrationQueue
{
    public function __construct(private Dispatcher $bus) {}

    public function enqueue(string $chapterId): void
    {
        $this->bus->dispatch(new IllustrateChapterJob($chapterId));
    }
}
