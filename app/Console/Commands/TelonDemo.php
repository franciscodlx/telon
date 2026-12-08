<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Application\Ports\ChapterRepository;
use App\Application\UseCases\CloseVoting;
use App\Application\UseCases\CreateShow;
use App\Application\UseCases\GetShowView;
use App\Application\UseCases\ReconcilePayments;
use App\Application\UseCases\RequestVote;
use App\Domain\CloseReason;
use App\Domain\PaymentChannel;
use App\Infrastructure\Pey\InProcessWebhookDelivery;
use App\Infrastructure\Pey\PeySimulator;
use App\Infrastructure\Pey\WebhookDelivery;
use App\Providers\TelonServiceProvider;
use Illuminate\Console\Command;

/**
 * Recorre una función completa con el simulador de Pey, sin servidor ni dinero real:
 * votos por QR, entregas duplicadas, meta alcanzada, webhook perdido + conciliación y final.
 */
final class TelonDemo extends Command
{
    protected $signature = 'telon:demo';

    protected $description = 'Función completa de punta a punta con el simulador de Pey (sin dinero real)';

    public function handle(): int
    {
        if (TelonServiceProvider::isLive()) {
            $this->error('La demo solo corre con PEY_MODE=simulator.');

            return self::FAILURE;
        }
        config(['queue.default' => 'sync']);
        $this->laravel->instance(WebhookDelivery::class, $this->laravel->make(InProcessWebhookDelivery::class));
        $simulator = $this->laravel->make(PeySimulator::class);
        $requestVote = $this->laravel->make(RequestVote::class);
        $chapters = $this->laravel->make(ChapterRepository::class);
        $view = $this->laravel->make(GetShowView::class);

        $this->components->info('1. Se levanta el telón: función de 3 capítulos, $5 por voto, meta $10 por capítulo');
        $show = $this->laravel->make(CreateShow::class)->execute(
            'La noche del faro', 'Una farera descubre que su faro guía barcos que no existen.', 5, 3, null, 10,
        );
        $chapter = $chapters->findByNumber($show->id, 1) ?? throw new \RuntimeException('Sin capítulo 1');
        $this->chapter($chapter->number, $chapter->title, $chapter->text, array_map(fn ($o) => "{$o->key}) {$o->label}", $chapter->options));

        $this->components->info('2. El público escanea el QR de la opción «b» y paga; Pey entrega el webhook 3 veces');
        $ticket = $requestVote->execute($chapter->id, 'b', PaymentChannel::CodiQr);
        $paid = $simulator->pay((string) $ticket->request->codiQrId, deliveries: 3);
        $this->line('   Respuestas del endpoint: '.implode(', ', $paid['statuses']).' → el voto cuenta UNA vez');
        $this->tallies($view->execute($show->id));

        $this->components->info('3. Otra persona paga «b» y se alcanza la meta: la votación cierra y Claude/guion escribe');
        $simulator->pay((string) $ticket->request->codiQrId);
        $chapter = $chapters->findByNumber($show->id, 2) ?? throw new \RuntimeException('Sin capítulo 2');
        $this->chapter($chapter->number, $chapter->title, $chapter->text, array_map(fn ($o) => "{$o->key}) {$o->label}", $chapter->options));

        $this->components->info('4. Un pago cuyo webhook se pierde: la conciliación lo encuentra en Pey');
        $lost = $requestVote->execute($chapter->id, 'a', PaymentChannel::CodiQr);
        $simulator->pay((string) $lost->request->codiQrId, deliveries: 0);
        $result = $this->laravel->make(ReconcilePayments::class)->execute();
        $this->line("   Conciliación: revisó {$result['checked']} cobros, aplicó {$result['applied']}");
        $this->tallies($view->execute($show->id));

        $this->components->info('5. Quien conduce cierra la votación: capítulo final');
        $this->laravel->make(CloseVoting::class)->execute($chapter->id, CloseReason::Manual);
        $final = $chapters->findByNumber($show->id, 3) ?? throw new \RuntimeException('Sin final');
        $this->chapter($final->number, $final->title, $final->text, []);

        $summary = $view->execute($show->id);
        $this->components->twoColumnDetail('Estado de la función', (string) $summary['status']);
        $this->components->twoColumnDetail('Recaudado', "{$summary['raisedLabel']} en {$summary['payments']} pagos");
        $this->components->twoColumnDetail('Ver en la API', "/api/shows/{$show->id}");

        return self::SUCCESS;
    }

    /** @param list<string> $options */
    private function chapter(int $number, string $title, string $text, array $options): void
    {
        $this->newLine();
        $this->line("   <options=bold>Capítulo {$number}: {$title}</>");
        $this->line('   '.wordwrap($text, 96, "\n   "));
        foreach ($options as $option) {
            $this->line("     {$option}");
        }
        $this->newLine();
    }

    /** @param array<string, mixed> $view */
    private function tallies(array $view): void
    {
        /** @var list<array{id: string, tallies: list<array{key: string, amountCents: int, votes: int}>}> $chapters */
        $chapters = $view['chapters'];
        $current = collect($chapters)->firstWhere('id', $view['currentChapterId']);
        foreach ($current['tallies'] ?? [] as $t) {
            $this->line(sprintf('   %s) %d %s · $%0.2f', $t['key'], $t['votes'], $t['votes'] === 1 ? 'voto' : 'votos', $t['amountCents'] / 100));
        }
    }
}
