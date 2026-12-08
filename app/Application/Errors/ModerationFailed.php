<?php

declare(strict_types=1);

namespace App\Application\Errors;

/** El moderador de encargos no pudo decidir (red, formato). Decide el respaldo guionado. */
final class ModerationFailed extends \RuntimeException {}
