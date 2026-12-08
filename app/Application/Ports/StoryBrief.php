<?php

declare(strict_types=1);

namespace App\Application\Ports;

/** Lo que necesita el escritor para el siguiente capítulo. Nada lo escribe el público: solo elige. */
final readonly class StoryBrief
{
    /** @param list<array{number: int, title: string, text: string, chosen: ?string}> $previous */
    public function __construct(
        public string $title,
        public string $premise,
        public int $number,
        public int $totalChapters,
        public array $previous,
        public ?string $chosenOption,
    ) {}

    public function isFinal(): bool
    {
        return $this->number >= $this->totalChapters;
    }
}
