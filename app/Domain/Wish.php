<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Encargo del público (caso 15): una idea corta que alguien paga para que la historia la cumpla
 * si su opción gana. Aquí solo van las reglas que no necesitan IA: largo y datos personales.
 * El tono (apto para todo público) lo revisa el moderador antes de cobrar.
 */
final readonly class Wish
{
    public const int MIN_CHARS = 3;

    public const int MAX_CHARS = 80;

    private function __construct(public string $text) {}

    public static function parse(string $raw): self
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $raw));
        $length = mb_strlen($text);
        if ($length < self::MIN_CHARS || $length > self::MAX_CHARS) {
            throw new DomainError('El encargo debe tener entre '.self::MIN_CHARS.' y '.self::MAX_CHARS.' caracteres');
        }
        // Se lee en voz alta frente a la sala: nada de ligas, correos, @usuarios ni teléfonos.
        if (preg_match('~(https?://|www\.|\.(com|mx|net|org)\b|@|\d[\d\s-]{6,}\d)~iu', $text) === 1) {
            throw new DomainError('El encargo no puede llevar ligas, correos, usuarios ni teléfonos');
        }

        return new self($text);
    }
}
