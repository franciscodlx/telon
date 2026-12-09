# ADR 0012 — Meta Muse como narrador principal (Claude queda como alternativa)

- Estado: aceptada · 2026-12-08 · reemplaza la elección de proveedor del ADR 0005 (el respaldo guionado sigue igual)

## Contexto

El ecosistema del autor ya usa Meta Muse (`ai/muse-mcp-agent`, `ai/voice-agent`, apps de `muse/`), con el mismo
contrato y la misma `MODEL_API_KEY`. Para la demo conviene un solo proveedor, conocido y con la clave a la mano.

## Decisión

- `MuseStoryWriter` (infraestructura) llama a la Meta Model API: `POST {MUSE_BASE_URL}/chat/completions`
  (compatible con OpenAI), modelo `muse-spark-1.3`, `reasoning_effort: low`, `max_completion_tokens` con margen (el
  razonamiento cuenta como salida), `response_format` **json_schema estricto** y un mensaje `developer` con las
  instrucciones. Sin SDK: cliente HTTP de Laravel, timeout de 25 s y reintento solo ante 429/5xx/red.
- Prompt, esquema y validación viven en `StoryPrompt`, **compartido** con `ClaudeStoryWriter`: los dos proveedores
  escriben con las mismas reglas y los evals (ADR 0011) los comparan con la misma vara
  (`composer eval:muse` vs `composer eval:claude`).
- `STORY_WRITER=muse|claude|scripted`. Con `muse` o `claude`, `FallbackStoryWriter` cae al guion si el modelo falla:
  la función nunca se queda en silencio. La pantalla dice «Muse está escribiendo…».
- El dominio y la aplicación no cambian: es otro adaptador del puerto `StoryWriter`.

## Consecuencias

- Sin `MODEL_API_KEY`, el preflight solo avisa y escribe el guion (no truena la función).
- Muse Image podría ilustrar cada panel del mural en el futuro (ADR 0009), con el mismo cliente.

## Medido con Muse real (2026-12-09)

`composer eval:muse` sobre los 9 casos de `evals/narrator.jsonl`:
- **promedio 1.000** (gate ≥ 0.9), con los 11 criterios cumplidos en todos los casos y sin usar el respaldo;
- **latencia de 8.3 s en la mediana y 10.6 s en el p95** (máximo 13 s), dentro del timeout de 25 s;
- en el caso con encargo, Muse lo integró (título «El muelle de los susurros», con el perro en las opciones).

La pantalla muestra «Muse está escribiendo…» mientras tanto: la espera es parte del momento.
