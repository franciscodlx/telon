# ADR 0015 — Ensayo general: prueba de carga, auditoría de consistencia y CSP

- Estado: aceptada · 2026-12-08

## Decisión

- **Prueba de carga reproducible** (`deploy/load/run.sh`): la imagen y el compose de producción en simulador, con
  4 workers entregando webhooks firmados en paralelo (2–3 entregas por cargo, como los reintentos de Pey), y k6 en
  Docker con modelo abierto (tasa constante): pagos por QR, cobros al celular y cientos de pantallas sondeando.
  Umbrales: 0 % de errores, p95 de lectura < 300 ms, de voto y pago < 500 ms.
- **`telon:audit`**: después de la carga (o de la demo) cruza banco ↔ libro ↔ pantallas: cada pago del simulador
  está en el libro, cada cargo emitió exactamente un «voto contado» o «apoyo tardío», ningún capítulo se abrió
  dos veces. Solo conteos.
- **CSP** en las pantallas (`ContentSecurityPolicy`): `script-src 'self'`, `connect-src` solo propio + el
  WebSocket de Reverb, `img-src 'self' data:` (QR), `frame-ancestors 'none'`. Un E2E recorre todas las pantallas
  (WebSocket, música, ilustraciones) y falla ante cualquier violación.
- **Colas:** las ilustraciones van a la cola `illustrations` (menor prioridad) y producción corre 2 workers con
  `--queue=default,illustrations`: una imagen lenta nunca retrasa un capítulo. `retry_after` (200 s) supera el
  timeout más largo, para que un job lento no se entregue dos veces (imagen pagada doble).

## Lo que encontró el ensayo (y ya está corregido)

1. **Bug de producción:** el limitador `votes` se definía en el callback `then:` de las rutas, que **no corre con
   las rutas en caché** (`php artisan optimize` en la imagen). En `telon.franciscodlx.dev` cada voto respondía
   500. Ahora vive en `TelonServiceProvider::boot()`; una prueba arranca la app con rutas en caché y el smoke
   verifica la ruta de voto sin crear cobros (capítulo inexistente → 404).
2. **Carrera al crear la carpeta de ilustraciones** entre procesos: un error de disco tumbaba la creación de la
   función. Ahora la creación tolera la carrera, la escritura usa temporales únicos y cualquier falla del almacén
   es «ilustración fallida» (la historia sigue).

## Consecuencias

- El margen medido (≈35 pagos/s con 400 pantallas) está muy por encima de una sala de hackatón.
- `deploy/smoke.sh` ahora cubre la ruta de voto; correrlo después de cada despliegue.
