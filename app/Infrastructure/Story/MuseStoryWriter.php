<?php

declare(strict_types=1);

namespace App\Infrastructure\Story;

use App\Application\Errors\StoryWritingFailed;
use App\Application\Ports\StoryBrief;
use App\Application\Ports\StoryWriter;
use App\Application\Ports\WrittenChapter;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\RequestException;

/**
 * Narrador con Meta Muse (Meta Model API, `POST /chat/completions` compatible con OpenAI,
 * `muse-spark-1.3`). Mismo contrato que usan muse-mcp-agent y las apps de `muse/`:
 * Bearer MODEL_API_KEY, `reasoning_effort`, `max_completion_tokens` (el razonamiento cuenta como
 * salida: hay margen) y `response_format` json_schema estricto. Un reintento solo ante 429/5xx/red.
 */
final readonly class MuseStoryWriter implements StoryWriter
{
    public function __construct(
        private Http $http,
        private string $apiKey,
        private string $baseUrl,
        private string $model,
        private string $reasoningEffort = 'low',
        private float $timeoutSeconds = 25,
    ) {}

    public function write(StoryBrief $brief): WrittenChapter
    {
        if ($this->apiKey === '') {
            throw new StoryWritingFailed('Falta MODEL_API_KEY para Muse');
        }
        try {
            $response = $this->http
                ->withToken($this->apiKey)
                ->acceptJson()
                ->timeout($this->timeoutSeconds)
                ->connectTimeout(5)
                ->retry(2, 500, fn (\Throwable $e): bool => $e instanceof ConnectionException
                    || ($e instanceof RequestException && ($e->response->status() === 429 || $e->response->serverError())))
                ->post(rtrim($this->baseUrl, '/').'/chat/completions', [
                    'model' => $this->model,
                    'reasoning_effort' => in_array($this->reasoningEffort, ['low', 'medium', 'high'], true) ? $this->reasoningEffort : 'low',
                    'max_completion_tokens' => 6000,
                    'response_format' => [
                        'type' => 'json_schema',
                        'json_schema' => ['name' => 'capitulo', 'strict' => true, 'schema' => StoryPrompt::schema()],
                    ],
                    'messages' => [
                        ['role' => 'developer', 'content' => StoryPrompt::SYSTEM],
                        ['role' => 'user', 'content' => StoryPrompt::prompt($brief)],
                    ],
                ])
                ->throw();
        } catch (RequestException $e) {
            throw new StoryWritingFailed("Muse respondió {$e->response->status()}", previous: $e);
        } catch (\Throwable $e) {
            throw new StoryWritingFailed('Muse no respondió: '.$e->getMessage(), previous: $e);
        }

        $choice = $response->json('choices.0');
        if (! is_array($choice) || ! is_array($choice['message'] ?? null)) {
            throw new StoryWritingFailed('Muse no devolvió ninguna respuesta');
        }
        if (is_string($choice['message']['refusal'] ?? null) && $choice['message']['refusal'] !== '') {
            throw new StoryWritingFailed('Muse declinó escribir este capítulo');
        }
        if (($choice['finish_reason'] ?? null) === 'length') {
            throw new StoryWritingFailed('El capítulo se cortó por longitud');
        }
        $content = $choice['message']['content'] ?? null;

        return StoryPrompt::parse(is_string($content) ? $content : null, $brief);
    }
}
