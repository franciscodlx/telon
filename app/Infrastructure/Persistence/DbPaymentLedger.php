<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Ports\Clock;
use App\Application\Ports\LedgerEntry;
use App\Application\Ports\PaymentLedger;
use App\Domain\Money;
use Illuminate\Database\ConnectionInterface;

final readonly class DbPaymentLedger implements PaymentLedger
{
    public function __construct(private ConnectionInterface $db, private Clock $clock) {}

    public function recordOnce(LedgerEntry $entry): bool
    {
        // INSERT OR IGNORE sobre la llave primaria: la base decide, no una lectura previa.
        $inserted = $this->db->table('charges')->insertOrIgnore([
            'transaction_id' => $entry->transactionId,
            'payment_request_id' => $entry->paymentRequestId,
            'show_id' => $entry->showId,
            'chapter_id' => $entry->chapterId,
            'option_key' => $entry->optionKey,
            'amount_cents' => $entry->amount->cents,
            'channel' => $entry->channel->value,
            'late' => $entry->late,
            'paid_at' => Time::toDb($entry->paidAt),
            'recorded_at' => Time::toDb($this->clock->now()),
        ]);

        return $inserted === 1;
    }

    public function totalForShow(string $showId): Money
    {
        return Money::cents((int) $this->db->table('charges')->where('show_id', $showId)->sum('amount_cents'));
    }

    public function countForShow(string $showId): int
    {
        return $this->db->table('charges')->where('show_id', $showId)->count();
    }
}
