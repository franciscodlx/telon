# ADR 0001 — Caso: «La historia que paga el público»

- Estado: aceptada · 2026-12-08

## Contexto

El reto ofrece cinco experiencias en vivo (11 historia, 12 mural, 13 música, 14 robot por turno, 15 fábrica de
encargos con IA). Pide empezar con «una pantalla, un cobro y una acción que se pueda comprobar», confirmar en el
servidor y no cumplir dos veces el mismo cargo.

## Decisión

Construir el caso **11** como eje: el público vota pagando y Claude escribe el siguiente capítulo.

- Es el caso más legible para un jurado en 30 segundos: pagas → el conteo cambia → la historia toma tu camino.
- Usa IA de forma visible pero acotada: el público **elige** entre opciones que propuso el modelo; nunca escribe
  texto que llegue al modelo (sin inyección de prompts ni moderación en vivo).
- Los casos 12 (mural: cada capítulo ilustrado) y 13 (música según la opción líder y lo recaudado) se montan como
  capas sobre los mismos eventos en la iteración 3, sin tocar el núcleo de cobro.
- Descartados como eje: 14 (requiere hardware; Prende ya cubre «máquina que se activa»), 15 (flujo largo, menos
  espectacular en vivo).

Reglas del dominio:

- Ganador: más dinero → más votos → orden de la opción. Sin votos gana «a» (el autor decide).
- Cierre por **meta** (una opción junta X), **tiempo** o **a mano**. Cerrar es idempotente.
- Pago tardío (después del cierre): se registra como **apoyo** (es dinero real) pero no cambia la decisión.

## Consecuencias

- La decisión del capítulo depende solo de pagos confirmados en el libro; la pantalla puede reconstruirse siempre.
- El voto cuesta lo mismo para todos (precio por función); «más dinero» = más personas o más pagos.
