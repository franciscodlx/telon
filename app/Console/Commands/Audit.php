<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\ConnectionInterface;

/**
 * Auditoría de consistencia (ADR 0002 en números): cada cargo del banco cuenta exactamente una vez y
 * produce exactamente un efecto visible. Se corre después de una prueba de carga o de la demo.
 * Solo imprime conteos, nunca datos de personas.
 */
final class Audit extends Command
{
    protected $signature = 'telon:audit {--json : salida JSON}';

    protected $description = 'Verifica que cada pago se contó una sola vez (banco ↔ libro ↔ pantallas)';

    public function handle(ConnectionInterface $db): int
    {
        $charges = $db->table('charges')->count();
        $late = $db->table('charges')->where('late', true)->count();
        $voteEvents = $db->table('show_events')->where('type', 'VoteCounted')->count();
        $lateEvents = $db->table('show_events')->where('type', 'LateSupportReceived')->count();
        $simPayments = $db->table('sim_transactions')->count();
        $simUncounted = $db->table('sim_transactions')
            ->leftJoin('charges', 'charges.transaction_id', '=', 'sim_transactions.id')
            ->whereNull('charges.transaction_id')->count();
        $outcomes = $db->table('webhook_deliveries')->selectRaw('outcome, count(*) as n')->groupBy('outcome')->pluck('n', 'outcome')->map(fn ($n): int => (int) $n)->all();
        $repeated = $db->selectOne(
            "select count(*) as n from (select 1 from show_events where type = 'ChapterOpened' "
            ."group by show_id, json_extract(payload, '$.number') having count(*) > 1) as repetidos",
        );
        $doubleOpened = $repeated instanceof \stdClass && is_numeric($repeated->n ?? null) ? (int) $repeated->n : 0;

        $checks = [
            'cada cargo del libro emitió un solo «voto contado» o «apoyo tardío»' => $voteEvents === $charges - $late && $lateEvents === $late,
            'cada pago del simulador está en el libro (ninguno perdido)' => $simUncounted === 0,
            'ningún capítulo se abrió dos veces' => $doubleOpened === 0,
        ];

        $report = [
            'cargos' => $charges,
            'tardios' => $late,
            'eventos_voto' => $voteEvents,
            'eventos_tardios' => $lateEvents,
            'pagos_simulador' => $simPayments,
            'pagos_sin_contar' => $simUncounted,
            'webhooks' => $outcomes,
            'capitulos_duplicados' => $doubleOpened,
            'ok' => ! in_array(false, $checks, true),
        ];

        if ($this->option('json')) {
            $this->line((string) json_encode($report, JSON_UNESCAPED_UNICODE));
        } else {
            $this->table(['dato', 'valor'], collect($report)->except('ok')->map(fn ($v, $k): array => [$k, is_array($v) ? json_encode($v) : $v])->values()->all());
            foreach ($checks as $label => $ok) {
                $this->line(($ok ? '  ✓ ' : '  ✗ ').$label);
            }
        }

        return $report['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
