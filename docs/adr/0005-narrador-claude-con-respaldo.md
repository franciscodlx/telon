# ADR 0005 — Narrador con Claude y respaldo guionado

- Estado: aceptada · 2026-12-08

## Decisión

- `ClaudeStoryWriter` usa el **SDK oficial de PHP** (`anthropic-ai/sdk`) con `claude-opus-5-5`, **salida
  estructurada** (JSON Schema: título, texto, opciones), esfuerzo `low` (latencia en vivo) y **fallback del lado del
  servidor** (`fallbacks: "default"`) si el modelo declina.
- El prompt pide 90–140 palabras para leer en voz alta, apto para todo público y 3 opciones de ≤ 60 caracteres.
  Se valida la respuesta (≥ 2 opciones, ninguna vacía; en el final, sin opciones).
- `FallbackStoryWriter`: si Claude falla, falla la red o tarda más de 25 s, escribe `ScriptedStoryWriter` y se publica
  `ChapterWritingDelayed` (sin detalles internos). **El show debe continuar.**
- `STORY_WRITER=scripted` por defecto: pruebas y ensayos sin red ni costo.

## Consecuencias

- La latencia de un capítulo queda acotada por el timeout; la pantalla muestra «escribiendo…» mientras tanto.
- Calidad del texto: se medirá con evals en la iteración 3 (`ai/agent-evals`).
