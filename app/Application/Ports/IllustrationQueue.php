<?php

declare(strict_types=1);

namespace App\Application\Ports;

interface IllustrationQueue
{
    public function enqueue(string $chapterId): void;
}
