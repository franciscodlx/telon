<?php

declare(strict_types=1);

namespace App\Domain;

/** Una de las salidas posibles del capítulo, por la que el público vota pagando. */
final readonly class StoryOption
{
    public const array KEYS = ['a', 'b', 'c'];

    public const int MAX_LABEL = 90;

    public function __construct(public string $key, public string $label)
    {
        if (! in_array($key, self::KEYS, true)) {
            throw new DomainError("Opción desconocida: {$key}");
        }
        $length = mb_strlen(trim($label));
        if ($length === 0 || $length > self::MAX_LABEL) {
            throw new DomainError('La opción debe tener entre 1 y '.self::MAX_LABEL.' caracteres');
        }
    }

    /**
     * @param  list<string>  $labels
     * @return list<self>
     */
    public static function fromLabels(array $labels): array
    {
        if (count($labels) > count(self::KEYS)) {
            throw new DomainError('Máximo '.count(self::KEYS).' opciones por capítulo');
        }
        $options = [];
        foreach ($labels as $i => $label) {
            $options[] = new self(self::KEYS[$i], trim($label));
        }

        return $options;
    }

    /** @return array{key: string, label: string} */
    public function toArray(): array
    {
        return ['key' => $this->key, 'label' => $this->label];
    }
}
