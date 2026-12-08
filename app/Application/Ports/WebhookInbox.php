<?php

declare(strict_types=1);

namespace App\Application\Ports;

/** Bandeja de entrada de webhooks: deduplica entregas por su webhook-id. */
interface WebhookInbox
{
    public function has(string $deliveryId): bool;

    public function record(string $deliveryId, string $eventType, string $outcome): void;

    /** @return list<array{deliveryId: string, eventType: string, outcome: string, receivedAt: string}> */
    public function recent(int $limit): array;
}
