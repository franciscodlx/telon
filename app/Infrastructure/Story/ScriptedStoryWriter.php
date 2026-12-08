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

    /** Pasajes intermedios: el respaldo debe sonar a función, no a mensaje de error (90–140 palabras). */
    private const array MIDDLES = [
        'Las cortinas de terciopelo se movieron sin que nadie las tocara, y un olor a palomitas tibias llenó el pasillo. '
        .'En la tercera fila, una niña señaló algo brillante que rodaba despacio hacia el escenario.',
        'Desde la cabina de luces llegó una melodía antigua, de esas que se tararean sin saber por qué. '
        .'Los reflectores giraron solos y dibujaron un camino dorado entre las butacas vacías.',
        'Un viento frío sopló desde los camerinos y apagó las velas del fondo, una por una. '
        .'Sobre las tablas quedó una huella pequeña, todavía húmeda, que apuntaba hacia la puerta lateral.',
        'El reloj del vestíbulo dio las doce aunque apenas eran las nueve. '
        .'Alguien dejó caer un abanico de papel, y al abrirse mostró un mapa del teatro con una cruz marcada en rojo.',
    ];

    public function write(StoryBrief $brief): WrittenChapter
    {
        $middle = self::MIDDLES[($brief->number - 1) % count(self::MIDDLES)];
        $title = self::TITLES[($brief->number - 1) % count(self::TITLES)];
        if ($brief->audienceWish !== null) {
            // El respaldo también cumple el encargo: alguien pagó por él.
            $middle = 'Entonces pasó justo lo que alguien de la sala había encargado: '
                .rtrim($brief->audienceWish, '.').'. Nadie en el teatro lo vio venir, y aun así parecía escrito desde el principio.';
        }
        $opening = $brief->number === 1
            ? "Todo comenzó así: {$brief->premise}"
            : "El público eligió «{$brief->chosenOption}», y la historia no se hizo esperar.";

        if ($brief->isFinal()) {
            return new WrittenChapter(
                $title,
                "{$opening} {$middle} Las piezas encajaron una por una, como si cada peso del público hubiera sido una pista. "
                .'Al final, la protagonista entendió que el camino lo habían trazado todos juntos. Y entonces, por fin, cayó el telón.',
                [],
            );
        }

        return new WrittenChapter(
            $title,
            "{$opening} {$middle} El escenario crujió, una luz parpadeó al fondo y alguien susurró desde las butacas. "
            .'Nada era lo que parecía, y la siguiente decisión cambiaría el rumbo de la noche. ¿Qué debería pasar ahora?',
            self::OPTIONS[($brief->number - 1) % count(self::OPTIONS)],
        );
    }
}
