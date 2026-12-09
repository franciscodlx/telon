# Arquitectura de Telón

Arquitectura limpia (hexagonal) dentro de Laravel 13. Las dependencias apuntan hacia adentro y **lo verifican
pruebas de arquitectura de Pest** (`tests/Unit/ArchTest.php`):

```
app/Domain          PHP puro: Show, Chapter, Money, StoryOption, PaymentRequest, PaymentChannel (QR, celular,
                    liga de pago), Wish (encargo), Phone, eventos. Sin Laravel.
app/Application     Casos de uso + puertos (interfaces) + evals. Solo depende del dominio.
app/Infrastructure  Adaptadores: Pey (HTTP, simulador, Standard Webhooks, observador de salud), persistencia
                    (query builder), narradores (Muse, Claude, guion, respaldo; prompt común en StoryPrompt),
                    ilustradores (Muse Image, cartel SVG), moderadores de encargos (Muse, lista, respaldo),
                    colas, eventos/transmisión, reloj, ids, salud de servicios (caché).
app/Http            Controladores delgados, Form Requests, middleware (operador con límite de intentos, CSP).
app/Console         telon:demo, telon:preflight, telon:audit, telon:eval-narrator.
resources/js        Web React (ADR 0008): pages/ (Home, Operator, Stage, Vote, Mural), components/, lib/live.ts
                    (tiempo real, ADR 0007), lib/speech.ts (narración con subtítulos), lib/music*.ts,
                    lib/mural.ts, lib/presenter.ts (proyector), lib/stats.ts.
app/Providers/TelonServiceProvider   Raíz de composición: único lugar que elige adaptadores.
```

## Flujo de un voto

1. `RequestVote` emite el cobro por uno de tres canales (ADR 0016): QR CoDi reutilizable por opción, notificación
   CoDi a un celular o **liga de pago con tarjeta** (`clientReferenceId` = id del voto, regresa a
   `/v/{función}?voto={id}`). Lleva `metadata = {paymentRequestId, chapterId, optionKey}`, que Pey devuelve en el
   webhook. Si trae **encargo** (ADR 0017), primero lo valida el dominio y lo modera Muse, **antes de cobrar**; el
   precio es N votos.
2. Pey llama `POST /webhooks/pey`. `HandlePaymentNotification`:
   verifica la firma sobre el cuerpo crudo → deduplica por `webhook-id` (las reentregas suman `repeats`) →
   **confirma con `GET /transaction/{id}`** → en una transacción, `PaymentApplier` registra el cargo en el libro
   (llave: `transactionId`), suma el voto y, si trae encargo, emite `WishPaid`. Los avisos `codi.qr.*`,
   `codi.pn.*` y `payment_link.status_updated` (solo `PAID`) entran por el mismo camino.
3. Si una opción alcanza la meta, el capítulo cierra en la misma transacción (`VotingClosed`).
4. **Después del commit**, `AfterCommit` publica los hechos (bitácora `show_events` + broadcast) y encola
   `WriteChapterJob`, que llama al narrador fuera de la petición.
5. `WriteNextChapter` es idempotente: si ya existe el capítulo (llave única función+número) no hace nada. Le pasa
   al narrador el **primer encargo pagado de la opción ganadora**, que queda en `chapters.wish`.
6. `IllustrateChapterJob` (cola `illustrations`, menor prioridad) ilustra el capítulo sin bloquear la historia.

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
`withoutOverlapping`. La conciliación pregunta por QR (`/transaction/codi/qr/{id}`), por notificación
(`/transaction/{id}`) y por liga (`/payment-link/{id}`, cada transacción confirmada aparte). Las fechas se guardan
como segundos Unix en UTC.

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
| Escenario | `/f/{id}` | Pantalla grande: capítulo con ilustración, QR CoDi por opción, conteo en vivo, encargos en juego, voz + subtítulos, música, modo proyector |
| Voto | `/v/{id}` | Celular: leer o escuchar, elegir, pagar (CoDi al celular, QR o tarjeta), encargo opcional, «tu voto contó», historia final para compartir |
| Mural | `/m/{id}` | Mural colectivo en vivo (ADR 0009) |

## Capas del reto (ADR 0009–0011)

- **Mural (12):** `GetMural` lee el libro de cargos (`PaymentLedger::listForShow`) → semilla por cargo → la web pinta
  figuras deterministas (`lib/mural.ts`). Sale del mismo libro idempotente: un duplicado no pinta dos veces.
- **Música (13):** solo en el navegador. `lib/music.ts` (reglas puras: puntera → modo, dinero → tempo/intensidad,
  urgencia) + `lib/music-engine.ts` (Web Audio). Se describe en texto.
- **Evals:** `app/Application/Evals/NarratorScorer` + `telon:eval-narrator` sobre `evals/narrator.jsonl`.


## Iteraciones 4–11 (ADR 0012–0020)

- **IA con respaldo (0012, 0014, 0017):** Muse narra (`MuseStoryWriter`), ilustra (`MuseChapterIllustrator`) y modera
  encargos (`MuseWishModerator`), siempre con `json_schema` estricto. Cada uno tiene un adaptador sin red y un
  decorador de respaldo que anota la falla en `ServiceHealth` («Estado de los servicios» del operador).
- **Despliegue (0013, 0015):** imagen FrankenPHP con 4 roles (web, workers ×2 con colas `default,illustrations`,
  scheduler y Reverb detrás de Caddy en el mismo puerto), `telon:preflight`, `deploy/smoke.sh` sin dinero, carga con
  k6 (`deploy/load/run.sh`) y `telon:audit`, que cruza banco, libro y pantallas.
- **Números de la función (0018):** `GetShowStats` lee el libro (`statsForShow`) y la bandeja (`duplicatesForShow`).
- **Seguridad (0019, [`SEGURIDAD.md`](SEGURIDAD.md)):**
  - CORS solo para `APP_URL`;
  - `TelonServiceProvider::voteLimits`: por IP, por encargo y por celular, este último con llave HMAC;
  - límite de intentos del token de operador;
  - tope de tamaño en los webhooks;
  - CSP en las pantallas.
- **Sala (0020):** `GetLinkPreview` (Open Graph) y `usePresenter` (pantalla completa, Wake Lock, atajos apagables).
