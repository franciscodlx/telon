<?php

declare(strict_types=1);

namespace App\Application\Ports;

final readonly class WrittenChapter
{
    /** @param list<string> $options Vacía en el capítulo final. */
    public function __construct(
        public string $title,
        public string $text,
        public array $options,
        /** Si el escritor principal falló y escribió el de respaldo, el motivo. */
        public ?string $fallbackReason = null,
    ) {}
}
