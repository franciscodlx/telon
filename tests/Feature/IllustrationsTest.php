<?php

/*
| Ilustraciones de capítulo (Muse Image o cartel guionado): decoración que nunca frena la historia.
*/

use App\Application\Errors\IllustrationFailed;
use App\Application\Ports\ChapterIllustrator;
use App\Application\Ports\Illustration;
use App\Application\Ports\IllustrationBrief;
use App\Application\Ports\IllustrationQueue;
use App\Application\Ports\IllustrationStore;
use App\Application\UseCases\IllustrateChapter;
use App\Infrastructure\Illustration\MuseChapterIllustrator;
use App\Infrastructure\Illustration\ScriptedChapterIllustrator;
use App\Infrastructure\Queue\IllustrateChapterJob;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->dir = sys_get_temp_dir().'/telon-ilustraciones-'.bin2hex(random_bytes(4));
    config(['telon.illustrations.path' => $this->dir]);
});

afterEach(function () {
    array_map('unlink', glob($this->dir.'/*') ?: []);
    @rmdir($this->dir);
});

function museIllustrator(): MuseChapterIllustrator
{
    return new MuseChapterIllustrator(app(HttpFactory::class), 'mk-test', 'https://api.meta.ai/v1', 'muse-image-1.0', 5);
}

function illustrationBrief(): IllustrationBrief
{
    return new IllustrationBrief('La noche del faro', 'Una farera…', 2, 'El muelle', 'La farera bajó al muelle con la linterna.', false);
}

it('con el cartel guionado cada capítulo nuevo queda ilustrado y se avisa a las pantallas', function () {
    config(['telon.illustrations.driver' => 'scripted']);
    $show = createShow();
    $chapter = currentChapter($show['id']);

    expect($chapter['illustrated'])->toBeTrue()
        ->and($this->getJson("/api/shows/{$show['id']}/mural")->json('panels.0.illustrated'))->toBeTrue()
        ->and(collect($this->getJson("/api/shows/{$show['id']}/events")->json('events'))->pluck('type'))->toContain('ChapterIllustrated');

    $this->get("/media/chapters/{$chapter['id']}")->assertOk()
        ->assertHeader('Content-Type', 'image/svg+xml')
        ->assertHeader('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; sandbox")
        ->assertHeader('Cache-Control', 'immutable, max-age=86400, public');
});

it('sin ilustrador no hay imagen y la historia sigue igual', function () {
    $show = createShow();
    $chapter = currentChapter($show['id']);

    expect($chapter['illustrated'])->toBeFalse();
    $this->get("/media/chapters/{$chapter['id']}")->assertNotFound();
});

it('ilustra una sola vez aunque se pida de nuevo', function () {
    config(['telon.illustrations.driver' => 'scripted']);
    $show = createShow();

    expect(app(IllustrateChapter::class)->execute(currentChapter($show['id'])['id']))->toBe('already');
});

it('si el ilustrador falla, queda anotado y la función no se detiene', function () {
    config(['telon.illustrations.driver' => 'muse']);
    $this->app->bind(ChapterIllustrator::class, fn () => new class implements ChapterIllustrator
    {
        public function illustrate(IllustrationBrief $brief): never
        {
            throw new IllustrationFailed('Muse Image respondió 400');
        }
    });
    $show = createShow();

    expect(currentChapter($show['id'])['illustrated'])->toBeFalse()
        ->and($this->getJson('/api/operator/health', admin())->json('illustrator'))
        ->toMatchArray(['driver' => 'muse', 'ok' => false, 'message' => 'Muse Image respondió 400']);
});

it('Muse Image recibe la escena con el estilo fijo, 16:9 y respuesta en base64', function () {
    Http::fake(['api.meta.ai/*' => Http::response(['data' => [['b64_json' => base64_encode('JPEG-BYTES')]]])]);

    $image = museIllustrator()->illustrate(illustrationBrief());

    expect($image->bytes)->toBe('JPEG-BYTES')->and($image->mimeType)->toBe('image/jpeg');
    Http::assertSent(fn (Request $r) => $r->url() === 'https://api.meta.ai/v1/images/generations'
        && $r->hasHeader('Authorization', 'Bearer mk-test')
        && $r['model'] === 'muse-image-1.0'
        && $r['size'] === '1792x1024'
        && $r['response_format'] === 'b64_json'
        && $r['reasoning_strength'] === 'low'
        && str_contains($r['prompt'], 'Capítulo 2: «El muelle»')
        && str_contains($r['prompt'], 'Sin texto')
        && str_starts_with($r['user'], 'telon-'));
});

it('Muse Image falla de forma controlada', function (mixed $response, string $message) {
    Http::fake(['api.meta.ai/*' => $response]);

    expect(fn () => museIllustrator()->illustrate(illustrationBrief()))->toThrow(IllustrationFailed::class, $message);
})->with([
    'política de contenido' => [fn () => Http::response(['error' => ['code' => 'content_policy_violation']], 400), 'respondió 400'],
    'sin imagen' => [fn () => Http::response(['data' => []]), 'ninguna imagen'],
    'base64 roto' => [fn () => Http::response(['data' => [['b64_json' => '***']]]), 'ninguna imagen'],
]);

it('el cartel guionado escapa el título y es determinista', function () {
    $brief = new IllustrationBrief('F', 'p', 1, '<script>alert(1)</script>', 'x', false);
    $svg = (new ScriptedChapterIllustrator)->illustrate($brief)->bytes;

    expect($svg)->not->toContain('<script>')->toContain('&lt;script&gt;')
        ->and((new ScriptedChapterIllustrator)->illustrate($brief)->bytes)->toBe($svg);
});

it('el almacén no acepta rutas', function () {
    $store = app(IllustrationStore::class);

    expect($store->has('../../etc/passwd'))->toBeFalse()
        ->and($store->find('a/b'))->toBeNull();
    $this->get('/media/chapters/..%2F..%2Fetc')->assertNotFound();
});

it('si no se puede guardar la imagen, la función se crea igual (sin imagen)', function () {
    $blocker = tempnam(sys_get_temp_dir(), 'telon');
    config(['telon.illustrations.driver' => 'scripted', 'telon.illustrations.path' => $blocker.'/no-se-puede']);

    $show = createShow(); // antes: 500 por el error del disco

    expect(currentChapter($show['id'])['illustrated'])->toBeFalse()
        ->and($this->getJson('/api/operator/health', admin())->json('illustrator.message'))->toBe('No se pudo crear la carpeta de ilustraciones');
    unlink($blocker);
});

it('dos procesos que crean la carpeta a la vez no fallan', function () {
    $store = app(IllustrationStore::class);
    mkdir($this->dir, 0775, true); // «el otro proceso» ganó la carrera justo antes

    $store->save('01ABC', new Illustration('<svg/>', 'image/svg+xml'));

    expect($store->has('01ABC'))->toBeTrue()->and(glob($this->dir.'/*.tmp'))->toBe([]);
});

it('las ilustraciones van a su propia cola para no retrasar los capítulos', function () {
    Queue::fake();
    config(['telon.illustrations.driver' => 'muse']);

    createShow(); // el capítulo 1 se escribe en la cola síncrona… pero aquí la cola es falsa
    app(IllustrationQueue::class)->enqueue('01ABC');

    Queue::assertPushedOn('illustrations', IllustrateChapterJob::class);
});
