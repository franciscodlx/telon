<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\Show;

interface ShowRepository
{
    public function save(Show $show): void;

    public function find(string $id): ?Show;

    /** @return list<Show> Las más recientes primero. */
    public function recent(int $limit): array;
}
