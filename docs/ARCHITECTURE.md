# Arquitectura de Telón

Arquitectura limpia (hexagonal) dentro de Laravel 13. Las dependencias apuntan hacia adentro y **lo verifican
pruebas de arquitectura de Pest** (`tests/Unit/ArchTest.php`):

```
app/Domain          PHP puro: Show, Chapter, Money, StoryOption, PaymentRequest, eventos. Sin Laravel.
app/Application     Casos de uso + puertos (interfaces). Solo depende del dominio.
app/Infrastructure  Adaptadores: Pey (HTTP, simulador, Standard Webhooks), persistencia (query builder),
                    narradores (Muse, Claude, guion, respaldo; prompt común en StoryPrompt), cola, eventos/transmisión, reloj, ids.
app/Http            Controladores delgados, Form Requests, middleware de operador.
app/Console         Comando telon:demo.
resources/js        Web React (ADR 0008): pages/ (Home, Operator, Stage, Vote), components/, lib/live.ts
                    (tiempo real, ADR 0007), lib/speech.ts (narración con subtítulos).
app/Providers/TelonServiceProvider   Raíz de composición: único lugar que elige adaptadores.
```

## Flujo de un voto

1. `RequestVote` emite un cobro CoDi (QR reutilizable por opción, o notificación a un celular) con
   `metadata = {paymentRequestId, chapterId, optionKey}`; Pey la devuelve en el webhook.
2. Pey llama `POST /webhooks/pey`. `HandlePaymentNotification`:
   verifica la firma sobre el cuerpo crudo → deduplica por `webhook-id` → **confirma con `GET /transaction/{id}`**
   → en una transacción, `PaymentApplier` registra el cargo en el libro (llave: `transactionId`) y suma el voto.
3. Si una opción alcanza la meta, el capítulo cierra en la misma transacción (`VotingClosed`).
4. **Después del commit**, `AfterCommit` publica los hechos (bitácora `show_events` + broadcast) y encola
   `WriteChapterJob`, que llama al narrador fuera de la petición.
5. `WriteNextChapter` es idempotente: si ya existe el capítulo (llave única función+número) no hace nada.

## Idempotencia (ADR 0002)

| Capa | Mecanismo |
|---|---|
| Entrega | `webhook_deliveries.delivery_id` (PK) + re-chequeo dentro de la transacción |
| Cargo | `charges.transaction_id` (PK) con `INSERT OR IGNORE`; webhook y conciliación pasan por el mismo `PaymentApplier` |
| Capítulo | `chapters (show_id, number)` único + `Chapter::close()` idempotente |

SQLite corre en WAL con `BEGIN IMMEDIATE`: los escritores se forman en fila y no hay lecturas obsoletas dentro
de una transacción.

## Tiempo

El scheduler (`schedule:work`) corre `CloseDueVotings` cada 5 s y `ReconcilePayments` cada 30 s, ambos con
`withoutOverlapping`. Las fechas se guardan como segundos Unix en UTC.

## Pantallas y tiempo real (ADR 0007, 0008)

```
 PaymentApplier ─ eventos ─▶ AfterCommit ─▶ LaravelEventPublisher ─┬─ show_events (secuencia)
                                                                  └─ Reverb canal funcion.{id}
 navegador: useShowLive ── WebSocket ──┐
                         └─ /events?after=N (2 s sin WS · 15 s con WS)
                                       └─▶ ingest(): descarta secuencias vistas ─▶ GET /api/shows/{id}
```

| Pantalla | Ruta | Para quién |
|---|---|---|
| Portada | `/` | Qué es y cómo se juega |
| Operador | `/operador` | Crear funciones, cerrar votación, reintentar escritura, conciliar, notificaciones del banco |
| Escenario | `/f/{id}` | Pantalla grande: capítulo, QR CoDi por opción, conteo en vivo, voz + subtítulos |
| Voto | `/v/{id}` | Celular: leer/escuchar, elegir, cobro CoDi al celular, «tu voto contó» |
| Mural | `/m/{id}` | Mural colectivo en vivo (ADR 0009) |

## Capas del reto (ADR 0009–0011)

- **Mural (12):** `GetMural` lee el libro de cargos (`PaymentLedger::listForShow`) → semilla por cargo → la web pinta
  figuras deterministas (`lib/mural.ts`). Sale del mismo libro idempotente: un duplicado no pinta dos veces.
- **Música (13):** solo en el navegador. `lib/music.ts` (reglas puras: puntera → modo, dinero → tempo/intensidad,
  urgencia) + `lib/music-engine.ts` (Web Audio). Se describe en texto.
- **Evals:** `app/Application/Evals/NarratorScorer` + `telon:eval-narrator` sobre `evals/narrator.jsonl`.

