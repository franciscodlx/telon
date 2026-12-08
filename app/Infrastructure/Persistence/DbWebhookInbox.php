<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Ports\Clock;
use App\Application\Ports\WebhookInbox;
use Illuminate\Database\ConnectionInterface;

final readonly class DbWebhookInbox implements WebhookInbox
{
    public function __construct(private ConnectionInterface $db, private Clock $clock) {}

    public function has(string $deliveryId): bool
    {
        return $this->db->table('webhook_deliveries')->where('delivery_id', $deliveryId)->exists();
    }

    public function record(string $deliveryId, string $eventType, string $outcome, ?string $showId = null): void
    {
        $this->db->table('webhook_deliveries')->insert([
            'delivery_id' => $deliveryId,
            'event_type' => $eventType,
            'outcome' => $outcome,
            'received_at' => Time::toDb($this->clock->now()),
            'show_id' => $showId,
        ]);
    }

    public function noteRepeat(string $deliveryId): void
    {
        $this->db->table('webhook_deliveries')->where('delivery_id', $deliveryId)->increment('repeats');
    }

    public function duplicatesForShow(string $showId): int
    {
        $deliveries = $this->db->table('webhook_deliveries')->where('show_id', $showId);

        return (int) (clone $deliveries)->sum('repeats') + (clone $deliveries)->where('outcome', 'duplicate')->count();
    }

    public function recent(int $limit): array
    {
        return array_values($this->db->table('webhook_deliveries')->orderByDesc('received_at')->limit($limit)->get()
            ->map(fn (\stdClass $row): array => [
                'deliveryId' => (string) $row->delivery_id,
                'eventType' => (string) $row->event_type,
                'outcome' => (string) $row->outcome,
                'receivedAt' => Time::required($row->received_at)->format(DATE_ATOM),
            ])->all());
    }
}
