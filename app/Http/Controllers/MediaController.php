<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Ports\IllustrationStore;
use Symfony\Component\HttpFoundation\Response;

/** Sirve la ilustración de un capítulo. Una vez creada no cambia: caché larga. */
final class MediaController
{
    public function chapter(string $chapterId, IllustrationStore $store): Response
    {
        $illustration = $store->find($chapterId);
        abort_if($illustration === null, 404);

        $headers = [
            'Content-Type' => $illustration->mimeType,
            'Cache-Control' => 'public, max-age=86400, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ];
        if ($illustration->mimeType === 'image/svg+xml') {
            // Un SVG es documento: sin scripts ni recursos externos aunque alguien lo abra directo.
            $headers['Content-Security-Policy'] = "default-src 'none'; style-src 'unsafe-inline'; sandbox";
        }

        return response($illustration->bytes, 200, $headers);
    }
}
