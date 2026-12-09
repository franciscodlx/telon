# Guion de la demo en vivo (3 minutos)

> Reto «Experiencias para una demo en vivo» · caso 11 «La historia que paga el público» (+ 12 mural, 13 música).

## Antes (T-60 min)

- [ ] `deploy/smoke.sh` en verde, incluida la **ruta de voto viva**.
- [ ] Operador → **Estado de los servicios**: Pey ✓ (CoDi activo), Narrador Muse ✓, Ilustraciones ✓, WebSocket.
- [ ] Ensayo de $1 hecho hoy (`docs/DESPLIEGUE.md` §6) y en Webhook Logs de Pey: `200 applied`.
- [ ] Función de la demo creada: 3 capítulos, voto de **$10** (o $1 si la sala es de jueces), **sin tiempo** (cierras tú)
      o meta de $50. Que Muse ya haya escrito el capítulo 1 y su ilustración.
- [ ] Proyector a 1920×1080 con `/f/{id}` en **Pantalla completa** (botón o tecla `F`). La pantalla ya no se apaga
      sola (Wake Lock); si el navegador no lo soporta, desactiva el ahorro de energía. Audio del proyector conectado.
- [ ] En el escenario: **Activar narración** y **Activar música** (un clic, o las teclas `N` y `M`).
- [ ] Laptop del operador con `/operador?funcion={id}` y el token cargado. Celular propio con la app del banco.
- [ ] Hotspot del celular listo como internet de respaldo.
- [ ] Comparte la liga `/v/{id}` en un chat de prueba: debe verse con título, premisa e ilustración.

## El guion

| Tiempo | Qué pasa en pantalla | Qué dices |
| --- | --- | --- |
| 0:00 | Escenario: título, ilustración, capítulo 1 narrado por voz con subtítulos | «¿Y si la historia la escribiera quien paga? Esta noche ustedes deciden cómo sigue, y cada voto es un pago CoDi real.» |
| 0:25 | Tres QR, uno por opción (●A ▲B ■C) | «Abran la app de su banco, escaneen la opción que quieran: $10. Sin app ni registro: CoDi.» |
| 0:40 | Avisos «Voto de $10 para B», barras subiendo, campanitas, la música cambia de modo con la puntera, el mural se llena de figuras | «Cada pago lo confirma nuestro servidor con Pey antes de contar. Si el banco manda el aviso dos veces, cuenta una.» |
| 1:10 | Un celular vota B **con encargo**: «que aparezca un perro astronauta» → la pantalla lo anuncia en «Encargos en juego» | «¿Quieren más que votar? Paguen un encargo. Muse lo revisa antes de cobrar, y si su opción gana, la historia lo cumple.» |
| 1:30 | Operador: **Cerrar votación ahora** (o llega la meta). Fanfarria. «La sala eligió B…» | «Ganó la B. Ahora Muse, el modelo de Meta, escribe el siguiente capítulo siguiendo su decisión.» |
| 1:45 | «Muse está escribiendo el capítulo 2…» → aparece con «Encargo del público», se narra; luego su ilustración | «Si Muse fallara, un narrador de respaldo toma la palabra: la función nunca se queda en silencio.» |
| 2:10 | Operador: **Los números de la función** (pagos por canal, avisos repetidos bloqueados, 0 contados dos veces, segundos del banco a la pantalla) | «Estos números son de esta función, ahora mismo. Y en carga: 1,051 pagos en 30 s con avisos repetidos, cada uno contó exactamente una vez, auditado.» |
| 2:30 | Celular: «¡Tu voto por B contó!», letra grande, «Escuchar capítulo» | «Accesible: letra + figura + color, voz y subtítulos, tamaño de letra, teclado y lector de pantalla (WCAG 2.2 AA).» |
| 2:45 | Celular al final: la historia completa + el mural, **Compartir la historia** | «Y al final, cada quien se lleva la historia que pagó.» |

## Plan B

| Si pasa esto | Haz esto | Lo que ve la sala |
| --- | --- | --- |
| CoDi aún no activo en Pey | Demo en una copia local en simulador (`PEY_MODE=simulator composer dev`) + **Público simulado** («Soltar al público»); di que es el mismo código y la misma ruta (QR → webhook firmado → voto) | La experiencia completa, con «demo» en los botones |
| Se cae el internet del lugar | Hotspot del celular en la laptop del proyector | Nada: la pantalla se reconecta y se pone al día con la bitácora |
| El WebSocket está bloqueado (red del lugar) | Nada: la pantalla sondea cada 2 s sola («Actualizando cada 2 s») | Igual, con 1–2 s de retraso |
| Alguien no tiene CoDi | Que vote desde el celular con **«Con tarjeta»** (liga de pago de Pey) | Su voto aparece igual que uno CoDi |
| Muse tarda al revisar un encargo | Nada: a los 8 s decide la lista guionada | El encargo pasa (o se rechaza con una razón amable) |
| Un pago no aparece | Operador → **Conciliar con Pey** (también corre sola cada 30 s) | El voto aparece en segundos |
| Muse tarda o falla | Nada: escribe el guion de respaldo; «Reintentar escritura» si hiciera falta | Un capítulo, siempre |
| Muse Image falla | Nada: el capítulo sigue sin imagen | Texto y mural sin fondo |
| El proyector no tiene audio | Subtítulos y la música descrita en texto ya están en pantalla | Lo mismo, en texto |

## Números para el jurado

- 229 pruebas Pest (dominio, webhooks con el vector oficial, idempotencia, arquitectura), 31 Vitest, 54 Playwright con
  axe en claro/oscuro, escritorio/celular.
- Muse real: narrador con **1.000 en los evals** (9 casos × 11 criterios, ~8 s por capítulo) y moderación de
  encargos con **8 de 8 aciertos** (2.6–5.5 s).
- Carga (`deploy/load/run.sh`, imagen de producción): **1,051 pagos en 30 s** con avisos duplicados y 400 pantallas
  sondeando: 0 errores, p95 de lectura 220 ms, `telon:audit` sin un solo pago perdido ni contado dos veces.
- Encargos del público (caso 15): Muse modera antes de cobrar; si la opción gana, la historia lo cumple.
- Tres formas de pagar (QR CoDi, cobro al celular, tarjeta por liga de pago): nadie se queda sin votar.
- Tres capas de idempotencia (bandeja `webhook-id`, libro por `transactionId`, capítulo único por número),
  confirmación con `GET /transaction` antes de contar, conciliación cada 30 s.
