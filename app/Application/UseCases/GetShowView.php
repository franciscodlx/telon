<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Application\Errors\NotFound;
use App\Application\Ports\ChapterRepository;
use App\Application\Ports\IllustrationStore;
use App\Application\Ports\PaymentLedger;
use App\Application\Ports\PaymentRequestRepository;
use App\Application\Ports\ShowRepository;
use App\Domain\Chapter;
use App\Domain\ChapterStatus;
use App\Domain\OptionTally;
use App\Domain\StoryOption;

/** Vista completa de la función para la pantalla grande, el celular y el operador. */
final readonly class GetShowView
{
    public function __construct(
        private ShowRepository $shows,
        private ChapterRepository $chapters,
        private PaymentLedger $ledger,
        private IllustrationStore $illustrations,
        private ?PaymentRequestRepository $requests = null,
        private int $wishPriceMultiplier = 3,
        private bool $wishesEnabled = false,
    ) {}

    /** @return array<string, mixed> */
    public function execute(string $showId): array
    {
        $show = $this->shows->find($showId) ?? throw NotFound::of('la función', $showId);
        $chapters = $this->chapters->listOf($showId);
        $latest = $chapters === [] ? null : $chapters[array_key_last($chapters)];
        $total = $this->ledger->totalForShow($showId);

        $stage = match (true) {
            $show->isFinished() => 'finished',
            $latest === null, $latest->status() === ChapterStatus::Decided => 'writing',
            default => 'voting',
        };

        return [
            'id' => $show->id,
            'title' => $show->title,
            'premise' => $show->premise,
            'status' => $show->status()->value,
            'stage' => $stage,
            'votePriceCents' => $show->votePrice->cents,
            'votePriceLabel' => $show->votePrice->format(),
            'wishesEnabled' => $this->wishesEnabled,
            'wishPriceCents' => $show->votePrice->times($this->wishPriceMultiplier)->cents,
            'wishPriceLabel' => $show->votePrice->times($this->wishPriceMultiplier)->format(),
            // Encargos pagados del capítulo en votación: se cumple el primero de la opción que gane.
            'wishes' => $latest !== null && $latest->isVoting() ? ($this->requests?->listPaidWishes($latest->id) ?? []) : [],
            'goalCents' => $show->goal?->cents,
            'voteSeconds' => $show->voteSeconds,
            'maxChapters' => $show->maxChapters,
            'raisedCents' => $total->cents,
            'raisedLabel' => $total->format(),
            'payments' => $this->ledger->countForShow($showId),
            'currentChapterId' => $latest?->id,
            'chapters' => array_map(fn (Chapter $c): array => [
                ...self::chapter($c),
                'illustrated' => $this->illustrations->has($c->id),
            ], $chapters),
        ];
    }

    /** @return array<string, mixed> */
    public static function chapter(Chapter $c): array
    {
        return [
            'id' => $c->id,
            'number' => $c->number,
            'title' => $c->title,
            'text' => $c->text,
            'status' => $c->status()->value,
            'options' => array_map(fn (StoryOption $o): array => $o->toArray(), $c->options),
            'tallies' => array_map(fn (OptionTally $t): array => $t->toArray(), $c->tallies()),
            'leader' => $c->isVoting() ? $c->leader()->key : null,
            'decided' => $c->decidedKey(),
            'closeReason' => $c->closeReason()?->value,
            'votingEndsAt' => $c->votingEndsAt?->format(DATE_ATOM),
            'goalCents' => $c->goal?->cents,
            'raisedCents' => $c->totalRaised()->cents,
            'wish' => $c->wish,
        ];
    }
}
