<?php

use App\Application\Ports\Illustration;
use App\Application\Ports\IllustrationStore;

/** Iteración 11 (ADR 0020): la liga compartida se ve bien en WhatsApp y redes. */
function fakeIllustrations(array $byChapter): void
{
    app()->instance(IllustrationStore::class, new class($byChapter) implements IllustrationStore
    {
        public function __construct(private array $byChapter) {}

        public function save(string $chapterId, Illustration $illustration): void {}

        public function has(string $chapterId): bool
        {
            return isset($this->byChapter[$chapterId]);
        }

        public function find(string $chapterId): ?Illustration
        {
            return $this->byChapter[$chapterId] ?? null;
        }
    });
}

it('la página de voto trae título, premisa e ilustración para la vista previa', function () {
    config(['app.url' => 'https://telon.example']);
    $show = createShow(['title' => 'La noche del faro']);
    fakeIllustrations([$show['chapters'][0]['id'] => new Illustration('jpg', 'image/jpeg')]);

    $html = $this->get("/v/{$show['id']}")->assertOk()->getContent();

    expect($html)
        ->toContain('<title>La noche del faro · Telón</title>')
        ->toContain('<meta property="og:title" content="La noche del faro · Telón">')
        ->toContain('Vota cómo sigue la historia: cada pago es un voto.')
        ->toContain('<meta property="og:image" content="https://telon.example/media/chapters/'.$show['chapters'][0]['id'].'">')
        ->toContain('<meta name="twitter:card" content="summary_large_image">');
});

it('sin ilustración (o solo el cartel SVG) no promete imagen', function () {
    $show = createShow();
    fakeIllustrations([$show['chapters'][0]['id'] => new Illustration('<svg/>', 'image/svg+xml')]);

    $html = $this->get("/f/{$show['id']}")->getContent();

    expect($html)->not->toContain('og:image')->toContain('<meta name="twitter:card" content="summary">');
});

it('escapa lo que escribió el operador', function () {
    $show = createShow(['title' => 'Faro "raro" <b>']);

    expect($this->get("/m/{$show['id']}")->getContent())
        ->toContain('content="Faro &quot;raro&quot; &lt;b&gt; · Telón"')
        ->not->toContain('<b> · Telón');
});

it('una función que no existe se sirve sin vista previa (la app muestra el error)', function () {
    expect($this->get('/v/noexiste')->assertOk()->getContent())->toContain('<title>Telón</title>')->not->toContain('og:title');
});
