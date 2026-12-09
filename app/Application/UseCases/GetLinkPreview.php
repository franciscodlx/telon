<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Application\Ports\ChapterRepository;
use App\Application\Ports\IllustrationStore;
use App\Application\Ports\ShowRepository;

/**
 * Vista previa al compartir una liga de la función (Open Graph, ADR 0020): título, premisa e
 * ilustración más reciente. Las redes no muestran SVG, así que el cartel guionado no cuenta.
 */
final readonly class GetLinkPreview
{
    public const int DESCRIPTION_MAX = 200;

    public function __construct(
        private ShowRepository $shows,
        private ChapterRepository $chapters,
        private IllustrationStore $illustrations,
    ) {}

    /** @return array{title: string, description: string, imagePath: ?string}|null null si la función no existe */
    public function execute(string $showId, string $page): ?array
    {
        $show = $this->shows->find($showId);
        if ($show === null) {
            return null;
        }
        $lead = match ($page) {
            'vote' => 'Vota cómo sigue la historia: cada pago es un voto.',
            'mural' => 'El mural que pinta la sala con cada pago.',
            default => $show->isFinished() ? 'La historia que escribió la sala, pagando.' : 'La historia que paga el público, en vivo.',
        };

        $imagePath = null;
        foreach (array_reverse($this->chapters->listOf($showId)) as $chapter) {
            $illustration = $this->illustrations->find($chapter->id);
            if ($illustration !== null && $illustration->mimeType !== 'image/svg+xml') {
                $imagePath = '/media/chapters/'.rawurlencode($chapter->id);
                break;
            }
        }

        $description = "{$lead} {$show->premise}";

        return [
            'title' => "{$show->title} · Telón",
            'description' => mb_strlen($description) > self::DESCRIPTION_MAX
                ? rtrim(mb_substr($description, 0, self::DESCRIPTION_MAX - 1)).'…'
                : $description,
            'imagePath' => $imagePath,
        ];
    }
}
