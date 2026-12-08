<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Providers\TelonServiceProvider;
use Illuminate\Console\Command;
use Illuminate\Database\ConnectionInterface;

/**
 * Revisión antes de abrir la función (la corre el contenedor al arrancar): falla rápido si falta
 * algo que en vivo costaría dinero o la demo. Nunca imprime valores, solo qué falta.
 */
final class Preflight extends Command
{
    protected $signature = 'telon:preflight';

    protected $description = 'Verifica la configuración antes de arrancar (sin imprimir secretos)';

    public function handle(ConnectionInterface $db): int
    {
        $live = TelonServiceProvider::isLive();
        $writer = (string) config('telon.story.writer');
        $checks = [
            ['APP_KEY definida', (string) config('app.key') !== '', true],
            ['ADMIN_TOKEN de 16+ caracteres', mb_strlen((string) config('telon.admin_token')) >= 16, true],
            ['Base de datos accesible', self::dbReachable($db), true],
            ['PEY_API_KEY (modo live)', ! $live || (string) config('telon.pey.api_key') !== '', true],
            ['PEY_WEBHOOK_SECRET con prefijo whsec_ (modo live)', ! $live || str_starts_with((string) config('telon.pey.webhook_secret'), 'whsec_'), true],
            ['APP_URL con https (modo live)', ! $live || str_starts_with((string) config('app.url'), 'https://'), true],
            // El narrador tiene respaldo: sin clave la función sigue, solo con el guion. Es aviso, no error.
            ['MODEL_API_KEY para Muse', $writer !== 'muse' || (string) config('telon.story.muse.api_key') !== '', false],
            ['ANTHROPIC_API_KEY para Claude', $writer !== 'claude' || (string) config('telon.story.api_key') !== '', false],
            ['Reverb para tiempo real (si no, las pantallas sondean)', config('broadcasting.default') === 'reverb', false],
        ];

        $failed = false;
        foreach ($checks as [$label, $ok, $required]) {
            $this->line(($ok ? '  ✓ ' : ($required ? '  ✗ ' : '  ! ')).$label);
            $failed = $failed || (! $ok && $required);
        }
        $this->line(sprintf('  Pey: %s · narrador: %s', $live ? 'LIVE (dinero real)' : 'simulador', $writer));

        if ($failed) {
            $this->error('Configuración incompleta: revisa el .env del servidor.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private static function dbReachable(ConnectionInterface $db): bool
    {
        try {
            $db->select('select 1');

            return true;
        } catch (\Throwable) {
            return false;
        }
    }
}
