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

    /** El primer encargo pagado para la opción que ganó: es el que cumple el siguiente capítulo. */
    public function firstPaidWish(string $chapterId, string $optionKey): ?string;

    public function countPaidWishes(string $showId): int;

    /** @return list<array{optionKey: string, wish: string}> Encargos en juego de un capítulo, en orden de pago. */
    public function listPaidWishes(string $chapterId): array;

    /**
     * Cobros que vale la pena conciliar: QR que expiraron después de $since (pueden tener pagos
     * sin aviso) y notificaciones aún sin pagar.
     *
     * @return list<PaymentRequest>
     */
    public function listReconcilable(\DateTimeImmutable $since): array;
}
