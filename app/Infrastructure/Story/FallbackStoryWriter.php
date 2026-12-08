<?php

declare(strict_types=1);

namespace App\Infrastructure\Story;

use App\Application\Errors\StoryWritingFailed;
use App\Application\Ports\StoryBrief;
use App\Application\Ports\StoryWriter;
use App\Application\Ports\WrittenChapter;
use Psr\Log\LoggerInterface;

/** «El show debe continuar» (ADR 0005): si el escritor principal falla, escribe el de respaldo. */
final readonly class FallbackStoryWriter implements StoryWriter
{
    public function __construct(
        private StoryWriter $primary,
        private StoryWriter $fallback,
        private LoggerInterface $logger,
    ) {}

    public function write(StoryBrief $brief): WrittenChapter
    {
        try {
            return $this->primary->write($brief);
        } catch (StoryWritingFailed $e) {
            $this->logger->warning('Escritor principal falló; se usa el respaldo', ['chapter' => $brief->number, 'error' => $e->getMessage()]);
            $written = $this->fallback->write($brief);

            // El detalle se queda en el log; a las pantallas solo llega que hubo respaldo.
            return new WrittenChapter($written->title, $written->text, $written->options, 'primary_failed');
        }
    }
}
