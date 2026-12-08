<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Ports\ChapterRepository;
use App\Domain\Chapter;
use App\Domain\ChapterStatus;
use App\Domain\CloseReason;
use App\Domain\Money;
use App\Domain\OptionTally;
use App\Domain\StoryOption;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Collection;

/** El conteo de votos no se guarda en el capítulo: se calcula del libro de cargos (una sola fuente). */
final readonly class DbChapterRepository implements ChapterRepository
{
    public function __construct(private ConnectionInterface $db) {}

    public function save(Chapter $chapter): void
    {
        $this->db->table('chapters')->upsert([[
            'id' => $chapter->id,
            'show_id' => $chapter->showId,
            'number' => $chapter->number,
            'title' => $chapter->title,
            'text' => $chapter->text,
            'options' => json_encode(array_map(fn (StoryOption $o): array => $o->toArray(), $chapter->options)),
            'status' => $chapter->status()->value,
            'voting_ends_at' => Time::toDb($chapter->votingEndsAt),
            'goal_cents' => $chapter->goal?->cents,
            'decided_key' => $chapter->decidedKey(),
            'close_reason' => $chapter->closeReason()?->value,
            'created_at' => Time::toDb($chapter->createdAt),
            'wish' => $chapter->wish,
        ]], ['id'], ['status', 'decided_key', 'close_reason']);
    }

    public function find(string $id): ?Chapter
    {
        return $this->hydrateAll($this->db->table('chapters')->where('id', $id)->get())[0] ?? null;
    }

    public function findByNumber(string $showId, int $number): ?Chapter
    {
        return $this->hydrateAll($this->db->table('chapters')->where('show_id', $showId)->where('number', $number)->get())[0] ?? null;
    }

    public function latestOf(string $showId): ?Chapter
    {
        return $this->hydrateAll($this->db->table('chapters')->where('show_id', $showId)->orderByDesc('number')->limit(1)->get())[0] ?? null;
    }

    public function listOf(string $showId): array
    {
        return $this->hydrateAll($this->db->table('chapters')->where('show_id', $showId)->orderBy('number')->get());
    }

    public function listDue(\DateTimeImmutable $now): array
    {
        return $this->hydrateAll($this->db->table('chapters')
            ->where('status', ChapterStatus::Voting->value)
            ->whereNotNull('voting_ends_at')
            ->where('voting_ends_at', '<=', $now->getTimestamp())
            ->orderBy('voting_ends_at')
            ->get());
    }

    /**
     * @param  Collection<int, \stdClass>  $rows
     * @return list<Chapter>
     */
    private function hydrateAll(Collection $rows): array
    {
        if ($rows->isEmpty()) {
            return [];
        }
        // Un solo query para los conteos de todos los capítulos (sin N+1).
        $tallies = $this->db->table('charges')
            ->selectRaw('chapter_id, option_key, SUM(amount_cents) AS cents, COUNT(*) AS votes')
            ->whereIn('chapter_id', $rows->pluck('id')->all())
            ->where('late', false)
            ->groupBy('chapter_id', 'option_key')
            ->get()
            ->groupBy('chapter_id');

        return array_values($rows->map(function (\stdClass $row) use ($tallies): Chapter {
            /** @var list<array{key: string, label: string}> $options */
            $options = json_decode((string) $row->options, true) ?: [];
            $byKey = [];
            foreach ($tallies->get($row->id, collect()) as $t) {
                $byKey[(string) $t->option_key] = new OptionTally((string) $t->option_key, Money::cents((int) $t->cents), (int) $t->votes);
            }

            return new Chapter(
                id: (string) $row->id,
                showId: (string) $row->show_id,
                number: (int) $row->number,
                title: (string) $row->title,
                text: (string) $row->text,
                options: array_map(fn (array $o): StoryOption => new StoryOption($o['key'], $o['label']), $options),
                status: ChapterStatus::from((string) $row->status),
                votingEndsAt: Time::fromDb($row->voting_ends_at),
                goal: $row->goal_cents === null ? null : Money::cents((int) $row->goal_cents),
                decidedKey: $row->decided_key === null ? null : (string) $row->decided_key,
                closeReason: $row->close_reason === null ? null : CloseReason::from((string) $row->close_reason),
                createdAt: Time::required($row->created_at),
                tallies: $byKey,
                wish: $row->wish === null ? null : (string) $row->wish,
            );
        })->all());
    }
}
