<?php

declare(strict_types=1);

namespace App\Infrastructure\Illustration;

use App\Application\Errors\IllustrationFailed;
use App\Application\Ports\ChapterIllustrator;
use App\Application\Ports\Illustration;
use App\Application\Ports\IllustrationBrief;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\RequestException;

/**
 * Ilustra cada capítulo con Muse Image (`POST /images/generations`, `muse-image-1.0`), mismo contrato
 * que imagify-studio y muse-mcp-agent: 16:9, b64_json, razonamiento bajo (rápido) y un id de usuario
 * final seudónimo. El estilo es fijo para que todas las escenas parezcan de la misma obra.
 */
final readonly class MuseChapterIllustrator implements ChapterIllustrator
{
    public const string STYLE = 'Estilo: escenografía de papel recortado iluminada por candilejas, colores cálidos '
        .'(rojo telón, dorado, azul noche), siluetas expresivas, composición teatral. Sin texto, letras ni logotipos; '
        .'sin personas reales ni marcas; apto para todo público.';

    public function __construct(
        private Http $http,
        private string $apiKey,
        private string $baseUrl,
        private string $model,
        private float $timeoutSeconds = 60,
    ) {}

    public function illustrate(IllustrationBrief $brief): Illustration
    {
        if ($this->apiKey === '') {
            throw new IllustrationFailed('Falta MODEL_API_KEY para Muse Image');
        }
        try {
            $response = $this->http
                ->withToken($this->apiKey)
                ->acceptJson()
                ->timeout($this->timeoutSeconds)
                ->connectTimeout(5)
                ->retry(2, 1000, fn (\Throwable $e): bool => $e instanceof ConnectionException
                    || ($e instanceof RequestException && ($e->response->status() === 429 || $e->response->serverError())))
                ->post(rtrim($this->baseUrl, '/').'/images/generations', [
                    'model' => $this->model,
                    'prompt' => self::prompt($brief),
                    'n' => 1,
                    'size' => '1792x1024',
                    'response_format' => 'b64_json',
                    'output_format' => 'jpeg',
                    'reasoning_strength' => 'low',
                    'user' => 'telon-'.substr(hash('sha256', $brief->showTitle), 0, 12),
                ])
                ->throw();
        } catch (RequestException $e) {
            throw new IllustrationFailed("Muse Image respondió {$e->response->status()}", previous: $e);
        } catch (\Throwable $e) {
            throw new IllustrationFailed('Muse Image no respondió: '.$e->getMessage(), previous: $e);
        }

        $b64 = $response->json('data.0.b64_json');
        $bytes = is_string($b64) ? base64_decode($b64, true) : false;
        if ($bytes === false || $bytes === '') {
            throw new IllustrationFailed('Muse Image no devolvió ninguna imagen');
        }

        return new Illustration($bytes, 'image/jpeg');
    }

    /** Escena = título + las primeras frases del capítulo. Solo texto del narrador, nunca del público. */
    public static function prompt(IllustrationBrief $brief): string
    {
        $scene = mb_substr(trim((string) preg_replace('/\s+/', ' ', $brief->text)), 0, 420);
        $moment = $brief->isFinal ? 'Escena final, luminosa y de cierre.' : 'Momento de suspenso, antes de una decisión.';

        return "Ilustración horizontal para una función de teatro en vivo, «{$brief->showTitle}». "
            ."Capítulo {$brief->number}: «{$brief->title}». {$scene} {$moment} ".self::STYLE;
    }
}
