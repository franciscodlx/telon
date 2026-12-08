# ADR 0014 — Ilustraciones con Muse Image y un escenario que se explica cuando falta CoDi

- Estado: aceptada · 2026-12-08

## Contexto

Mientras Pey activa CoDi en la cuenta, cualquier cobro real responde «API key does not have CoDi enabled». La
pantalla insistía cada 5 s con un error genérico y el operador no sabía qué pasaba. Además, el escenario era solo
texto y la sala lo ve de lejos.

## Decisión

**Ilustraciones (caso 11 + 12):**
- Puerto `ChapterIllustrator` con dos adaptadores: `MuseChapterIllustrator` (Muse Image `muse-image-1.0`, 16:9,
  `b64_json`, razonamiento bajo, estilo fijo de «escenografía de papel recortado» para que todo parezca la misma obra,
  sin texto ni personas reales) y `ScriptedChapterIllustrator` (cartel SVG generativo, sin red: desarrollo y E2E).
  `ILLUSTRATOR=muse|scripted|none`.
- `IllustrateChapter` corre en la cola tras `ChapterOpened`, es idempotente (no paga dos imágenes por capítulo) y
  **nunca bloquea la historia**: si falla, el capítulo sigue sin imagen y queda anotado. Al terminar publica
  `ChapterIllustrated` y las pantallas la muestran: arriba del capítulo (escenario y celular) y como fondo tenue de
  su panel en el mural, donde el público «pinta encima».
- Las imágenes viven en el volumen (`ILLUSTRATIONS_PATH`) y se sirven en `/media/chapters/{id}` con caché larga; los
  SVG con CSP `default-src 'none'; sandbox`. El id se valida: sin rutas.
- El prompt usa solo texto del narrador (título y primeras frases), nunca texto del público.

**Pey sin CoDi y estado de los servicios:**
- `PaymentProviderError::kind()` distingue `codi_not_enabled`, `rejected` (4xx → 424) y `unavailable` (5xx/red →
  503 con `Retry-After`).
- `ObservedPaymentGateway` (decorador) y `FallbackStoryWriter` anotan el último resultado en `ServiceHealth`
  (caché). El operador ve «Estado de los servicios» (`GET /api/operator/health`) con un aviso claro si CoDi no está
  activo; la pantalla dice «CoDi aún no está activo» y reintenta cada minuto, no cada 5 s.

**Ensayo sin CoDi:** «Público simulado» (`POST /api/simulator/crowd`, solo operador y solo simulador) reparte N
pagos entre las opciones a lo largo de unos segundos por la ruta real (QR → webhook firmado → voto → mural, música).

## Consecuencias

- Una imagen por capítulo con Muse cuesta; `ILLUSTRATOR=scripted` o `none` lo evita.
- El escenario reacomoda: a la izquierda la escena (ilustración + texto), a la derecha todo lo de votar.
