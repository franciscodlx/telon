<?php

declare(strict_types=1);

namespace App\Application\Ports;

interface PaymentGateway
{
    /** @return array{codiQrId: string, qrString: string} */
    public function createQr(CodiCharge $charge): array;

    /** @return array{transactionId: string, codiId: string} */
    public function sendPushNotification(CodiCharge $charge, string $phone): array;

    public function getTransaction(string $transactionId): ?ConfirmedTransaction;

    /** @return list<ConfirmedTransaction> Pagos más recientes de un QR. */
    public function listQrTransactions(string $codiQrId): array;
}
