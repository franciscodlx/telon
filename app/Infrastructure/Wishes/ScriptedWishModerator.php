<?php

declare(strict_types=1);

namespace App\Infrastructure\Wishes;

use App\Application\Ports\WishModerator;
use App\Application\Ports\WishReview;
use App\Domain\Wish;

/**
 * Moderador sin red (respaldo y modo sin IA): rechaza palabras que no van frente a una sala familiar.
 * Es deliberadamente conservador; Muse entiende el contexto, esta lista no.
 */
final class ScriptedWishModerator implements WishModerator
{
    /** Raíces normalizadas (sin acentos, minúsculas), con espacio donde la raíz sola daría falsos positivos. */
    private const array BLOCKED = [
        ' mata ', ' matar', ' maten', ' matan', ' mato ', ' mataron', ' muere', ' muera', ' muerto', 'asesin', 'sangre', 'tortur', 'violac', ' viola ', 'suicid',
        ' arma ', ' armas ', 'pistola', 'balaz', 'bomba', 'droga', 'cocaina', ' mota ', 'borrach', 'sexo', 'sexual',
        'desnud', 'porno', ' puta', ' puto', 'pendej', 'verga', 'chinga', 'cabron', 'mierda', 'culer', ' joto',
        ' naco', ' odio ', 'nazi', 'racist', 'estupid', 'idiota', 'imbecil',
    ];

    public function review(Wish $wish, string $storyTitle, string $premise): WishReview
    {
        $plain = strtr(mb_strtolower($wish->text), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u']);
        $normalized = ' '.preg_replace('/[^\p{L}\p{N}]+/u', ' ', $plain).' ';
        foreach (self::BLOCKED as $root) {
            if (str_contains($normalized, $root)) {
                return new WishReview(false, 'pide algo que no va con una función para todo público. Prueba con otra idea.', 'guion');
            }
        }

        return new WishReview(true, '', 'guion');
    }
}
