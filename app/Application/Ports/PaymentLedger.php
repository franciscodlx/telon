<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\Money;

/** Libro de cargos aplicados. Su llave es el transactionId de Pey: un cargo cuenta una sola vez. */
interface PaymentLedger
{
    /** true si se registró; false si ese cargo ya estaba aplicado. */
    public function recordOnce(LedgerEntry $entry): bool;

    public function totalForShow(string $showId): Money;

    public function countForShow(string $showId): int;

    /**
     * Cargos de la función en el orden en que se registraron (para el mural).
     *
     * @return list<LedgerEntry>
     */
    public function listForShow(string $showId): array;
}
