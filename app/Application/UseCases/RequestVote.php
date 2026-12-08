<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Application\Errors\NotFound;
use App\Application\Ports\ChapterRepository;
use App\Application\Ports\Clock;
use App\Application\Ports\CodiCharge;
use App\Application\Ports\IdGenerator;
use App\Application\Ports\PaymentGateway;
use App\Application\Ports\PaymentLinkCharge;
use App\Application\Ports\PaymentRequestRepository;
use App\Application\Ports\ShowRepository;
use App\Domain\DomainError;
use App\Domain\PaymentChannel;
use App\Domain\PaymentRequest;
use App\Domain\Phone;

/**
 * Emite el cobro CoDi para votar por una opción.
 * - QR: uno por opción, reutilizable por todo el público mientras esté vigente.
 * - Notificación: un cobro al celular de una persona.
 * El cobro lleva en metadata su id, capítulo y opción: el webhook regresa con ellos.
 */
final readonly class RequestVote
{
    /** CoDi limita el concepto a 40 caracteres. */
    public const int CONCEPT_MAX = 40;

    public function __construct(
        private ShowRepository $shows,
        private ChapterRepository $chapters,
        private PaymentRequestRepository $requests,
        private PaymentGateway $gateway,
        private IdGenerator $ids,
        private Clock $clock,
        private int $chargeTtlSeconds,
        /** URL pública de la app: la liga de pago regresa a la página de voto. */
        private string $publicUrl = 'http://localhost',
    ) {}

    public function execute(string $chapterId, string $optionKey, PaymentChannel $channel, ?string $phone = null): VoteTicket
    {
        $chapter = $this->chapters->find($chapterId) ?? throw NotFound::of('el capítulo', $chapterId);
        if (! $chapter->isVoting()) {
            throw new DomainError('La votación de este capítulo ya cerró');
        }
        $option = $chapter->option($optionKey);
        $show = $this->shows->find($chapter->showId) ?? throw NotFound::of('la función', $chapter->showId);
        $now = $this->clock->now();

        if ($channel === PaymentChannel::CodiQr) {
            $existing = $this->requests->findUsableQr($chapter->id, $option->key, $now);
            if ($existing !== null) {
                return new VoteTicket($existing, $option);
            }
        }
        $parsedPhone = $channel === PaymentChannel::CodiPush
            ? Phone::parse($phone ?? throw new DomainError('Falta el celular'))
            : null;

        $id = $this->ids->newId();
        $numRef = $this->ids->numericRef();
        $charge = new CodiCharge(
            amount: $show->votePrice,
            concept: self::concept($chapter->number, $option->key, $numRef),
            numRef: $numRef,
            expiresInSeconds: $this->chargeTtlSeconds,
            metadata: ['paymentRequestId' => $id, 'chapterId' => $chapter->id, 'optionKey' => $option->key],
        );

        $paymentLinkId = null;
        $paymentUrl = null;
        if ($channel === PaymentChannel::PaymentLink) {
            $voteUrl = rtrim($this->publicUrl, '/').'/v/'.rawurlencode($show->id);
            $link = $this->gateway->createPaymentLink(new PaymentLinkCharge(
                amount: $show->votePrice,
                clientReferenceId: $id,
                successUrl: $voteUrl.'?voto='.rawurlencode($id),
                backUrl: $voteUrl,
                metadata: $charge->metadata,
            ));
            $codiQrId = null;
            $qrString = null;
            $transactionId = null;
            $paymentLinkId = $link['paymentLinkId'];
            $paymentUrl = $link['url'];
        } elseif ($parsedPhone === null) {
            $qr = $this->gateway->createQr($charge);
            $codiQrId = $qr['codiQrId'];
            $qrString = $qr['qrString'];
            $transactionId = null;
        } else {
            $push = $this->gateway->sendPushNotification($charge, $parsedPhone->digits);
            $codiQrId = null;
            $qrString = null;
            $transactionId = $push['transactionId'];
        }

        $request = new PaymentRequest(
            $id, $show->id, $chapter->id, $option->key, $channel, $show->votePrice, $numRef,
            $codiQrId, $transactionId, $qrString, $parsedPhone?->masked(), false,
            $now->modify("+{$this->chargeTtlSeconds} seconds"), $now, $paymentLinkId, $paymentUrl,
        );
        $this->requests->save($request);

        return new VoteTicket($request, $option);
    }

    public static function concept(int $chapterNumber, string $optionKey, string $numRef): string
    {
        return mb_substr("Telon cap {$chapterNumber} voto ".strtoupper($optionKey)." #{$numRef}", 0, self::CONCEPT_MAX);
    }
}
