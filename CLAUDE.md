# CLAUDE.md — Telón

Hackatón México 2026, caso 11 «La historia que paga el público»: cada pago CoDi (API de Pey) es un voto y Claude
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

## Comandos

- `composer check` (Pint + PHPStan nivel 8 + Pest) · `composer demo` (función completa en el simulador) · `composer dev` (servidor :7270 + cola + scheduler, con concurrently).
- Pruebas puntuales: `php artisan test --compact --filter=...`.
