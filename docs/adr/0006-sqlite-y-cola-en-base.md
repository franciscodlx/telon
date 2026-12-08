# ADR 0006 — SQLite (WAL) y cola en base de datos

- Estado: aceptada · 2026-12-08

## Decisión

SQLite en modo WAL con `BEGIN IMMEDIATE` y `busy_timeout` de 5 s; cola y caché en la misma base (`database`).
Las fechas se guardan como segundos Unix (UTC) en enteros.

## Por qué

Una función en vivo tiene decenas de pagos por minuto, no miles: SQLite sobra, cabe en un volumen del homelab y se
respalda copiando un archivo. `BEGIN IMMEDIATE` serializa escritores y elimina carreras de lectura-escritura.

## Consecuencias

- Una sola instancia de la app (suficiente para la demo). Si se necesitara escalar: Postgres + Redis sin tocar dominio
  ni casos de uso (solo adaptadores).
