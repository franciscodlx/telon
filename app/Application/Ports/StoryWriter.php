<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Application\Errors\StoryWritingFailed;

interface StoryWriter
{
    /** @throws StoryWritingFailed */
    public function write(StoryBrief $brief): WrittenChapter;
}
