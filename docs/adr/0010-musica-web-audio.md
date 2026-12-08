# ADR 0010 — Música que responde al dinero con Web Audio (caso 13)

- Estado: aceptada · 2026-12-08

## Decisión

Música generativa en el navegador del escenario, sin archivos de audio ni servicios externos:
- **reglas puras** (`resources/js/lib/music.ts`, con pruebas): la opción que va ganando elige el modo (A pentatónica
  mayor brillante, B menor tensa, C dórica juguetona); el dinero de la puntera frente a la meta (o 20 votos sin
  meta) sube el tempo de 76 a 140 pulsos y la intensidad (filtro, platillos); los últimos 15 s aceleran; escribiendo
  suena a suspenso; el final, a cierre;
- **motor** (`music-engine.ts`): secuenciador con planeación anticipada sobre el reloj del `AudioContext`; cada voto
  es una campanita más aguda con más dinero; al cerrar, una fanfarria.
- Se activa con un botón (los navegadores exigen un gesto) y tiene control de volumen.

## Accesibilidad

La música también se **describe en texto** en el escenario («Música va ganando C, dórica y juguetona, 95 pulsos por
minuto»): quien no oye recibe la misma información. Sin región viva para no saturar el lector de pantalla.

## Consecuencias

- Cero dependencias nuevas. Las pruebas E2E verifican que la música sigue a la puntera (por su descripción); el
  sonido en sí se valida de oído en el ensayo.
