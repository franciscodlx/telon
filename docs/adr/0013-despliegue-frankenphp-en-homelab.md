# ADR 0013 — Despliegue: una imagen FrankenPHP, cuatro roles, detrás del túnel del homelab

- Estado: aceptada · 2026-12-08

## Decisión

- **Una imagen** (`Dockerfile`, multi-etapa: Vite → Composer sin dev → `dunglas/frankenphp` PHP 8.4, usuario sin
  privilegios, opcache sin revalidar). El mismo binario corre cuatro servicios en `deploy/compose.yaml`:
  `web` (FrankenPHP/Caddy), `worker` (cola en base), `scheduler` (cierre por tiempo y conciliación) y `reverb`.
- **Un solo puerto público**, `127.0.0.1:7270`: Caddy sirve Laravel y hace proxy de `/app/*` (WebSocket del público)
  a Reverb. La API de eventos de Reverb (`/apps/*`) no se publica; Laravel le habla por la red interna.
  `REVERB_ALLOWED_ORIGINS` limita el origen del WebSocket.
- **Arranque seguro:** `telon:preflight` corre antes de migrar y **falla** en live si falta `PEY_API_KEY`, si el
  secreto no empieza con `whsec_`, si `ADMIN_TOKEN` tiene menos de 16 caracteres o si `APP_URL` no es https. Nunca
  imprime valores. Reverb, cola y scheduler esperan a que `web` esté sana (migraciones hechas).
- **SQLite en un volumen** compartido por web, worker y scheduler (mismo host; WAL + `BEGIN IMMEDIATE`, ADR 0006).
- **Detrás de Cloudflare:** `trustProxies('*')` (el contenedor solo escucha en 127.0.0.1) para que el límite de
  votos use la IP real de cada persona; errores de Pey como **424**, no 502/504 (Cloudflare los reemplaza por su
  página y se pierde el mensaje).
- `deploy/deploy.sh` copia las fuentes y construye en nitro-lab; `deploy/smoke.sh` verifica sin mover dinero.
  La ruta del túnel se publica en el panel de Cloudflare (como Arranca y Prende).

## Consecuencias

- Una sola instancia (suficiente para una función en vivo). Escalar = Postgres + Redis + `REVERB_SCALING_ENABLED`,
  sin tocar dominio ni aplicación.
- CI en el hub `ci/github-franciscodlx` (`callers/telon`): PHP, web, E2E con Reverb, imagen y gitleaks.
