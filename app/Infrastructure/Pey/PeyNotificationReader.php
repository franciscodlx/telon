<?php

declare(strict_types=1);

namespace App\Infrastructure\Pey;

use App\Application\Errors\MalformedNotification;
use App\Application\Ports\Clock;
use App\Application\Ports\NotificationReader;
use App\Application\Ports\VerifiedNotification;
use App\Domain\Money;
use App\Domain\PaymentChannel;

/** Contrato de los eventos de pago CoDi (docs.pey.mx/docs/webhooks/codi/qr y /pn). */
final readonly class PeyNotificationReader implements NotificationReader
{
    private const array PAYMENT_TYPES = [
        'codi.qr.payment_received' => PaymentChannel::CodiQr,
        'codi.pn.payment_received' => PaymentChannel::CodiPush,
    ];

    public function __construct(private StandardWebhooks $signer, private Clock $clock) {}

    public function read(string $rawBody, array $headers): VerifiedNotification
    {
        $deliveryId = $this->signer->verify($rawBody, $headers, $this->clock->now());

        try {
            $json = json_decode($rawBody, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new MalformedNotification('el cuerpo no es JSON');
        }
        if (! is_array($json) || ! is_string($json['type'] ?? null)) {
            throw new MalformedNotification('falta el campo type');
        }
        $type = $json['type'];
        $channel = self::PAYMENT_TYPES[$type] ?? null;
        if ($channel === null) {
            return VerifiedNotification::other($deliveryId, $type);
        }

        $transactionId = $json['transactionId'] ?? null;
        $amount = $json['amount'] ?? null;
        $datePaid = $json['datePaid'] ?? null;
        if (! is_string($transactionId) || $transactionId === '') {
            throw new MalformedNotification('transactionId requerido');
        }
        if (! is_int($amount) && ! is_float($amount) || $amount <= 0) {
            throw new MalformedNotification('amount debe ser un número positivo');
        }
        if (! is_int($datePaid) || $datePaid <= 0) {
            throw new MalformedNotification('datePaid debe ser un entero positivo');
        }
        $codiQrId = $json['codiQrId'] ?? null;
        $metadata = $json['metadata']['externalMetadata'] ?? [];

        return VerifiedNotification::payment(
            deliveryId: $deliveryId,
            eventType: $type,
            channel: $channel,
            transactionId: $transactionId,
            codiQrId: is_string($codiQrId) ? $codiQrId : null,
            amount: Money::fromPesos($amount),
            paidAt: (new \DateTimeImmutable)->setTimestamp($datePaid),
            externalMetadata: self::stringify(is_array($metadata) ? $metadata : []),
        );
    }

    /**
     * @param  array<mixed>  $record
     * @return array<string, string>
     */
    public static function stringify(array $record): array
    {
        $out = [];
        foreach ($record as $key => $value) {
            if ($value === null) {
                continue;
            }
            $out[(string) $key] = is_string($value) ? $value : (string) json_encode($value);
        }

        return $out;
    }
}
