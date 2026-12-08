<?php

declare(strict_types=1);

namespace App\Infrastructure\Story;

use Anthropic\Beta\Messages\BetaTextBlock;
use Anthropic\Client;
use App\Application\Errors\StoryWritingFailed;
use App\Application\Ports\StoryBrief;
use App\Application\Ports\StoryWriter;
use App\Application\Ports\WrittenChapter;
use App\Domain\StoryOption;

/**
 * Narrador con Claude (SDK oficial de PHP). Salida estructurada con JSON Schema: el texto se lee
 * en voz alta y las opciones van directo a la votación. El público NUNCA escribe texto que llegue
 * al modelo: solo elige entre opciones que el propio modelo propuso (sin inyección de prompts).
 */
final readonly class ClaudeStoryWriter implements StoryWriter
{
    public const string SYSTEM = <<<'TXT'
Eres el narrador de «Telón», una función en vivo donde el público decide el rumbo de la historia pagando con CoDi desde su celular.
Escribe en español de México, para leerse en voz alta frente a una sala: frases claras, ritmo ágil, imágenes concretas.
Apto para todo público: sin violencia gráfica, sin contenido sexual, sin marcas ni personas reales.
Cada capítulo tiene entre 90 y 140 palabras y continúa de forma coherente con los anteriores y con la opción que eligió el público.
Si no es el capítulo final, termina en un momento de suspenso y propone exactamente 3 opciones: distintas entre sí, accionables, de máximo 60 caracteres, sin numerarlas.
Si es el capítulo final, cierra la historia de forma satisfactoria y devuelve la lista de opciones vacía.
El título tiene máximo 6 palabras.
TXT;

    public function __construct(
        private Client $client,
        private string $model,
        private string $effort = 'low',
    ) {}

    public function write(StoryBrief $brief): WrittenChapter
    {
        try {
            $message = $this->client->beta->messages->create(
                model: $this->model,
                maxTokens: 4000,
                system: self::SYSTEM,
                messages: [['role' => 'user', 'content' => self::prompt($brief)]],
                outputConfig: ['effort' => $this->effortLevel(), 'format' => ['type' => 'json_schema', 'schema' => self::schema()]],
                // Si el modelo declina por seguridad, el servidor reintenta con el modelo de respaldo.
                fallbacks: 'default',
                betas: ['server-side-fallback-2026-07-01'],
            );
        } catch (\Throwable $e) {
            throw new StoryWritingFailed('Claude no respondió: '.$e->getMessage(), previous: $e);
        }

        if ($message->stopReason === 'refusal') {
            throw new StoryWritingFailed('Claude declinó escribir este capítulo');
        }
        if ($message->stopReason === 'max_tokens') {
            throw new StoryWritingFailed('El capítulo se cortó por longitud');
        }
        $json = null;
        foreach ($message->content as $block) {
            if ($block instanceof BetaTextBlock) {
                $json = $block->text;
                break;
            }
        }

        return self::parse($json, $brief);
    }

    /** @return 'low'|'medium'|'high'|'xhigh'|'max' */
    private function effortLevel(): string
    {
        return match ($this->effort) {
            'medium' => 'medium',
            'high' => 'high',
            'xhigh' => 'xhigh',
            'max' => 'max',
            default => 'low',
        };
    }

    public static function prompt(StoryBrief $brief): string
    {
        $lines = [
            "Función: «{$brief->title}»",
            "Premisa: {$brief->premise}",
            "Capítulo a escribir: {$brief->number} de {$brief->totalChapters}".($brief->isFinal() ? ' (FINAL)' : ''),
        ];
        foreach ($brief->previous as $chapter) {
            $lines[] = "\n## Capítulo {$chapter['number']}: {$chapter['title']}\n{$chapter['text']}";
            if ($chapter['chosen'] !== null) {
                $lines[] = "→ El público eligió: «{$chapter['chosen']}»";
            }
        }
        $lines[] = $brief->previous === []
            ? "\nEscribe el capítulo 1: presenta a la protagonista y el conflicto."
            : "\nEscribe el capítulo {$brief->number} siguiendo la elección del público.";

        return implode("\n", $lines);
    }

    /** @return array<string, mixed> */
    public static function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'title' => ['type' => 'string', 'description' => 'Título corto del capítulo'],
                'text' => ['type' => 'string', 'description' => 'Texto del capítulo para leerse en voz alta'],
                'options' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => '3 opciones, o vacía si es el final'],
            ],
            'required' => ['title', 'text', 'options'],
            'additionalProperties' => false,
        ];
    }

    public static function parse(?string $json, StoryBrief $brief): WrittenChapter
    {
        $data = $json === null ? null : json_decode($json, true);
        if (! is_array($data) || ! is_string($data['title'] ?? null) || ! is_string($data['text'] ?? null) || ! is_array($data['options'] ?? null)) {
            throw new StoryWritingFailed('Claude devolvió un capítulo con formato inválido');
        }
        $options = array_values(array_filter(
            array_map(fn (mixed $o): string => is_string($o) ? trim($o) : '', $data['options']),
            fn (string $o): bool => $o !== '' && mb_strlen($o) <= StoryOption::MAX_LABEL,
        ));
        $options = array_slice(array_values(array_unique($options)), 0, count(StoryOption::KEYS));
        if ($brief->isFinal()) {
            $options = [];
        } elseif (count($options) < 2) {
            throw new StoryWritingFailed('Claude propuso menos de dos opciones válidas');
        }
        $title = trim($data['title']);
        $text = trim($data['text']);
        if ($title === '' || $text === '') {
            throw new StoryWritingFailed('Claude devolvió título o texto vacío');
        }

        return new WrittenChapter(mb_substr($title, 0, 120), $text, $options);
    }
}
