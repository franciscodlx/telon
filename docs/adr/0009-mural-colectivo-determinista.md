# ADR 0009 — Mural colectivo determinista (caso 12)

- Estado: aceptada · 2026-12-08

## Decisión

El mural lo pinta **el dinero del público**, no una IA de imágenes:
- cada cargo del libro (`charges`) es una figura en el panel de su capítulo, con la forma de su opción
  (● A, ▲ B, ■ C), tamaño por monto (raíz cuadrada, con tope) y lugar/rotación desde una **semilla**;
- la semilla es `sha256("telon-mural|" + transactionId)` truncado: el `transactionId` no sale del servidor y
  todas las pantallas pintan exactamente el mismo mural (PRNG mulberry32 en `resources/js/lib/mural.ts`);
- los apoyos que llegan después del cierre se pintan tenues y dorados;
- `GET /api/shows/{id}/mural` (`GetMural`) agrupa por capítulo; la pantalla `/m/{id}` lo muestra en vivo y el
  escenario lo enseña al final junto con la historia.

## Por qué

- Hace visible que **cada pago cuenta**, y que cuenta **una sola vez**: el mural sale del mismo libro idempotente
  (ADR 0002), así que un webhook duplicado no pinta dos figuras.
- Sin costo por imagen, sin latencia, sin riesgo de contenido inapropiado en vivo, y funciona sin red externa.

## Consecuencias

- Cada panel es un SVG con texto alternativo que cuenta lo que muestra («3 trazos (1 círculo de A, 2 triángulos de
  B). Ganó B.»): el mural también se «ve» con lector de pantalla.
- La rotación se calcula en la geometría (no con `transform`), para que la animación CSS no la altere.
- Ilustraciones generadas por IA por capítulo quedan como posible mejora, encima de este mural (no en su lugar).
