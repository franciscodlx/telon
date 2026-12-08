<?php

declare(strict_types=1);

namespace App\Infrastructure\Illustration;

use App\Application\Ports\Illustration;
use App\Application\Ports\IllustrationStore;

/** Imágenes en disco (en producción, el volumen del contenedor). El id se valida: nada de rutas. */
final readonly class FileIllustrationStore implements IllustrationStore
{
    private const array EXT = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/svg+xml' => 'svg'];

    public function __construct(private string $directory) {}

    public function save(string $chapterId, Illustration $illustration): void
    {
        if (! is_dir($this->directory)) {
            mkdir($this->directory, 0775, true);
        }
        $path = $this->path($chapterId, self::EXT[$illustration->mimeType]);
        // Escritura atómica: nunca se sirve una imagen a medias.
        file_put_contents("{$path}.tmp", $illustration->bytes);
        rename("{$path}.tmp", $path);
    }

    public function has(string $chapterId): bool
    {
        return $this->locate($chapterId) !== null;
    }

    public function find(string $chapterId): ?Illustration
    {
        $found = $this->locate($chapterId);
        if ($found === null) {
            return null;
        }
        [$path, $mime] = $found;
        $bytes = file_get_contents($path);

        return $bytes === false ? null : new Illustration($bytes, $mime);
    }

    /** @return array{0: string, 1: string}|null */
    private function locate(string $chapterId): ?array
    {
        if (preg_match('/^[0-9A-Za-z]{1,64}$/', $chapterId) !== 1) {
            return null;
        }
        foreach (self::EXT as $mime => $ext) {
            $path = $this->path($chapterId, $ext);
            if (is_file($path)) {
                return [$path, $mime];
            }
        }

        return null;
    }

    private function path(string $chapterId, string $ext): string
    {
        if (preg_match('/^[0-9A-Za-z]{1,64}$/', $chapterId) !== 1) {
            throw new \InvalidArgumentException('Id de capítulo inválido');
        }

        return rtrim($this->directory, '/')."/{$chapterId}.{$ext}";
    }
}
