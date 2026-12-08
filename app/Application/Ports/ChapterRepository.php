<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\Chapter;

/** Los capítulos vuelven con su conteo de votos, calculado del libro de cargos. */
interface ChapterRepository
{
    /** Inserta o actualiza. La pareja (función, número) es única: segunda barrera contra escribir dos veces. */
    public function save(Chapter $chapter): void;

    public function find(string $id): ?Chapter;

    public function findByNumber(string $showId, int $number): ?Chapter;

    public function latestOf(string $showId): ?Chapter;

    /** @return list<Chapter> En orden de lectura. */
    public function listOf(string $showId): array;

    /** @return list<Chapter> Capítulos votando cuyo tiempo ya venció. */
    public function listDue(\DateTimeImmutable $now): array;
}
