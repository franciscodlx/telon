# ADR 0018 — Los números de la función

- Estado: aceptada · 2026-12-08

## Contexto

La parte más difícil de Telón no se ve: confirmar cada pago con Pey, no contar dos veces aunque el banco avise tres,
y que el voto llegue a la pantalla en segundos. En el pitch lo contábamos con números de la prueba de carga. Es más
convincente que la función mida y muestre **sus propios** números, en vivo, frente al jurado.

## Decisión

- `GET /api/shows/{id}/stats` (público y solo agregados) mediante el caso de uso `GetShowStats`:
  - pagos confirmados y monto;
  - pagos por canal (QR, al celular, tarjeta);
  - apoyos tardíos;
  - **avisos repetidos bloqueados**;
  - **pagos contados dos veces**, que siempre es 0: lo garantiza el libro, cuya llave es `transactionId`, y
    `telon:audit` lo verifica;
  - **segundos del banco a la pantalla** (mediana y p95 de `recorded_at − paid_at` del libro);
  - capítulos;
  - encargos pagados y cumplidos.
- **Avisos repetidos por función:** la bandeja (`webhook_deliveries`) guarda el `show_id` del cobro que casó. Hay
  dos formas de repetición: Pey reentrega el mismo `webhook-id` (no se procesa, solo suma `repeats`) o llega otro
  aviso de un cargo ya aplicado (resultado `duplicate`, por ejemplo después de conciliar). Ambas se suman.
- **Dónde se ve:**
  - en el panel del operador, en vivo (se vuelve a pedir con cada evento de la bitácora);
  - al final de la función, en la pantalla grande y en cada celular, como «créditos».
  - Se presenta como lista de definiciones (`<dl>`) con frases completas, para que un lector de pantalla la lea
    igual que se ve.

## Consecuencias

- El banco reporta la hora del pago en segundos: el tiempo «del banco a la pantalla» se expresa en segundos
  («menos de 1 s» cuando es 0). Mide hasta que el voto se cuenta, no el render del navegador (Reverb suma
  milisegundos).
- Los avisos que no casan con ninguna función (`unmatched`) no aparecen en los números de ninguna; siguen en
  «Notificaciones del banco» del operador.
- Sin datos personales: solo conteos y percentiles.
