# ADR 0003 — Laravel 13 con arquitectura limpia

- Estado: aceptada · 2026-12-08

## Contexto

Arranca y Prende están en Node/TS. Para este proyecto se evaluó Laravel (PHP 8.4 y Laravel 13 ya instalados; experiencia
previa en `laravel/event-driven-backend`). Los casos 11–15 son «experiencias en vivo»: colas, tareas periódicas,
difusión en tiempo real e idempotencia, que Laravel trae de fábrica.

## Decisión

- Backend completo en **Laravel 13** (una sola unidad desplegable). Frontend en React vía Vite (iteración 2).
- **Hexagonal**: `Domain` (PHP puro) ← `Application` (casos de uso + puertos) ← `Infrastructure` / `Http`. El dominio
  no usa Eloquent: los repositorios usan el query builder y devuelven entidades del dominio. Pest `arch()` lo verifica.
- Composición en `TelonServiceProvider` con binding contextual (`when()->needs()->giveConfig()`).
- Escritura con IA en **cola** (`WriteChapterJob`, `ShouldBeUniqueUntilProcessing`): la unicidad se libera al empezar
  para no perder un cierre que ocurra mientras se escribe; la idempotencia real está en el caso de uso.
- El webhook se registra **fuera del grupo `web`** (sin sesión, cookies ni CSRF). Lección: en Laravel 13 el
  middleware CSRF se llama `PreventRequestForgery` y las pruebas lo omiten; la demo de consola detectó el 419.
- Calidad: Pest, PHPStan (Larastan) nivel 8, Pint, husky + commitlint.

## Consecuencias

- Dos ecosistemas en la hackatón (Node y PHP); el adaptador de Pey se portó con sus pruebas como contrato.
- Tiempo real con PHP: Reverb (WebSockets) en la iteración 2; mientras, la bitácora `show_events` permite sondear.
