<?php

declare(strict_types=1);

namespace App\Infrastructure\Story;

use App\Application\Ports\StoryBrief;
use App\Application\Ports\StoryWriter;
use App\Application\Ports\WrittenChapter;

/**
 * Escritor sin red y determinista. Sirve para pruebas, ensayos y como respaldo cuando la IA
 * no responde a tiempo: la función nunca se queda en silencio (ADR 0005).
 */
final class ScriptedStoryWriter implements StoryWriter
{
    private const array TITLES = [
        'Se levanta el telón', 'Una puerta entreabierta', 'El eco en el pasillo', 'La carta sin remitente',
        'Bajo la lluvia de luces', 'El mapa equivocado', 'La voz del público', 'Un trato a medianoche',
        'El último boleto', 'Donde nadie miraba', 'La cuerda floja', 'El aplauso final',
    ];

    /** @var list<list<string>> */
    private const array OPTIONS = [
        ['Seguir la luz del faro', 'Abrir la caja que zumba', 'Preguntarle al gato del teatro'],
        ['Cruzar el puente de cuerdas', 'Esconderse tras el telón', 'Llamar a la tramoyista'],
        ['Confiar en el extraño del sombrero', 'Leer la carta en voz alta', 'Correr hacia la salida de emergencia'],
        ['Subir a la azotea', 'Bajar al sótano de utilería', 'Quedarse quieta y escuchar'],
        ['Cambiar el final del guion', 'Pedir ayuda al público', 'Apagar todas las luces'],
    ];

    public function write(StoryBrief $brief): WrittenChapter
    {
        $title = self::TITLES[($brief->number - 1) % count(self::TITLES)];
        $opening = $brief->number === 1
            ? "Todo comenzó así: {$brief->premise}"
            : "El público eligió «{$brief->chosenOption}», y la historia no se hizo esperar.";

        if ($brief->isFinal()) {
            return new WrittenChapter(
                $title,
                "{$opening} Las piezas encajaron una por una, como si cada peso del público hubiera sido una pista. "
                .'Al final, la protagonista entendió que el camino lo habían trazado todos juntos. Y entonces, por fin, cayó el telón.',
                [],
            );
        }

        return new WrittenChapter(
            $title,
            "{$opening} El escenario crujió, una luz parpadeó al fondo y alguien susurró desde las butacas. "
            .'Nada era lo que parecía, y la siguiente decisión cambiaría el rumbo de la noche. ¿Qué debería pasar ahora?',
            self::OPTIONS[($brief->number - 1) % count(self::OPTIONS)],
        );
    }
}
