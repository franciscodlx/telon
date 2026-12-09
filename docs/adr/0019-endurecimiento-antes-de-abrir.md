# ADR 0019 — Endurecimiento antes de abrir al público

- Estado: aceptada · 2026-12-08

## Contexto

Telón es una página pública que **emite cobros reales**: cualquiera con la liga puede pedir un QR, una liga de pago
o una notificación de cobro a un número de celular. Antes de la demo revisamos el modelo de amenazas
([`docs/SEGURIDAD.md`](../SEGURIDAD.md)), auditamos dependencias y buscamos secretos en el historial de git.

## Decisión

- **CORS propio** (`config/cors.php`): solo el origen de `APP_URL`, `GET`/`POST`, sin credenciales. Antes respondía
  `*`, así que una página ajena podía hacer que el navegador de sus visitantes pidiera cobros en Telón.
- **Límites al pedir un cobro** (`TelonServiceProvider::voteLimits`, un `Limit` por regla):
  - `TELON_VOTE_RATE_PER_MINUTE` (60) por IP. Es alto a propósito, porque en un foro muchos celulares comparten red.
  - `WISH_RATE_PER_MINUTE` (10) encargos por IP, porque cada uno es una llamada a Muse.
  - `TELON_PUSH_PER_PHONE` (3) notificaciones **al mismo celular** cada 10 minutos, para que nadie pueda inundar de
    cobros el teléfono de otra persona. La llave es un HMAC del número con `APP_KEY`, así que el número no queda en
    la caché.
- **Token de operador:** ya se comparaba en tiempo constante. Ahora, tras `TELON_ADMIN_FAILURES_PER_MINUTE` (10)
  intentos fallidos por IP, responde 429 con `Retry-After`. El token vive en `sessionStorage`, no en una cookie, y la
  CSP (ADR 0015) limita su exposición a XSS.
- **Webhooks:** un cuerpo de más de `TELON_WEBHOOK_MAX_BYTES` (64 KB) recibe 413 sin verificar la firma, en Laravel
  y en Caddy (`request_body max_size`). Los avisos de Pey pesan menos de 2 KB.
- **Verificado sin cambios:**
  - `composer audit` y `npm audit`, sin hallazgos;
  - en el historial de git solo aparecen el secreto de desarrollo del simulador y el vector de prueba oficial de
    Standard Webhooks;
  - el simulador responde 404 en live;
  - la API de Reverb (`/apps/*`) no se publica.

## Consecuencias

- Los límites viven en la caché de Laravel (base de datos); si se reinicia el servidor, se reinician los contadores.
- Las pruebas E2E y de carga reutilizan números de celular, así que elevan `TELON_PUSH_PER_PHONE` en su propio
  entorno (`e2e/serve.sh`, `deploy/load/run.sh`), nunca en producción.
- CORS no detiene a quien llama la API desde su propio programa: por eso los límites por IP y por celular están en
  el servidor.
