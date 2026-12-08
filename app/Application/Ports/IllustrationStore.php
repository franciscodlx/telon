<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Application\Errors\IllustrationFailed;

interface IllustrationStore
{
    /** @throws IllustrationFailed si no se pudo guardar (la historia sigue sin imagen) */
    public function save(string $chapterId, Illustration $illustration): void;

    public function has(string $chapterId): bool;

    public function find(string $chapterId): ?Illustration;
}
