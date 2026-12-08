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
        // scripted: sin red, determinista · claude: Claude escribe (con respaldo guionado si falla).
        'writer' => env('STORY_WRITER', 'scripted'),
        'model' => env('STORY_MODEL', 'claude-opus-5-5'),
        // Esfuerzo bajo: en vivo importa la latencia; la calidad se mide con ensayos.
        'effort' => env('STORY_EFFORT', 'low'),
        'timeout_seconds' => (float) env('STORY_TIMEOUT_SECONDS', 25),
    ],
];
