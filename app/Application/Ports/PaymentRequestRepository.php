<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\PaymentRequest;

interface PaymentRequestRepository
{
    public function save(PaymentRequest $request): void;

    public function find(string $id): ?PaymentRequest;

    /** QR vigente de una opción, para reusarlo en la pantalla en vez de emitir otro. */
    public function findUsableQr(string $chapterId, string $optionKey, \DateTimeImmutable $now): ?PaymentRequest;

    public function findByCodiQrId(string $codiQrId): ?PaymentRequest;

    public function findByProviderTransactionId(string $transactionId): ?PaymentRequest;

    /**
     * Cobros que vale la pena conciliar: QR que expiraron después de $since (pueden tener pagos
     * sin aviso) y notificaciones aún sin pagar.
     *
     * @return list<PaymentRequest>
     */
    public function listReconcilable(\DateTimeImmutable $since): array;
}
