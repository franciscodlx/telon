<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Application\Ports\ChapterRepository;
use App\Application\Ports\Clock;
use App\Application\Ports\LedgerEntry;
use App\Application\Ports\PaymentLedger;
use App\Application\Ports\PaymentRequestRepository;
use App\Domain\Events\WishPaid;
use App\Domain\PaymentRequest;

/**
 * Aplica un pago YA confirmado a su voto. Es el único camino: lo usan el webhook y la
 * conciliación, así que «un cargo cuenta una sola vez» (ADR 0002) vale para los dos.
 * Debe llamarse dentro de una UnitOfWork; quien llama publica los eventos tras el commit.
 */
final readonly class PaymentApplier
{
    public function __construct(
        private ChapterRepository $chapters,
        private PaymentRequestRepository $requests,
        private PaymentLedger $ledger,
        private Clock $clock,
    ) {}

    public function apply(PaymentRequest $request, ConfirmedPayment $payment): ApplyResult
    {
        $chapter = $this->chapters->find($request->chapterId);
        if ($chapter === null) {
            return new ApplyResult('unmatched');
        }

        $fresh = $this->ledger->recordOnce(new LedgerEntry(
            transactionId: $payment->transactionId,
            paymentRequestId: $request->id,
            showId: $request->showId,
            chapterId: $chapter->id,
            optionKey: $request->optionKey,
            amount: $payment->amount,
            channel: $payment->channel,
            late: ! $chapter->isVoting(),
            paidAt: $payment->paidAt,
        ));
        if (! $fresh) {
            return new ApplyResult('duplicate');
        }

        $now = $this->clock->now();
        $wasVoting = $chapter->isVoting();
        $events = $chapter->recordVote($request->optionKey, $payment->amount, $now);
        if ($request->wish !== null && $wasVoting) {
            // Antes de un posible cierre por meta: la pantalla muestra el encargo y luego quién ganó.
            array_splice($events, 1, 0, [new WishPaid($request->showId, $chapter->id, $request->optionKey, $request->wish, $now)]);
        }
        $this->chapters->save($chapter);
        if ($request->channel->isPersonal() && ! $request->paid) {
            $this->requests->save($request->markPaid());
        }

        return new ApplyResult('applied', $events);
    }
}
