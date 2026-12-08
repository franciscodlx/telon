<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Application\Ports\ChapterRepository;
use App\Application\Ports\Clock;
use App\Domain\CloseReason;

/** Lo corre el scheduler cada pocos segundos: cierra las votaciones cuyo tiempo venció. */
final readonly class CloseDueVotings
{
    public function __construct(
        private ChapterRepository $chapters,
        private CloseVoting $closeVoting,
        private Clock $clock,
    ) {}

    public function execute(): int
    {
        $closed = 0;
        foreach ($this->chapters->listDue($this->clock->now()) as $chapter) {
            if ($this->closeVoting->execute($chapter->id, CloseReason::Deadline)) {
                $closed++;
            }
        }

        return $closed;
    }
}
