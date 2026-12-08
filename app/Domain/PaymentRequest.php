<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Un cobro CoDi emitido para votar por una opción.
 * Un QR lo pueden pagar muchas personas (queda abierto hasta expirar);
 * una notificación al celular se paga una sola vez.
 */
final readonly class PaymentRequest
{
    public function __construct(
        public string $id,
        public string $showId,
        public string $chapterId,
        public string $optionKey,
        public PaymentChannel $channel,
        public Money $amount,
        public string $numRef,
        public ?string $codiQrId,
        public ?string $providerTransactionId,
        public ?string $qrString,
        public ?string $phoneMasked,
        public bool $paid,
        public \DateTimeImmutable $expiresAt,
        public \DateTimeImmutable $createdAt,
    ) {}

    public function isUsableAt(\DateTimeImmutable $now): bool
    {
        return $now < $this->expiresAt && ! ($this->channel === PaymentChannel::CodiPush && $this->paid);
    }

    public function markPaid(): self
    {
        return new self(
            $this->id, $this->showId, $this->chapterId, $this->optionKey, $this->channel, $this->amount,
            $this->numRef, $this->codiQrId, $this->providerTransactionId, $this->qrString, $this->phoneMasked,
            true, $this->expiresAt, $this->createdAt,
        );
    }
}
