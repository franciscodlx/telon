<?php

use App\Application\UseCases\CloseDueVotings;
use App\Application\UseCases\ReconcilePayments;
use Illuminate\Support\Facades\Schedule;

/*
| Requiere `php artisan schedule:work` (o el contenedor scheduler) corriendo.
*/

// Cierra las votaciones cuyo tiempo venció.
Schedule::call(fn (CloseDueVotings $close) => $close->execute())
    ->name('telon:close-due-votings')
    ->everyFiveSeconds()
    ->withoutOverlapping(1);

// Red de seguridad del webhook: pregunta a Pey por pagos sin aviso (ADR 0002).
Schedule::call(fn (ReconcilePayments $reconcile) => $reconcile->execute())
    ->name('telon:reconcile-payments')
    ->everyThirtySeconds()
    ->withoutOverlapping(2);
