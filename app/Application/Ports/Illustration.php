<?php

declare(strict_types=1);

namespace App\Application\Ports;

final readonly class Illustration
{
    public const array MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/svg+xml'];

    public function __construct(public string $bytes, public string $mimeType)
    {
        if (! in_array($mimeType, self::MIME_TYPES, true)) {
            throw new \InvalidArgumentException("Tipo de imagen no permitido: {$mimeType}");
        }
    }
}
