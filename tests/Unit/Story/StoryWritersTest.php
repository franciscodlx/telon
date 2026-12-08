<?php

use Anthropic\Client;
use App\Application\Errors\StoryWritingFailed;
use App\Application\Ports\StoryBrief;
use App\Application\Ports\StoryWriter;
use App\Application\Ports\WrittenChapter;
use App\Infrastructure\Story\ClaudeStoryWriter;
use App\Infrastructure\Story\FallbackStoryWriter;
use App\Infrastructure\Story\ScriptedStoryWriter;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Psr\Log\NullLogger;

function brief(int $number = 2, int $total = 3): StoryBrief
{
    return new StoryBrief('La noche del faro', 'Una farera descubre barcos fantasma.', $number, $total, [
        ['number' => 1, 'title' => 'Inicio', 'text' => 'La farera vio una luz.', 'chosen' => 'Ir al muelle'],
    ], 'Ir al muelle');
}

/**
 * Cliente de Claude con transporte simulado (sin red). Guarda las peticiones enviadas.
 *
 * @param  list<Response>  $responses
 * @param  array<int, mixed>  $history
 */
function claudeWith(array $responses, array &$history = []): ClaudeStoryWriter
{
    $stack = HandlerStack::create(new MockHandler($responses));
    $stack->push(Middleware::history($history));
    $client = new Client(apiKey: 'sk-test', requestOptions: [
        'transporter' => new GuzzleClient(['handler' => $stack]),
        'maxRetries' => 0,
    ]);

    return new ClaudeStoryWriter($client, 'claude-opus-5-5', 'low');
}

function claudeReply(array|string $chapter, string $stopReason = 'end_turn'): Response
{
    return new Response(200, ['Content-Type' => 'application/json'], json_encode([
        'id' => 'msg_01', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5',
        'content' => [['type' => 'text', 'text' => is_string($chapter) ? $chapter : json_encode($chapter)]],
        'stop_reason' => $stopReason, 'stop_sequence' => null,
        'usage' => ['input_tokens' => 10, 'output_tokens' => 10],
    ]));
}

it('el guion escribe capítulos con opciones y un final sin opciones', function () {
    $writer = new ScriptedStoryWriter;
    $middle = $writer->write(brief(2, 3));
    $final = $writer->write(brief(3, 3));

    expect($middle->options)->toHaveCount(3)
        ->and($middle->text)->toContain('Ir al muelle')
        ->and($final->options)->toBe([])
        ->and($final->text)->toContain('telón');
});

it('Claude escribe con salida estructurada, esfuerzo bajo y fallback de servidor', function () {
    $history = [];
    $writer = claudeWith([claudeReply(['title' => 'El muelle', 'text' => 'Llegó al muelle.', 'options' => ['Subir al barco', 'Gritar', 'Volver']])], $history);

    $chapter = $writer->write(brief());
    $sent = json_decode((string) $history[0]['request']->getBody(), true);

    expect($chapter->title)->toBe('El muelle')
        ->and($chapter->options)->toBe(['Subir al barco', 'Gritar', 'Volver'])
        ->and($sent['model'])->toBe('claude-opus-5-5')
        ->and($sent['output_config']['effort'])->toBe('low')
        ->and($sent['output_config']['format']['type'])->toBe('json_schema')
        ->and($sent['fallbacks'])->toBe('default')
        ->and($history[0]['request']->getHeaderLine('anthropic-beta'))->toContain('server-side-fallback-2026-07-01')
        ->and($sent['messages'][0]['content'])->toContain('El público eligió: «Ir al muelle»');
});

it('en el final descarta opciones aunque Claude las proponga', function () {
    $chapter = claudeWith([claudeReply(['title' => 'Fin', 'text' => 'Cayó el telón.', 'options' => ['Otra']])])->write(brief(3, 3));

    expect($chapter->options)->toBe([]);
});

it('falla de forma controlada ante respuestas inútiles', function (Response $response, string $message) {
    expect(fn () => claudeWith([$response])->write(brief()))->toThrow(StoryWritingFailed::class, $message);
})->with([
    'rechazo' => [fn () => claudeReply('{}', 'refusal'), 'declinó'],
    'cortado' => [fn () => claudeReply('{"title":', 'max_tokens'), 'longitud'],
    'JSON inválido' => [fn () => claudeReply('no es json'), 'formato'],
    'pocas opciones' => [fn () => claudeReply(['title' => 'T', 'text' => 'x', 'options' => ['solo una']]), 'menos de dos'],
    'error del API' => [fn () => new Response(500, ['Content-Type' => 'application/json'], '{"type":"error","error":{"type":"api_error","message":"boom"}}'), 'no respondió'],
]);

it('el respaldo toma la palabra si el principal falla, sin filtrar el detalle', function () {
    $failing = new class implements StoryWriter
    {
        public function write(StoryBrief $brief): WrittenChapter
        {
            throw new StoryWritingFailed('API key inválida sk-xxx');
        }
    };
    $chapter = (new FallbackStoryWriter($failing, new ScriptedStoryWriter, new NullLogger))->write(brief());

    expect($chapter->options)->toHaveCount(3)
        ->and($chapter->fallbackReason)->toBe('primary_failed');
});

it('si el principal funciona no usa el respaldo', function () {
    $chapter = (new FallbackStoryWriter(new ScriptedStoryWriter, claudeWith([]), new NullLogger))->write(brief());

    expect($chapter->fallbackReason)->toBeNull();
});
