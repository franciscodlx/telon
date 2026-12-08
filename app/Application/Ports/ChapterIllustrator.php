<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Application\Errors\IllustrationFailed;

interface ChapterIllustrator
{
    /** @throws IllustrationFailed */
    public function illustrate(IllustrationBrief $brief): Illustration;
}
