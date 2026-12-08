<?php

declare(strict_types=1);

namespace App\Application\Errors;

/** Pey no respondió o rechazó la operación. */
final class PaymentProviderError extends \RuntimeException
{
    public function __construct(string $message, public readonly ?int $status = null, public readonly ?string $type = null)
    {
        parent::__construct($message);
    }
}
