<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Application\Errors\StoryWritingFailed;
use App\Application\Evals\NarratorScorer;
use App\Application\Ports\StoryBrief;
use App\Application\Ports\StoryWriter;
use App\Infrastructure\Story\ClaudeStoryWriter;
use App\Infrastructure\Story\MuseStoryWriter;
use App\Infrastructure\Story\ScriptedStoryWriter;
use Illuminate\Console\Command;

/**
 * Evals del narrador: corre cada caso del dataset con el escritor PRINCIPAL (sin respaldo, para medir
 * sus fallas reales), califica con NarratorScorer y falla si el promedio queda bajo el umbral.
 * Con --writer=muse o claude llama a la API real (cuesta dinero): solo a mano.
 */
final class EvalNarrator extends Command
{
    protected $signature = 'telon:eval-narrator
        {--writer=scripted : scripted (gratis, CI), muse o claude (API real: cuesta)}
        {--dataset=evals/narrator.jsonl : casos JSONL}
        {--min-score=0.9 : promedio mínimo para pasar}
        {--report= : ruta del reporte JSON (por defecto storage/evals/narrador-<writer>-<fecha>.json)}';

    protected $description = 'Califica al narrador contra un dataset fijo (gate de regresión)';

    public function handle(NarratorScorer $scorer): int
    {
        $writerName = (string) $this->option('writer');
        $writer = match ($writerName) {
            'scripted' => new ScriptedStoryWriter,
            'muse' => $this->laravel->make(MuseStoryWriter::class),
            'claude' => $this->laravel->make(ClaudeStoryWriter::class),
            default => null,
        };
        if (! $writer instanceof StoryWriter) {
            $this->error('--writer debe ser scripted, muse o claude');

            return self::INVALID;
        }
        $missingKey = match ($writerName) {
            'muse' => config('telon.story.muse.api_key') ? null : 'MODEL_API_KEY',
            'claude' => config('telon.story.api_key') ? null : 'ANTHROPIC_API_KEY',
            default => null,
        };
        if ($missingKey !== null) {
            $this->error("Falta {$missingKey} en .env para evaluar a {$writerName}.");

            return self::FAILURE;
        }

        $cases = $this->loadCases(base_path((string) $this->option('dataset')));
        $rows = [];
        $results = [];
        foreach ($cases as $case) {
            $brief = self::brief($case['brief']);
            $started = hrtime(true);
            try {
                $chapter = $writer->write($brief);
                $ms = (int) ((hrtime(true) - $started) / 1_000_000);
                $result = $scorer->score($brief, $chapter, $case['mustMention'] ?? []);
                $failed = array_keys(array_filter($result['checks'], fn (bool $ok): bool => ! $ok));
                $results[] = ['id' => $case['id'], 'ms' => $ms, ...$result, 'title' => $chapter->title, 'options' => $chapter->options];
            } catch (StoryWritingFailed $e) {
                $ms = (int) ((hrtime(true) - $started) / 1_000_000);
                $failed = ['error: '.$e->getMessage()];
                $results[] = ['id' => $case['id'], 'ms' => $ms, 'score' => 0.0, 'error' => $e->getMessage()];
            }
            $rows[] = [$case['id'], number_format(end($results)['score'], 2), $ms, $failed === [] ? '✓' : implode(', ', $failed)];
        }

        $scores = array_column($results, 'score');
        $latencies = array_column($results, 'ms');
        sort($latencies);
        $summary = [
            'writer' => $writerName,
            'model' => match ($writerName) {
                'muse' => config('telon.story.muse.model'),
                'claude' => config('telon.story.model'),
                default => null,
            },
            'cases' => count($results),
            'mean' => $scores === [] ? 0.0 : round(array_sum($scores) / count($scores), 3),
            'p50_ms' => $latencies[(int) floor((count($latencies) - 1) * 0.5)] ?? 0,
            'p95_ms' => $latencies[(int) floor((count($latencies) - 1) * 0.95)] ?? 0,
            'min_score' => (float) $this->option('min-score'),
        ];

        $this->table(['caso', 'puntaje', 'ms', 'fallas'], $rows);
        $this->line(sprintf('Promedio %.3f (mínimo %.2f) · p50 %d ms · p95 %d ms', $summary['mean'], $summary['min_score'], $summary['p50_ms'], $summary['p95_ms']));

        $path = (string) ($this->option('report') ?: storage_path('evals/narrador-'.$writerName.'-'.date('Ymd-His').'.json'));
        @mkdir(dirname($path), 0775, true);
        file_put_contents($path, json_encode(['summary' => $summary, 'results' => $results], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $this->line("Reporte: {$path}");

        if ($summary['mean'] < $summary['min_score']) {
            $this->error('El narrador quedó por debajo del umbral.');

            return self::FAILURE;
        }
        $this->info('El narrador pasa el gate.');

        return self::SUCCESS;
    }

    /** @return list<array{id: string, brief: array<string, mixed>, mustMention?: list<string>}> */
    private function loadCases(string $path): array
    {
        $cases = [];
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            /** @var array{id: string, brief: array<string, mixed>, mustMention?: list<string>} $case */
            $case = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
            $cases[] = $case;
        }

        return $cases;
    }

    /** @param array<string, mixed> $b */
    private static function brief(array $b): StoryBrief
    {
        /** @var list<array{number: int, title: string, text: string, chosen: ?string}> $previous */
        $previous = $b['previous'] ?? [];

        return new StoryBrief(
            (string) $b['title'],
            (string) $b['premise'],
            (int) $b['number'],
            (int) $b['totalChapters'],
            $previous,
            isset($b['chosenOption']) ? (string) $b['chosenOption'] : null,
            isset($b['audienceWish']) ? (string) $b['audienceWish'] : null,
        );
    }
}
