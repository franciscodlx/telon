<?php

declare(strict_types=1);

namespace App\Infrastructure\Queue;

use App\Application\Ports\IllustrationQueue;

/** ILLUSTRATOR=none: no se ilustra nada. */
final readonly class NullIllustrationQueue implements IllustrationQueue
{
    public function enqueue(string $chapterId): void {}
}
