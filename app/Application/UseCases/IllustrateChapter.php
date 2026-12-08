<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Application\Errors\IllustrationFailed;
use App\Application\Ports\ChapterIllustrator;
use App\Application\Ports\ChapterRepository;
use App\Application\Ports\Clock;
use App\Application\Ports\EventPublisher;
use App\Application\Ports\IllustrationBrief;
use App\Application\Ports\IllustrationStore;
use App\Application\Ports\ServiceHealth;
use App\Application\Ports\ShowRepository;
use App\Domain\Events\ChapterIllustrated;

/**
 * Ilustra un capítulo recién abierto (fuera de la petición, en la cola). Idempotente: si ya tiene
 * imagen no vuelve a pagar otra. Si falla, la historia sigue sin imagen: es decoración, no camino crítico.
 */
final readonly class IllustrateChapter
{
    public function __construct(
        private ShowRepository $shows,
        private ChapterRepository $chapters,
        private ChapterIllustrator $illustrator,
        private IllustrationStore $store,
        private EventPublisher $publisher,
        private ServiceHealth $health,
        private Clock $clock,
    ) {}

    /** @return 'illustrated'|'already'|'missing'|'failed' */
    public function execute(string $chapterId): string
    {
        $chapter = $this->chapters->find($chapterId);
        $show = $chapter === null ? null : $this->shows->find($chapter->showId);
        if ($chapter === null || $show === null) {
            return 'missing';
        }
        if ($this->store->has($chapter->id)) {
            return 'already';
        }

        try {
            $illustration = $this->illustrator->illustrate(new IllustrationBrief(
                $show->title, $show->premise, $chapter->number, $chapter->title, $chapter->text, $chapter->isFinal(),
            ));
            $this->store->save($chapter->id, $illustration);
        } catch (IllustrationFailed $e) {
            $this->health->failed('illustrator', 'failed', $e->getMessage());

            return 'failed';
        }

        $this->health->ok('illustrator');
        $this->publisher->publish([new ChapterIllustrated($show->id, $chapter->id, $chapter->number, $this->clock->now())]);

        return 'illustrated';
    }
}
