# ADR 0007 — Tiempo real: Reverb + bitácora con secuencia + sondeo

- Estado: aceptada · 2026-12-08

## Contexto

La pantalla grande y los celulares deben ver cada voto en segundos. En una demo en vivo la red del foro falla:
un WebSocket que se cae no puede dejar la pantalla congelada ni mostrar un voto dos veces.

## Decisión

- Cada hecho del dominio se guarda primero en `show_events` (id autoincremental = **secuencia**) y después se
  transmite por **Reverb** en el canal público `funcion.{id}` (`ShouldBroadcastNow`). Si la transmisión falla, el
  hecho ya está guardado.
- `GET /api/shows/{id}` devuelve `lastSequence`, leída **antes** de armar la vista: un hecho que caiga en medio
  llega otra vez (inofensivo), nunca se pierde.
- El navegador (`resources/js/lib/live.ts`) recibe por dos caminos que pasan por el mismo `ingest()`, que descarta
  todo lo que tenga secuencia ≤ la última vista:
  - WebSocket (pusher-js contra Reverb) cuando hay conexión; al reconectar pide `/events?after=N`;
  - sondeo de `/events?after=N` cada 2 s sin WebSocket, y cada 15 s aunque lo haya (por si se perdió uno).
- Tras cada hecho nuevo se vuelve a pedir la vista completa: el servidor es la fuente de verdad, los eventos solo
  disparan avisos (aviso en pantalla, voz, lector de pantalla).
- La configuración pública de Reverb (`REVERB_PUBLIC_*`) se inyecta en la página al servirla: una sola imagen sirve
  para local y homelab, sin recompilar el frontend.

## Consecuencias

- Sin Reverb (`BROADCAST_CONNECTION` distinto de `reverb`) la app funciona igual, sondeando. Las pruebas E2E cubren
  los dos caminos (`e2e/tiempo-real.spec.ts` corta el WebSocket con `routeWebSocket`).
- Un proceso más (`reverb:start`, puerto 7272) en `composer dev` y en el despliegue.
- Canal público: los eventos no llevan datos personales (el celular se guarda enmascarado y no se transmite).
