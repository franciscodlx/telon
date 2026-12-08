<?php

declare(strict_types=1);

namespace App\Application\Ports;

/** Bandeja de entrada de webhooks: deduplica entregas por su webhook-id. */
interface WebhookInbox
{
    public function has(string $deliveryId): bool;

    public function record(string $deliveryId, string $eventType, string $outcome, ?string $showId = null): void;

    /** Pey reentregó un aviso que ya procesamos (mismo webhook-id): solo se cuenta. */
    public function noteRepeat(string $deliveryId): void;

    /** Avisos que no contaron dos veces: reentregas + cargos que ya estaban aplicados. */
    public function duplicatesForShow(string $showId): int;

    /** @return list<array{deliveryId: string, eventType: string, outcome: string, receivedAt: string}> */
    public function recent(int $limit): array;
}
