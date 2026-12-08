<?php

declare(strict_types=1);

namespace App\Application\Ports;

/** Lo que el ilustrador necesita: el capítulo y la función (nada que haya escrito el público). */
final readonly class IllustrationBrief
{
    public function __construct(
        public string $showTitle,
        public string $premise,
        public int $number,
        public string $title,
        public string $text,
        public bool $isFinal,
    ) {}
}
