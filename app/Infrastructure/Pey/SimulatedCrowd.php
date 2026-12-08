<?php

declare(strict_types=1);

namespace App\Infrastructure\Pey;

use App\Application\UseCases\RequestVote;
use App\Domain\PaymentChannel;
use App\Infrastructure\Queue\SimulatePaymentJob;
use Illuminate\Contracts\Bus\Dispatcher;

/**
 * «Público simulado» para ensayar el pitch sin CoDi: N personas escanean el QR de alguna opción y
 * pagan a lo largo de unos segundos. Pasa por la ruta real (QR → webhook firmado → voto), solo que
 * el banco es el simulador. Solo existe en modo simulador.
 */
final readonly class SimulatedCrowd
{
    public function __construct(private RequestVote $requestVote, private Dispatcher $bus) {}

    /**
     * @param  array<string, int>  $weights  peso por opción (a, b, c); vacío = una carrera al azar
     * @return array<string, int> votos programados por opción
     */
    public function cheer(string $chapterId, int $votes, int $seconds, array $weights = []): array
    {
        $refs = [];
        $planned = [];
        for ($i = 0; $i < $votes; $i++) {
            $key = self::pick($weights === [] ? ['a' => 5, 'b' => 4, 'c' => 2] : $weights);
            // El QR de cada opción se reutiliza mientras esté vigente: como en la sala.
            $refs[$key] ??= (string) $this->requestVote->execute($chapterId, $key, PaymentChannel::CodiQr)->request->codiQrId;
            $planned[$key] = ($planned[$key] ?? 0) + 1;
            $delay = $seconds > 0 ? random_int(0, $seconds * 1000) / 1000 : 0;
            $this->bus->dispatch((new SimulatePaymentJob($refs[$key], null, 1))->delay(now()->addMilliseconds((int) ($delay * 1000))));
        }
        ksort($planned);

        return $planned;
    }

    /** @param array<string, int> $weights */
    private static function pick(array $weights): string
    {
        $total = array_sum($weights);
        $roll = random_int(1, max(1, $total));
        foreach ($weights as $key => $weight) {
            $roll -= $weight;
            if ($roll <= 0) {
                return (string) $key;
            }
        }

        return (string) array_key_first($weights);
    }
}
