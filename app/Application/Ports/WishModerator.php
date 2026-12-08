<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\Wish;

/** Revisa un encargo ANTES de cobrarlo: si no es apto para la sala, no se emite ningún cargo. */
interface WishModerator
{
    public function review(Wish $wish, string $storyTitle, string $premise): WishReview;
}
