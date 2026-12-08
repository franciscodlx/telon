<?php

declare(strict_types=1);

namespace App\Application\Ports;

final readonly class WishReview
{
    public function __construct(
        public bool $approved,
        /** Para la persona, en una frase amable (no se muestra cuando se aprueba). */
        public string $reason,
        /** Quién decidió: muse, guion, o «guion (Muse falló: …)». */
        public string $reviewer,
    ) {}
}
