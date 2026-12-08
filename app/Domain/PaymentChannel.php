<?php

declare(strict_types=1);

namespace App\Domain;

enum PaymentChannel: string
{
    /** QR de CoDi en la pantalla grande: muchas personas pueden pagar el mismo QR. */
    case CodiQr = 'CODI_QR';
    /** Notificación de cobro al celular: un cobro por persona. */
    case CodiPush = 'CODI_PUSH';
}
