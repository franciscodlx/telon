<?php

/*
| Configuración de Telón. Los secretos viven SOLO en .env (nunca en git):
|   PEY_API_KEY, PEY_WEBHOOK_SECRET, ADMIN_TOKEN, ANTHROPIC_API_KEY.
*/
return [

    // Quien conduce la función usa este token (Authorization: Bearer ...) para crear y cerrar votaciones.
    'admin_token' => env('ADMIN_TOKEN'),

    'pey' => [
        // simulator: sin dinero real (por defecto) · live: API real de Pey, cobra de verdad.
        'mode' => env('PEY_MODE', 'simulator'),
        'base_url' => env('PEY_BASE_URL', 'https://api.pey.mx'),
        'api_key' => env('PEY_API_KEY'),
        // whsec_... que muestra el portal de Pey UNA vez al crear el webhook. El simulador usa uno de desarrollo.
        'webhook_secret' => env('PEY_WEBHOOK_SECRET'),
        'webhook_tolerance_seconds' => (int) env('PEY_WEBHOOK_TOLERANCE_SECONDS', 300),
        // Re-consultar la transacción en Pey antes de contar el voto (ADR 0002).
        'confirm_with_provider' => (bool) env('PEY_CONFIRM_WITH_PROVIDER', true),
        'timeout_seconds' => (int) env('PEY_TIMEOUT_SECONDS', 10),
        // Vigencia de cada cobro (QR o notificación).
        'charge_ttl_seconds' => (int) env('PEY_CHARGE_TTL_SECONDS', 900),
        // Margen después de expirar en que la conciliación todavía pregunta (el banco puede tardar).
        'reconcile_grace_seconds' => (int) env('PEY_RECONCILE_GRACE_SECONDS', 600),
    ],

    'story' => [
        // muse: Meta Muse escribe (recomendado) · claude: alternativa · scripted: sin red, determinista.
        // Con muse o claude, si el modelo falla escribe el guion de respaldo: la función no se detiene.
        'writer' => env('STORY_WRITER', 'scripted'),
        'timeout_seconds' => (float) env('STORY_TIMEOUT_SECONDS', 25),

        'muse' => [
            'api_key' => env('MODEL_API_KEY'),
            'base_url' => env('MUSE_BASE_URL', 'https://api.meta.ai/v1'),
            'model' => env('MUSE_CHAT_MODEL', 'muse-spark-1.3'),
            // Esfuerzo bajo: en vivo importa la latencia; la calidad se mide con los evals.
            'reasoning_effort' => env('MUSE_REASONING_EFFORT', 'low'),
        ],

        // Alternativa: Claude (SDK oficial).
        'model' => env('STORY_MODEL', 'claude-opus-5-5'),
        // Solo se usa para saber si está configurada (el SDK la lee del entorno).
        'api_key' => env('ANTHROPIC_API_KEY'),
        'effort' => env('STORY_EFFORT', 'low'),
    ],

    // Encargos del público (ADR 0017): idea corta pagada junto con el voto; se cumple si su opción gana.
    // moderator: muse (revisa con IA, respaldo guionado si falla) · scripted: lista sin red · none: sin encargos.
    'wishes' => [
        'moderator' => env('WISH_MODERATOR', 'scripted'),
        'price_multiplier' => (int) env('WISH_PRICE_MULTIPLIER', 3),
        'timeout_seconds' => (float) env('WISH_MODERATOR_TIMEOUT_SECONDS', 8),
        // Encargos por IP y minuto: cada uno es una llamada a Muse.
        'rate_per_minute' => (int) env('WISH_RATE_PER_MINUTE', 10),
    ],

    // Notificaciones de cobro al mismo celular cada 10 minutos (evita inundar el teléfono de otra persona).
    'push_per_phone_per_10_minutes' => (int) env('TELON_PUSH_PER_PHONE', 3),

    // Intentos fallidos del token de operador por IP y minuto antes de bloquear (fuerza bruta).
    'admin_failures_per_minute' => (int) env('TELON_ADMIN_FAILURES_PER_MINUTE', 10),

    // Tamaño máximo del cuerpo de un webhook (los de Pey pesan menos de 2 KB).
    'webhook_max_bytes' => (int) env('TELON_WEBHOOK_MAX_BYTES', 65536),

    // Límite de cobros que un mismo IP puede pedir por minuto (en un foro muchos celulares comparten red).
    'vote_rate_per_minute' => (int) env('TELON_VOTE_RATE_PER_MINUTE', 60),

    // A dónde se conecta el NAVEGADOR para recibir eventos en vivo (Reverb). Si BROADCAST_CONNECTION
    // no es reverb, las pantallas sondean /api/shows/{id}/events.
    'realtime' => [
        'key' => env('REVERB_APP_KEY'),
        'host' => env('REVERB_PUBLIC_HOST', env('REVERB_HOST', 'localhost')),
        'port' => (int) env('REVERB_PUBLIC_PORT', env('REVERB_PORT', 443)),
        'scheme' => env('REVERB_PUBLIC_SCHEME', env('REVERB_SCHEME', 'https')),
    ],

    // Ilustración de cada capítulo (también fondo del mural). muse: Muse Image (cuesta por imagen) ·
    // scripted: cartel SVG generativo, sin red · none: sin ilustraciones. Si falla, sigue sin imagen.
    'illustrations' => [
        'driver' => env('ILLUSTRATOR', 'none'),
        'path' => env('ILLUSTRATIONS_PATH', storage_path('app/illustrations')),
        'muse_model' => env('MUSE_IMAGE_MODEL', 'muse-image-1.0'),
        'timeout_seconds' => (float) env('ILLUSTRATOR_TIMEOUT_SECONDS', 60),
    ],
];
