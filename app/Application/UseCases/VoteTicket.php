<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Domain\PaymentRequest;
use App\Domain\StoryOption;

/** Lo que la pantalla o el celular necesitan para pagar un voto. */
final readonly class VoteTicket
{
    public function __construct(public PaymentRequest $request, public StoryOption $option) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'paymentRequestId' => $this->request->id,
            'channel' => $this->request->channel->value,
            'chapterId' => $this->request->chapterId,
            'option' => $this->option->toArray(),
            'amountCents' => $this->request->amount->cents,
            'amountLabel' => $this->request->amount->format(),
            'qrString' => $this->request->qrString,
            'codiQrId' => $this->request->codiQrId,
            'phone' => $this->request->phoneMasked,
            'paymentUrl' => $this->request->paymentUrl,
            'wish' => $this->request->wish,
            'numRef' => $this->request->numRef,
            'expiresAt' => $this->request->expiresAt->format(DATE_ATOM),
        ];
    }
}
