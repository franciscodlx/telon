<?php

declare(strict_types=1);

namespace App\Infrastructure\Story;

use Anthropic\Beta\Messages\BetaTextBlock;
use Anthropic\Client;
use App\Application\Errors\StoryWritingFailed;
use App\Application\Ports\StoryBrief;
use App\Application\Ports\StoryWriter;
use App\Application\Ports\WrittenChapter;

/**
 * Narrador con Claude (SDK oficial de PHP), alternativa a Muse. Salida estructurada con el mismo
 * JSON Schema (StoryPrompt): el texto se lee en voz alta y las opciones van directo a la votación.
 */
final readonly class ClaudeStoryWriter implements StoryWriter
{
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
                system: StoryPrompt::SYSTEM,
                messages: [['role' => 'user', 'content' => StoryPrompt::prompt($brief)]],
                outputConfig: ['effort' => $this->effortLevel(), 'format' => ['type' => 'json_schema', 'schema' => StoryPrompt::schema()]],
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

        return StoryPrompt::parse($json, $brief);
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
}
