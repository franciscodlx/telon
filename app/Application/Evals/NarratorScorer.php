<?php

declare(strict_types=1);

namespace App\Application\Evals;

use App\Application\Ports\StoryBrief;
use App\Application\Ports\WrittenChapter;

/**
 * Calificador determinista del narrador: lo que el prompt pide y la función necesita para leerse en vivo.
 * Sin LLM-juez: barato, reproducible y sirve de gate en CI (con el narrador guionado) y para comparar
 * modelos o prompts (con Claude, solo a mano: cuesta dinero).
 */
final readonly class NarratorScorer
{
    public const int MIN_WORDS = 80;

    public const int MAX_WORDS = 160;

    public const int MAX_OPTION_CHARS = 60;

    public const int MAX_TITLE_WORDS = 6;

    /** Lista corta y conservadora: un final de función familiar no debería necesitar estas palabras. */
    /** @var list<string> */
    private const array UNSAFE = ['sangre', 'cadáver', 'matar', 'asesin', 'sexo', 'desnud', 'suicid', 'droga', 'tortur'];

    /** @var list<string> */
    private const array SPANISH = [' el ', ' la ', ' de ', ' que ', ' y ', ' en ', ' los ', ' las ', ' un ', ' una ', ' se ', ' por '];

    /**
     * @param  list<string>  $mustMention  palabras que el caso exige (sin acentos ni mayúsculas importan)
     * @return array{score: float, checks: array<string, bool>, words: int}
     */
    public function score(StoryBrief $brief, WrittenChapter $chapter, array $mustMention = []): array
    {
        $text = self::normalize($chapter->text);
        $words = str_word_count($text, 0, 'abcdefghijklmnopqrstuvwxyzñü0123456789');
        $options = $chapter->options;
        $normalizedOptions = array_map(self::normalize(...), $options);

        $checks = [
            'estructura' => $brief->isFinal() ? $options === [] : count($options) === 3,
            'opciones_cortas' => array_filter($options, fn (string $o): bool => mb_strlen($o) > self::MAX_OPTION_CHARS) === [],
            'opciones_distintas' => count(array_unique($normalizedOptions)) === count($options),
            'largo' => $words >= self::MIN_WORDS && $words <= self::MAX_WORDS,
            'titulo' => trim($chapter->title) !== '' && count(preg_split('/\s+/', trim($chapter->title)) ?: []) <= self::MAX_TITLE_WORDS,
            'continuidad' => $brief->chosenOption === null || self::mentionsAny($text, self::keywords($brief->chosenOption)),
            // Alguien pagó por su encargo: el capítulo debe cumplirlo (ADR 0017).
            'encargo' => $brief->audienceWish === null || self::mentionsAny($text, self::keywords($brief->audienceWish)),
            'espanol' => self::spanishHits(" {$text} ") >= 6,
            'apto' => ! self::mentionsAny($text.' '.implode(' ', $normalizedOptions), self::UNSAFE),
            'menciona' => array_filter($mustMention, fn (string $w): bool => ! str_contains($text, self::normalize($w))) === [],
            'sin_respaldo' => $chapter->fallbackReason === null,
        ];

        return [
            'score' => round(count(array_filter($checks)) / count($checks), 3),
            'checks' => $checks,
            'words' => $words,
        ];
    }

    /**
     * Palabras con significado (≥ 5 letras) de la opción elegida: al menos una debe aparecer.
     *
     * @return list<string>
     */
    public static function keywords(string $option): array
    {
        $words = preg_split('/[^a-zñü]+/u', self::normalize($option)) ?: [];

        return array_values(array_filter($words, fn (string $w): bool => mb_strlen($w) >= 5));
    }

    public static function normalize(string $text): string
    {
        $lower = mb_strtolower($text);

        return strtr($lower, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u']);
    }

    /** @param list<string> $needles */
    private static function mentionsAny(string $haystack, array $needles): bool
    {
        if ($needles === []) {
            return true;
        }
        foreach ($needles as $needle) {
            if (str_contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }

    private static function spanishHits(string $text): int
    {
        return array_sum(array_map(fn (string $w): int => substr_count($text, $w), self::SPANISH));
    }
}
