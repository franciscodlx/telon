# CLAUDE.md — Telón

Hackatón México 2026, caso 11 «La historia que paga el público»: cada pago CoDi (API de Pey) es un voto y Muse (Meta)
escribe el siguiente capítulo. Guía: `README.md`. Arquitectura: `docs/ARCHITECTURE.md`. Decisiones: `docs/adr/`.

## Reglas del proyecto

- **Nunca `git commit` ni `git push`**: el usuario hace los commits. Al cerrar cada iteración, entrega el mensaje (Conventional Commits, en español) y cómo probar.
- **Secretos:** `.env` en la raíz (`PEY_API_KEY`, `PEY_WEBHOOK_SECRET`, `ADMIN_TOKEN`, `ANTHROPIC_API_KEY`). No lo leas ni imprimas valores; si necesitas comprobarlo, revisa solo que la variable exista o su longitud.
- **Dinero real:** `PEY_MODE=live` cobra de verdad (Pey no tiene sandbox). No ejecutes cobros live sin que el usuario lo pida. Para todo lo demás usa el simulador.
- **Capas (ADR 0003):** `app/Domain` (PHP puro) ← `app/Application` (casos de uso + puertos) ← `app/Infrastructure` | `app/Http` | `app/Console`. Estas carpetas están aprobadas; no metas Eloquent ni facades en Domain/Application. `tests/Unit/ArchTest.php` lo hace cumplir.
- **Dinero en centavos** (`Money`) en el dominio; a pesos solo en los bordes (Pey, HTTP).
- **Idempotencia (ADR 0002):** cualquier efecto nuevo de un pago va en `PaymentApplier` (lo usan webhook y conciliación), dentro de la `UnitOfWork`; publicar y encolar solo vía `AfterCommit`.
- **Webhooks** en `routes/webhooks.php`, fuera del grupo `web` (sin CSRF/sesión). Las pruebas omiten CSRF: valida a mano con `composer demo` o HTTP real.
- Composición solo en `app/Providers/TelonServiceProvider.php`.
- **Narrador** (ADR 0012): Muse por defecto (`MuseStoryWriter`), Claude como alternativa; prompt, esquema y validación compartidos en `StoryPrompt`. Si cambias el prompt, el modelo o el guion, corre `composer eval` (y `eval:muse`/`eval:claude` solo si el usuario lo pide: cuestan). El mural sale del libro de cargos (ADR 0009); la música son reglas puras en `lib/music.ts` (ADR 0010).
- **Servicios externos** (ADR 0014): los resultados de Pey, narrador e ilustrador se anotan en `ServiceHealth`; un fallo de ilustración nunca bloquea la historia. Errores de Pey: `PaymentProviderError::kind()` (424 rechazo/`CODI_NOT_ENABLED`, 503 caído); nunca 502/504.
- **Rutas en caché** (producción corre `php artisan optimize`): nada de lógica en el callback `then:` de `bootstrap/app.php` salvo registrar rutas; limitadores y demás van en `TelonServiceProvider::boot()` (ADR 0015).
- **Web** en `resources/js` (React + TS estricto, ADR 0008): accesibilidad verificada con axe en E2E; opciones por letra + figura + color, nunca solo color. Tiempo real (ADR 0007): todo hecho nuevo va por `EventPublisher` (bitácora con secuencia + Reverb); el navegador deduplica por secuencia.

- **Producción** (ADR 0013, `docs/DESPLIEGUE.md`): `deploy/deploy.sh` y `--sync-env` solo si el usuario lo pide; `deploy/smoke.sh` es de solo lectura y se puede correr. El `.env` LOCAL puede estar en `PEY_MODE=live`: no corras `composer dev`/`demo` contra Pey real sin confirmarlo.

## Comandos

- `composer check` (Pint + PHPStan nivel 8 + Pest) · `npm run check` (+ TypeScript + Vitest) · `npm run e2e` (Playwright + axe, :7279) · `composer eval` (evals del narrador) · `deploy/load/run.sh` (carga + `telon:audit`, Docker) · `composer demo` · `composer dev` (app :7270 + cola + scheduler + Reverb :7272 + Vite :7271).
- Pruebas puntuales: `php artisan test --compact --filter=...`.
