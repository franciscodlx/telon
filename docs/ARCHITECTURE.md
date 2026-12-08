# Arquitectura de Telón

Arquitectura limpia (hexagonal) dentro de Laravel 13. Las dependencias apuntan hacia adentro y **lo verifican
pruebas de arquitectura de Pest** (`tests/Unit/ArchTest.php`):

```
app/Domain          PHP puro: Show, Chapter, Money, StoryOption, PaymentRequest, eventos. Sin Laravel.
app/Application     Casos de uso + puertos (interfaces). Solo depende del dominio.
app/Infrastructure  Adaptadores: Pey (HTTP, simulador, Standard Webhooks), persistencia (query builder),
                    narradores (Claude, guion, respaldo), cola, eventos/transmisión, reloj, ids.
app/Http            Controladores delgados, Form Requests, middleware de operador.
app/Console         Comando telon:demo.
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
