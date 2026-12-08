<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Application\Errors\NotFound;
use App\Application\Ports\ChapterRepository;
use App\Application\Ports\IllustrationStore;
use App\Application\Ports\LedgerEntry;
use App\Application\Ports\PaymentLedger;
use App\Application\Ports\ShowRepository;
use App\Domain\Chapter;

/**
 * Mural colectivo (caso 12): cada pago pinta un trazo en el panel de su capítulo.
 * El trazo es determinista: su semilla sale del cargo (no se expone el transactionId), así que
 * todas las pantallas pintan el mismo mural y nadie puede pintar sin pagar.
 */
final readonly class GetMural
{
    public function __construct(
        private ShowRepository $shows,
        private ChapterRepository $chapters,
        private PaymentLedger $ledger,
        private IllustrationStore $illustrations,
    ) {}

    /** @return array<string, mixed> */
    public function execute(string $showId): array
    {
        $show = $this->shows->find($showId) ?? throw NotFound::of('la función', $showId);
        $byChapter = [];
        foreach ($this->ledger->listForShow($showId) as $entry) {
            $byChapter[$entry->chapterId][] = $entry;
        }

        $panels = array_map(fn (Chapter $c): array => [
            'chapterId' => $c->id,
            'number' => $c->number,
            'title' => $c->title,
            'isFinal' => $c->isFinal(),
            'decided' => $c->decidedKey(),
            'illustrated' => $this->illustrations->has($c->id),
            'strokes' => array_map(self::stroke(...), $byChapter[$c->id] ?? []),
        ], $this->chapters->listOf($showId));

        return [
            'showId' => $show->id,
            'title' => $show->title,
            'strokeCount' => array_sum(array_map(fn (array $p): int => count($p['strokes']), $panels)),
            'panels' => $panels,
        ];
    }

    /** @return array{seed: int, optionKey: string, amountCents: int, late: bool} */
    public static function stroke(LedgerEntry $entry): array
    {
        return [
            'seed' => (int) hexdec(substr(hash('sha256', 'telon-mural|'.$entry->transactionId), 0, 8)),
            'optionKey' => $entry->optionKey,
            'amountCents' => $entry->amount->cents,
            'late' => $entry->late,
        ];
    }
}
