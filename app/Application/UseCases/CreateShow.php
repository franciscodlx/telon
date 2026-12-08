<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Application\Ports\Clock;
use App\Application\Ports\IdGenerator;
use App\Application\Ports\ShowRepository;
use App\Application\Ports\UnitOfWork;
use App\Domain\Money;
use App\Domain\Show;

/** Crea la función y pide escribir el capítulo 1. */
final readonly class CreateShow
{
    public function __construct(
        private ShowRepository $shows,
        private UnitOfWork $uow,
        private AfterCommit $afterCommit,
        private IdGenerator $ids,
        private Clock $clock,
    ) {}

    public function execute(
        string $title,
        string $premise,
        float $votePricePesos,
        int $maxChapters,
        ?int $voteSeconds = null,
        ?float $goalPesos = null,
    ): Show {
        [$show, $created] = Show::create(
            $this->ids->newId(),
            $title,
            $premise,
            Money::fromPesos($votePricePesos),
            $maxChapters,
            $voteSeconds,
            $goalPesos === null ? null : Money::fromPesos($goalPesos),
            $this->clock->now(),
        );
        $this->uow->run(fn () => $this->shows->save($show));
        $this->afterCommit->dispatch([$created]);

        return $show;
    }
}
