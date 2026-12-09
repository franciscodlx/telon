<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\UseCases\GetLinkPreview;
use App\Providers\TelonServiceProvider;
use Illuminate\Contracts\View\View;

/**
 * Sirve la aplicación web (React) con la configuración que necesita al arrancar:
 * qué pantalla es, si hay simulador y a dónde conectarse para los eventos en vivo.
 */
final class PageController
{
    public function __construct(private readonly GetLinkPreview $previews) {}

    public function home(): View
    {
        return $this->page('home');
    }

    public function operator(): View
    {
        return $this->page('operator');
    }

    public function stage(string $showId): View
    {
        return $this->page('stage', $showId);
    }

    public function vote(string $showId): View
    {
        return $this->page('vote', $showId);
    }

    public function mural(string $showId): View
    {
        return $this->page('mural', $showId);
    }

    private function page(string $page, ?string $showId = null): View
    {
        $preview = $showId === null ? null : $this->previews->execute($showId, $page);

        return view('telon', ['preview' => $preview === null ? null : [
            'title' => $preview['title'],
            'description' => $preview['description'],
            // Absolutas desde APP_URL: los rastreadores de redes no siguen rutas relativas.
            'url' => self::absolute('/'.request()->path()),
            'image' => $preview['imagePath'] === null ? null : self::absolute($preview['imagePath']),
        ], 'boot' => [
            'page' => $page,
            'showId' => $showId,
            'simulator' => ! TelonServiceProvider::isLive(),
            'writer' => in_array(config('telon.story.writer'), ['muse', 'claude'], true) ? config('telon.story.writer') : 'scripted',
            'realtime' => self::realtime(),
        ]]);
    }

    private static function absolute(string $path): string
    {
        return rtrim((string) config('app.url'), '/').$path;
    }

    /** @return array{key: string, host: string, port: int, scheme: string}|null */
    private static function realtime(): ?array
    {
        $key = config('telon.realtime.key');
        if (config('broadcasting.default') !== 'reverb' || ! is_string($key) || $key === '') {
            return null;
        }

        return [
            'key' => $key,
            'host' => (string) config('telon.realtime.host'),
            'port' => (int) config('telon.realtime.port'),
            'scheme' => (string) config('telon.realtime.scheme'),
        ];
    }
}
