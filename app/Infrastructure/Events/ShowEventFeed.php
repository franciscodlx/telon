<?php

declare(strict_types=1);

namespace App\Infrastructure\Events;

use App\Infrastructure\Persistence\Time;
use Illuminate\Database\ConnectionInterface;

/** Lectura de la bitácora: lo que pasó en la función después de cierta secuencia. */
final readonly class ShowEventFeed
{
    public function __construct(private ConnectionInterface $db) {}

    /** @return list<array{sequence: int, type: string, payload: mixed, occurredAt: string}> */
    public function after(string $showId, int $sequence, int $limit = 200): array
    {
        return array_values($this->db->table('show_events')
            ->where('show_id', $showId)
            ->where('id', '>', $sequence)
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->map(fn (\stdClass $row): array => [
                'sequence' => (int) $row->id,
                'type' => (string) $row->type,
                'payload' => json_decode((string) $row->payload, true),
                'occurredAt' => Time::required($row->occurred_at)->format(DATE_ATOM),
            ])->all());
    }

    /** Último número de secuencia de la función (0 si aún no pasa nada): desde ahí se escucha. */
    public function lastSequence(string $showId): int
    {
        return (int) $this->db->table('show_events')->where('show_id', $showId)->max('id');
    }
}
