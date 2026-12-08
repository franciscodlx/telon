import type { MuralPanel, MuralStroke, OptionKey } from '../api';
import { optionIdentity } from './options';

export interface Shape {
  kind: 'circle' | 'triangle' | 'square';
  option: OptionKey;
  late: boolean;
  x: number;
  y: number;
  size: number;
  rotation: number;
  opacity: number;
}

/** PRNG determinista (mulberry32): la misma semilla pinta lo mismo en todas las pantallas. */
export function rng(seed: number): () => number {
  let a = seed >>> 0;
  return () => {
    a = (a + 0x6d2b79f5) >>> 0;
    let t = a;
    t = Math.imul(t ^ (t >>> 15), t | 1);
    t ^= t + Math.imul(t ^ (t >>> 7), t | 61);
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
  };
}

const KIND: Record<OptionKey, Shape['kind']> = { a: 'circle', b: 'triangle', c: 'square' };

/** Tamaño por monto (raíz: $100 no tapa el panel) dentro de un lienzo de 100×100. */
export const sizeFor = (amountCents: number): number =>
  Math.min(20, Math.max(5, 5 + 3 * Math.sqrt(amountCents / 500)));

/**
 * Vértices del triángulo o cuadrado ya rotados (la rotación va en la geometría, no en un
 * atributo transform: así la animación CSS no la altera). Cabe en un círculo de radio size/2.
 */
export function polygonPoints(shape: Shape): string {
  const sides = shape.kind === 'triangle' ? 3 : 4;
  const r = shape.size / 2;
  const base = (shape.rotation * Math.PI) / 180;
  return Array.from({ length: sides }, (_, i) => {
    const a = base + (i * 2 * Math.PI) / sides;
    return `${(shape.x + r * Math.cos(a)).toFixed(2)},${(shape.y + r * Math.sin(a)).toFixed(2)}`;
  }).join(' ');
}

/** Cada pago es una figura con la forma de su opción (●A ▲B ■C), tamaño por monto y lugar por semilla. */
export function shapeFor(stroke: MuralStroke): Shape {
  const next = rng(stroke.seed);
  const size = sizeFor(stroke.amountCents);
  const margin = size / 2 + 2;
  return {
    kind: KIND[stroke.optionKey],
    option: stroke.optionKey,
    late: stroke.late,
    x: margin + next() * (100 - 2 * margin),
    y: margin + next() * (100 - 2 * margin),
    size,
    rotation: Math.round(next() * 360),
    opacity: stroke.late ? 0.45 : 0.7 + next() * 0.25,
  };
}

/** Texto alternativo del panel: lo que muestra, contado. */
export function panelSummary(panel: MuralPanel): string {
  const count: Record<OptionKey, number> = { a: 0, b: 0, c: 0 };
  for (const s of panel.strokes) count[s.optionKey] += 1;
  const n = panel.strokes.length;
  const head = `${panel.isFinal ? 'Final' : `Capítulo ${panel.number}`}, «${panel.title}»`;
  if (n === 0) return `${head}: aún sin trazos.`;
  const parts = (Object.keys(count) as OptionKey[])
    .filter((k) => count[k] > 0)
    .map((k) => `${count[k]} ${optionIdentity[k].shapeName}${count[k] === 1 ? '' : 's'} de ${optionIdentity[k].letter}`);
  const won = panel.decided ? ` Ganó ${optionIdentity[panel.decided].letter}.` : '';
  return `${head}: ${n} ${n === 1 ? 'trazo' : 'trazos'} (${parts.join(', ')}).${won}`;
}
