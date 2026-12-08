<?php

declare(strict_types=1);

namespace App\Infrastructure\Queue;

use App\Application\Ports\ChapterWritingQueue;
use Illuminate\Contracts\Bus\Dispatcher;

final readonly class LaravelChapterWritingQueue implements ChapterWritingQueue
{
    public function __construct(private Dispatcher $bus) {}

    public function enqueue(string $showId): void
    {
        $this->bus->dispatch(new WriteChapterJob($showId));
    }
}
