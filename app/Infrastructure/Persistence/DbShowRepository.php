<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Ports\ShowRepository;
use App\Domain\Money;
use App\Domain\Show;
use App\Domain\ShowStatus;
use Illuminate\Database\ConnectionInterface;

final readonly class DbShowRepository implements ShowRepository
{
    public function __construct(private ConnectionInterface $db) {}

    public function save(Show $show): void
    {
        $this->db->table('shows')->upsert([[
            'id' => $show->id,
            'title' => $show->title,
            'premise' => $show->premise,
            'vote_price_cents' => $show->votePrice->cents,
            'max_chapters' => $show->maxChapters,
            'vote_seconds' => $show->voteSeconds,
            'goal_cents' => $show->goal?->cents,
            'status' => $show->status()->value,
            'created_at' => Time::toDb($show->createdAt),
        ]], ['id'], ['status']);
    }

    public function find(string $id): ?Show
    {
        $row = $this->db->table('shows')->where('id', $id)->first();

        return $row === null ? null : self::hydrate($row);
    }

    public function recent(int $limit): array
    {
        return array_values($this->db->table('shows')->orderByDesc('created_at')->orderByDesc('id')->limit($limit)->get()
            ->map(fn (\stdClass $row): Show => self::hydrate($row))->all());
    }

    private static function hydrate(\stdClass $row): Show
    {
        return new Show(
            id: (string) $row->id,
            title: (string) $row->title,
            premise: (string) $row->premise,
            votePrice: Money::cents((int) $row->vote_price_cents),
            maxChapters: (int) $row->max_chapters,
            voteSeconds: $row->vote_seconds === null ? null : (int) $row->vote_seconds,
            goal: $row->goal_cents === null ? null : Money::cents((int) $row->goal_cents),
            status: ShowStatus::from((string) $row->status),
            createdAt: Time::required($row->created_at),
        );
    }
}
