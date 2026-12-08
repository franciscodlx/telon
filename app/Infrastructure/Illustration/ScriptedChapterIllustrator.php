<?php

declare(strict_types=1);

namespace App\Infrastructure\Illustration;

use App\Application\Ports\ChapterIllustrator;
use App\Application\Ports\Illustration;
use App\Application\Ports\IllustrationBrief;

/**
 * Cartel generativo en SVG, sin red ni costo: para desarrollo, pruebas y como respaldo visual.
 * Colores y formas salen del título (mismo capítulo, mismo cartel).
 */
final readonly class ScriptedChapterIllustrator implements ChapterIllustrator
{
    public function illustrate(IllustrationBrief $brief): Illustration
    {
        $seed = crc32($brief->showTitle.'|'.$brief->number.'|'.$brief->title);
        $hue = $seed % 360;
        $hue2 = ($hue + 40 + ($seed >> 9) % 80) % 360;
        $shapes = '';
        for ($i = 0; $i < 7; $i++) {
            $x = 200 + (($seed >> ($i * 3)) % 1200);
            $y = 150 + (($seed >> ($i * 2 + 1)) % 500);
            $r = 40 + (($seed >> $i) % 120);
            $shapes .= "<circle cx=\"{$x}\" cy=\"{$y}\" r=\"{$r}\" fill=\"hsl({$hue2} 70% 70% / 0.18)\"/>";
        }
        $title = htmlspecialchars($brief->title, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $label = $brief->isFinal ? 'FINAL' : "CAPÍTULO {$brief->number}";

        $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1600 900" role="img" aria-label="{$title}">
<defs><linearGradient id="g" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="hsl({$hue} 45% 22%)"/><stop offset="1" stop-color="hsl({$hue2} 50% 10%)"/></linearGradient>
<radialGradient id="l" cx="0.5" cy="0.35" r="0.6"><stop offset="0" stop-color="hsl(45 90% 75% / 0.45)"/><stop offset="1" stop-color="hsl(45 90% 75% / 0)"/></radialGradient></defs>
<rect width="1600" height="900" fill="url(#g)"/><rect width="1600" height="900" fill="url(#l)"/>{$shapes}
<path d="M0 0h260c-40 220-10 600 60 900H0z" fill="hsl(355 65% 32%)"/><path d="M1600 0h-260c40 220 10 600-60 900h320z" fill="hsl(355 65% 32%)"/>
<rect y="820" width="1600" height="80" fill="hsl(30 35% 18%)"/>
<text x="800" y="400" text-anchor="middle" font-family="Georgia, serif" font-size="34" letter-spacing="8" fill="hsl(45 80% 70%)">{$label}</text>
<text x="800" y="500" text-anchor="middle" font-family="Georgia, serif" font-size="84" fill="#fff">{$title}</text>
</svg>
SVG;

        return new Illustration($svg, 'image/svg+xml');
    }
}
