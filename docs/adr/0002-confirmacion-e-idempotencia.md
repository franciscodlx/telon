# ADR 0002 — Confirmación en el servidor e idempotencia en tres capas

- Estado: aceptada · 2026-12-08 (portada de Arranca ADR 0002/0008)

## Contexto

Pey reintenta webhooks; un QR de CoDi lo pagan muchas personas; el banco puede tardar o un webhook perderse.

## Decisión

1. **Firma**: Standard Webhooks sobre el cuerpo crudo, ventana de 5 min, varias firmas (rotación).
2. **Confirmación**: antes de contar, `GET /transaction/{id}` en Pey (`PEY_CONFIRM_WITH_PROVIDER=true`). Se cuenta el
   **monto base** que reporta Pey, no el del webhook. Si aún no está `PAID` → `503` para que Pey reintente, sin
   registrar la entrega.
3. **Idempotencia**: bandeja por `webhook-id`, libro de cargos con PK `transactionId` (`INSERT OR IGNORE`), capítulo
   único por (función, número). Todo dentro de una transacción `BEGIN IMMEDIATE`.
4. **Conciliación**: cada 30 s (y con «Conciliar ahora») se consulta a Pey por cobros recientes y se aplica lo pagado
   por el **mismo** `PaymentApplier`. Gane quien gane (webhook o conciliación), el voto cuenta una vez.
5. **Efectos después del commit**: publicar a pantallas y encolar la escritura ocurre solo si la transacción confirmó.

## Consecuencias

- El endpoint responde 2xx también a duplicados e ignorados: Pey deja de reintentar.
- Crear cobros (`POST /codi/*`) nunca se reintenta automáticamente: Pey no ofrece llave de idempotencia.
