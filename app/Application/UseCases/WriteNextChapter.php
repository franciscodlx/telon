<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Application\Errors\NotFound;
use App\Application\Errors\StoryWritingFailed;
use App\Application\Ports\ChapterRepository;
use App\Application\Ports\Clock;
use App\Application\Ports\IdGenerator;
use App\Application\Ports\PaymentRequestRepository;
use App\Application\Ports\ShowRepository;
use App\Application\Ports\StoryBrief;
use App\Application\Ports\StoryWriter;
use App\Application\Ports\UnitOfWork;
use App\Domain\Chapter;
use App\Domain\Events\ChapterWritingDelayed;
use App\Domain\Events\DomainEvent;
use App\Domain\StoryOption;

/**
 * Escribe el siguiente capítulo siguiendo la opción que ganó. Idempotente (ADR 0003):
 * si la votación sigue abierta, la historia terminó o el capítulo ya existe, no hace nada.
 * La IA se llama FUERA de la transacción; el insert final tiene llave única (función, número).
 */
final readonly class WriteNextChapter
{
    public function __construct(
        private ShowRepository $shows,
        private ChapterRepository $chapters,
        private StoryWriter $writer,
        private UnitOfWork $uow,
        private AfterCommit $afterCommit,
        private IdGenerator $ids,
        private Clock $clock,
        private ?PaymentRequestRepository $requests = null,
    ) {}

    /** @return 'written'|'voting'|'finished'|'duplicate' */
    public function execute(string $showId): string
    {
        $show = $this->shows->find($showId) ?? throw NotFound::of('la función', $showId);
        if ($show->isFinished()) {
            return 'finished';
        }
        $previous = $this->chapters->listOf($showId);
        $latest = $previous === [] ? null : $previous[array_key_last($previous)];
        if ($latest?->isVoting()) {
            return 'voting';
        }
        if ($latest?->isFinal()) {
            return 'finished';
        }

        $brief = new StoryBrief(
            title: $show->title,
            premise: $show->premise,
            number: $latest === null ? 1 : $latest->number + 1,
            totalChapters: $show->maxChapters,
            previous: array_map(fn (Chapter $c): array => [
                'number' => $c->number,
                'title' => $c->title,
                'text' => $c->text,
                'chosen' => $c->decidedOption()?->label,
            ], $previous),
            chosenOption: $latest?->decidedOption()?->label,
            audienceWish: $latest !== null && $latest->decidedKey() !== null
                ? $this->requests?->firstPaidWish($latest->id, $latest->decidedKey())
                : null,
        );
        $written = $this->writer->write($brief);
        $labels = $brief->isFinal() ? [] : $written->options;
        if (! $brief->isFinal() && count($labels) < 2) {
            throw new StoryWritingFailed('El escritor no propuso opciones para votar');
        }

        /** @var list<DomainEvent>|null $events */
        $events = $this->uow->run(function () use ($show, $brief, $written, $labels): ?array {
            if ($this->chapters->findByNumber($show->id, $brief->number) !== null) {
                return null;
            }
            $now = $this->clock->now();
            [$chapter, $opened] = Chapter::open(
                $this->ids->newId(), $show->id, $brief->number, $written->title, $written->text,
                StoryOption::fromLabels($labels), $now, $show->voteSeconds, $show->goal, $brief->audienceWish,
            );
            $this->chapters->save($chapter);
            $events = [];
            if ($written->fallbackReason !== null) {
                $events[] = new ChapterWritingDelayed($show->id, $brief->number, $written->fallbackReason, $now);
            }
            $events[] = $opened;
            if ($chapter->isFinal() && ($finished = $show->finish($now)) !== null) {
                $this->shows->save($show);
                $events[] = $finished;
            }

            return $events;
        });

        if ($events === null) {
            return 'duplicate';
        }
        $this->afterCommit->dispatch($events);

        return 'written';
    }
}
