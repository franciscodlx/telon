# ADR 0004 — Simulador de Pey persistente

- Estado: aceptada · 2026-12-08

## Contexto

Pey no tiene sandbox: probar con la API real cobra dinero. En PHP no hay memoria compartida entre peticiones, así que
el simulador en memoria de Arranca no sirve tal cual.

## Decisión

- `PeySimulator` implementa el mismo puerto `PaymentGateway` y guarda su estado en tablas `sim_charges` y
  `sim_transactions`. «Pagar» firma el webhook con el mismo secreto y lo **entrega al endpoint real**.
- La entrega es un puerto (`WebhookDelivery`): HTTP en tiempo de ejecución (desde la cola, para que `php artisan serve`
  no se bloquee llamándose a sí mismo), kernel en pruebas y en `telon:demo`.
- `deliveries` permite simular duplicados (>1) y webhooks perdidos (0, que solo la conciliación encuentra).
- En modo `live`, `/api/simulator/payments` responde 404.

## Consecuencias

- Las pruebas recorren verificación, deduplicación, confirmación y conciliación igual que producción.
- El secreto de desarrollo vive en el código y **no protege dinero**; en `live` el secreto real es obligatorio.
