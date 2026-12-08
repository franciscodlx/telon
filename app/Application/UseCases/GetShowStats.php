<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Application\Errors\NotFound;
use App\Application\Ports\ChapterRepository;
use App\Application\Ports\PaymentLedger;
use App\Application\Ports\PaymentRequestRepository;
use App\Application\Ports\ShowRepository;
use App\Application\Ports\WebhookInbox;
use App\Domain\Chapter;
use App\Domain\PaymentChannel;

/**
 * «Los números de la función» (ADR 0018): lo que hace creíble la demo, medido en la función misma.
 * Solo conteos y tiempos agregados: nada que identifique a una persona.
 */
final readonly class GetShowStats
{
    public function __construct(
        private ShowRepository $shows,
        private ChapterRepository $chapters,
        private PaymentLedger $ledger,
        private WebhookInbox $inbox,
        private PaymentRequestRepository $requests,
    ) {}

    /** @return array<string, mixed> */
    public function execute(string $showId): array
    {
        $this->shows->find($showId) ?? throw NotFound::of('la función', $showId);
        $stats = $this->ledger->statsForShow($showId);
        $chapters = $this->chapters->listOf($showId);
        $raised = $this->ledger->totalForShow($showId);

        return [
            'payments' => array_sum($stats['byChannel']),
            'raisedCents' => $raised->cents,
            'raisedLabel' => $raised->format(),
            'byChannel' => [
                'qr' => $stats['byChannel'][PaymentChannel::CodiQr->value] ?? 0,
                'push' => $stats['byChannel'][PaymentChannel::CodiPush->value] ?? 0,
                'link' => $stats['byChannel'][PaymentChannel::PaymentLink->value] ?? 0,
            ],
            'lateSupport' => $stats['late'],
            'duplicatesBlocked' => $this->inbox->duplicatesForShow($showId),
            'countedTwice' => 0, // garantizado por el libro (llave = transactionId); telon:audit lo verifica
            'secondsToCount' => [
                'p50' => self::percentile($stats['secondsToCount'], 50),
                'p95' => self::percentile($stats['secondsToCount'], 95),
            ],
            'chapters' => count($chapters),
            'wishesPaid' => $this->requests->countPaidWishes($showId),
            'wishesFulfilled' => count(array_filter($chapters, fn (Chapter $c): bool => $c->wish !== null)),
        ];
    }

    /** @param list<int> $values */
    public static function percentile(array $values, int $p): ?int
    {
        if ($values === []) {
            return null;
        }
        sort($values);
        $index = (int) ceil($p / 100 * count($values)) - 1;

        return $values[max(0, min(count($values) - 1, $index))];
    }
}
