# ADR 0011 — Evals deterministas del narrador

- Estado: aceptada · 2026-12-08

## Decisión

- Dataset fijo `evals/narrator.jsonl`: inicios, capítulos intermedios (con la opción elegida, incluso rara) y finales
  de varias historias.
- `NarratorScorer` (capa de aplicación, PHP puro) califica 10 criterios que pide el prompt o la función en vivo:
  estructura (3 opciones o ninguna en el final), opciones ≤ 60 caracteres y distintas, 80–160 palabras, título ≤ 6
  palabras, continuidad con la opción elegida, español, apto para todo público, palabras exigidas por el caso y que
  no haya sido el respaldo.
- `php artisan telon:eval-narrator` corre el escritor **principal sin respaldo** (para medir sus fallas reales),
  reporta puntaje por caso, p50/p95 de latencia y un JSON en `storage/evals/`, y falla bajo `--min-score` (0.9).
- Gate en CI con el narrador guionado (gratis); con `--writer=claude` (`composer eval:claude`) solo a mano: cuesta.

## Por qué no LLM-como-juez (todavía)

Los criterios críticos para una función en vivo son verificables sin otro modelo, baratos y reproducibles. Un juez
de calidad narrativa (coherencia, suspenso) puede sumarse después con `ai/agent-evals`.

## Consecuencias

- El narrador de respaldo se alargó a 90–140 palabras: también es lo que la sala oye cuando Claude falla.
