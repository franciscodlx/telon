<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Application\Errors\NotFound;
use App\Application\Ports\PaymentRequestRepository;

/**
 * Lo que el celular necesita para decir «tu voto contó». Una notificación se paga una vez y
 * queda marcada; un QR lo comparte el público, así que su estado es solo «abierto o vencido».
 */
final readonly class GetVoteStatus
{
    public function __construct(private PaymentRequestRepository $requests) {}

    /** @return array<string, mixed> */
    public function execute(string $paymentRequestId, \DateTimeImmutable $now): array
    {
        $request = $this->requests->find($paymentRequestId) ?? throw NotFound::of('el voto', $paymentRequestId);

        return [
            'paymentRequestId' => $request->id,
            'channel' => $request->channel->value,
            'chapterId' => $request->chapterId,
            'optionKey' => $request->optionKey,
            'paid' => $request->channel->isPersonal() && $request->paid,
            'amountLabel' => $request->amount->format(),
            'wish' => $request->wish,
            'expired' => $now >= $request->expiresAt,
            'expiresAt' => $request->expiresAt->format(DATE_ATOM),
        ];
    }
}
