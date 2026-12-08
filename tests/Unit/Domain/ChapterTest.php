<?php

use App\Domain\Chapter;
use App\Domain\ChapterStatus;
use App\Domain\CloseReason;
use App\Domain\DomainError;
use App\Domain\Events\ChapterOpened;
use App\Domain\Events\LateSupportReceived;
use App\Domain\Events\VoteCounted;
use App\Domain\Events\VotingClosed;
use App\Domain\Money;
use App\Domain\StoryOption;

function openChapter(?Money $goal = null, ?int $voteSeconds = null, array $labels = ['Ir al faro', 'Huir al puerto', 'Llamar al capitán']): Chapter
{
    [$chapter] = Chapter::open('ch1', 'show1', 1, 'Título', 'Texto del capítulo', StoryOption::fromLabels($labels),
        new DateTimeImmutable('2026-12-12 20:00:00 UTC'), $voteSeconds, $goal);

    return $chapter;
}

$at = new DateTimeImmutable('2026-12-12 20:01:00 UTC');

it('abre en votación con el plazo calculado y emite ChapterOpened', function () {
    [$chapter, $event] = Chapter::open('ch1', 'show1', 1, 'T', 'Texto', StoryOption::fromLabels(['A', 'B']),
        new DateTimeImmutable('2026-12-12 20:00:00 UTC'), 90);

    expect($chapter->status())->toBe(ChapterStatus::Voting)
        ->and($chapter->votingEndsAt?->format('H:i:s'))->toBe('20:01:30')
        ->and($event)->toBeInstanceOf(ChapterOpened::class)
        ->and($event->payload()['options'])->toHaveCount(2);
});

it('sin opciones es el capítulo final', function () {
    [$chapter, $event] = Chapter::open('ch9', 'show1', 3, 'Fin', 'Cae el telón', [], new DateTimeImmutable, 60);

    expect($chapter->isFinal())->toBeTrue()
        ->and($chapter->votingEndsAt)->toBeNull()
        ->and($event->isFinal)->toBeTrue();
});

it('exige al menos dos opciones para votar', function () {
    Chapter::open('ch1', 'show1', 1, 'T', 'Texto', StoryOption::fromLabels(['Solo una']), new DateTimeImmutable);
})->throws(DomainError::class, 'al menos dos opciones');

it('suma dinero y votos a la opción', function () use ($at) {
    $chapter = openChapter();
    $events = $chapter->recordVote('b', Money::cents(500), $at);
    $chapter->recordVote('b', Money::cents(500), $at);

    expect($events[0])->toBeInstanceOf(VoteCounted::class)
        ->and($chapter->tallies()[1]->toArray())->toBe(['key' => 'b', 'amountCents' => 1000, 'votes' => 2])
        ->and($chapter->totalRaised()->cents)->toBe(1000)
        ->and($chapter->leader()->key)->toBe('b');
});

it('cierra sola al alcanzar la meta', function () use ($at) {
    $chapter = openChapter(goal: Money::cents(1000));
    expect($chapter->recordVote('c', Money::cents(500), $at))->toHaveCount(1);

    $events = $chapter->recordVote('c', Money::cents(500), $at);

    expect($events)->toHaveCount(2)
        ->and($events[1])->toBeInstanceOf(VotingClosed::class)
        ->and($events[1]->reason)->toBe(CloseReason::Goal)
        ->and($chapter->decidedKey())->toBe('c')
        ->and($chapter->isVoting())->toBeFalse();
});

it('desempata por dinero, luego votos, luego orden', function (array $votes, string $winner) use ($at) {
    $chapter = openChapter();
    foreach ($votes as [$key, $cents]) {
        $chapter->recordVote($key, Money::cents($cents), $at);
    }
    $chapter->close(CloseReason::Manual, $at);

    expect($chapter->decidedKey())->toBe($winner);
})->with([
    'más dinero gana' => [[['a', 500], ['b', 500], ['b', 100]], 'b'],
    'mismo dinero, más votos' => [[['a', 1000], ['c', 500], ['c', 500]], 'c'],
    'empate total, gana la primera' => [[['c', 500], ['b', 500]], 'b'],
    'sin votos gana la a' => [[], 'a'],
]);

it('cerrar dos veces no hace nada', function () use ($at) {
    $chapter = openChapter();
    expect($chapter->close(CloseReason::Manual, $at))->toHaveCount(1)
        ->and($chapter->close(CloseReason::Deadline, $at))->toBe([])
        ->and($chapter->closeReason())->toBe(CloseReason::Manual);
});

it('un pago después del cierre se agradece sin cambiar la decisión', function () use ($at) {
    $chapter = openChapter();
    $chapter->recordVote('a', Money::cents(500), $at);
    $chapter->close(CloseReason::Manual, $at);

    $events = $chapter->recordVote('b', Money::cents(5000), $at);

    expect($events[0])->toBeInstanceOf(LateSupportReceived::class)
        ->and($chapter->decidedKey())->toBe('a')
        ->and($chapter->totalRaised()->cents)->toBe(500);
});

it('rechaza opciones que no existen', function () use ($at) {
    openChapter(labels: ['A', 'B'])->recordVote('c', Money::cents(100), $at);
})->throws(DomainError::class);

it('sabe cuándo venció su plazo', function () {
    $chapter = openChapter(voteSeconds: 60);

    expect($chapter->isDue(new DateTimeImmutable('2026-12-12 20:00:59 UTC')))->toBeFalse()
        ->and($chapter->isDue(new DateTimeImmutable('2026-12-12 20:01:00 UTC')))->toBeTrue()
        ->and(openChapter()->isDue(new DateTimeImmutable('2030-01-01')))->toBeFalse();
});
