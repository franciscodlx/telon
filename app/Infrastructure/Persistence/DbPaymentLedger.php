<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Ports\Clock;
use App\Application\Ports\LedgerEntry;
use App\Application\Ports\PaymentLedger;
use App\Domain\Money;
use App\Domain\PaymentChannel;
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

    public function statsForShow(string $showId): array
    {
        $rows = $this->db->table('charges')->where('show_id', $showId)->get(['channel', 'late', 'paid_at', 'recorded_at']);
        $byChannel = [];
        $late = 0;
        $seconds = [];
        foreach ($rows as $row) {
            $channel = (string) $row->channel;
            $byChannel[$channel] = ($byChannel[$channel] ?? 0) + 1;
            $late += (int) (bool) $row->late;
            $seconds[] = max(0, (int) $row->recorded_at - (int) $row->paid_at);
        }

        return ['byChannel' => $byChannel, 'late' => $late, 'secondsToCount' => $seconds];
    }

    public function listForShow(string $showId): array
    {
        return array_values($this->db->table('charges')
            ->where('show_id', $showId)
            ->orderBy('recorded_at')->orderBy('transaction_id')
            ->get()
            ->map(fn (\stdClass $row): LedgerEntry => new LedgerEntry(
                transactionId: (string) $row->transaction_id,
                paymentRequestId: (string) $row->payment_request_id,
                showId: (string) $row->show_id,
                chapterId: (string) $row->chapter_id,
                optionKey: (string) $row->option_key,
                amount: Money::cents((int) $row->amount_cents),
                channel: PaymentChannel::from((string) $row->channel),
                late: (bool) $row->late,
                paidAt: Time::required($row->paid_at),
            ))->all());
    }
}
