# ADR 0016 — Votar con tarjeta: liga de pago de Pey como tercer canal

- Estado: aceptada · 2026-12-08

## Contexto

CoDi requiere que el banco de la persona lo tenga activo y que ella sepa usarlo. En una sala real una parte del
público no podrá votar (el propio equipo lleva días esperando que Pey active CoDi en su cuenta). La experiencia
pierde a quien no tiene CoDi justo en el momento de mayor emoción. Pey ofrece **ligas de pago**
(`POST /payment-link/create`), que se pagan con tarjeta en una página de Pey, y avisa con el webhook
`payment_link.status_updated`.

## Decisión

- **Tercer canal `LINK`** (`PaymentChannel::PaymentLink`), personal como la notificación al celular: una liga por
  voto, se paga una vez y queda marcada (`isPersonal()`). El QR de la pantalla sigue siendo el canal principal.
- **Crear:** `amount` en pesos, `clientReferenceId` = nuestro id del voto, `metadata` igual a la de CoDi,
  `successUrl` = `/v/{función}?voto={id}` (el celular regresa y dice si contó), `backUrl` = `/v/{función}`.
  Ligas de un solo pago (`isMultiplePayments` en su valor por defecto) y sin propina.
- **Webhook:** solo `status: PAID` es un pago (`PROCESSING` y `PARTIAL` se ignoran). Se toma la última
  transacción de `transactions[]`; `clientReferenceId` manda sobre la metadata para casar el voto. El monto es
  `amountBreakdown.base` (lo que recibe el negocio). Igual que con CoDi, **se confirma con `GET /transaction/:id`
  antes de contar** y pasa por el mismo `PaymentApplier`: el libro por `transactionId` hace imposible contar dos veces.
- **Conciliación:** `GET /payment-link/{id}` lista las transacciones de la liga y cada una se confirma por
  separado; solo cuentan las `PAID`. Cualquier estado distinto (incluidos los de tarjeta, como un rechazo) es
  «aún no pagado», ya no un error de formato.
- **Celular:** opción «Con tarjeta (si tu banco no tiene CoDi)». En lugar de redirigir solo (cambio de contexto
  inesperado, WCAG 3.2.2), muestra un botón «Pagar $X con tarjeta» que lleva a la página de Pey. Al regresar con
  `?voto=`, rearma el boleto desde `GET /api/votes/{id}` y anuncia «¡Tu voto contó!».
- **Simulador:** la liga «regresa» a la página de voto y se paga con «Simular pago con tarjeta (demo)», que entrega
  un `payment_link.status_updated` firmado por la misma ruta que producción.

## Consecuencias

- Pey no expira las ligas: alguien puede pagar después de que la votación cerró. Cuenta como **apoyo tardío**
  (igual que un QR pagado tarde), no cambia la decisión ya tomada.
- La conciliación revisa la liga mientras su cobro está vigente (`charge_ttl_seconds` + gracia). Después, el webhook
  la sigue aplicando.
- Pagar con tarjeta tiene comisión: Telón cuenta el monto `base`. Si el negocio absorbe la comisión, el monto
  contado puede ser menor que el precio del voto; el conteo de votos no cambia.
- Las URL de regreso deben ser https: en live, `telon:preflight` ya exige `APP_URL` https.
- No verificado aún contra Pey real: la forma exacta de `GET /payment-link/{id}` (sus `transactions[]`) se leyó de
  la especificación OpenAPI, que no muestra el esquema completo; se aceptan `transactionId` o `id`.
