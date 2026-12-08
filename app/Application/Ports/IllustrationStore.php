<?php

declare(strict_types=1);

namespace App\Application\Ports;

interface IllustrationStore
{
    public function save(string $chapterId, Illustration $illustration): void;

    public function has(string $chapterId): bool;

    public function find(string $chapterId): ?Illustration;
}
