import { describe, expect, it } from 'vitest';
import type { MuralPanel } from '../api';
import { panelSummary, polygonPoints, rng, shapeFor, sizeFor } from './mural';

describe('mural', () => {
  it('la misma semilla pinta lo mismo', () => {
    const s = { seed: 123456, optionKey: 'b' as const, amountCents: 1000, late: false };
    expect(shapeFor(s)).toEqual(shapeFor(s));
    expect(shapeFor({ ...s, seed: 99 })).not.toEqual(shapeFor(s));
  });

  it('la forma sale de la opción y queda dentro del lienzo', () => {
    for (let seed = 0; seed < 200; seed++) {
      const shape = shapeFor({ seed, optionKey: 'c', amountCents: 50000, late: false });
      expect(shape.kind).toBe('square');
      expect(shape.x - shape.size / 2).toBeGreaterThanOrEqual(0);
      expect(shape.x + shape.size / 2).toBeLessThanOrEqual(100);
      expect(shape.y + shape.size / 2).toBeLessThanOrEqual(100);
    }
  });

  it('más dinero, figura más grande, con tope', () => {
    expect(sizeFor(1000)).toBeGreaterThan(sizeFor(500));
    expect(sizeFor(10_000_000)).toBe(20);
  });

  it('los vértices rotados no salen del lienzo', () => {
    for (let seed = 0; seed < 300; seed++) {
      for (const optionKey of ['b', 'c'] as const) {
        const pts = polygonPoints(shapeFor({ seed, optionKey, amountCents: 100_000, late: false }))
          .split(' ')
          .flatMap((p) => p.split(',').map(Number));
        for (const v of pts) {
          expect(v).toBeGreaterThanOrEqual(0);
          expect(v).toBeLessThanOrEqual(100);
        }
      }
    }
  });

  it('el apoyo tardío se pinta tenue', () => {
    expect(shapeFor({ seed: 1, optionKey: 'a', amountCents: 500, late: true }).opacity).toBe(0.45);
  });

  it('PRNG en [0, 1)', () => {
    const next = rng(42);
    for (let i = 0; i < 1000; i++) {
      const v = next();
      expect(v).toBeGreaterThanOrEqual(0);
      expect(v).toBeLessThan(1);
    }
  });

  it('describe el panel en texto', () => {
    const panel: MuralPanel = {
      chapterId: 'c1',
      number: 1,
      title: 'Se levanta el telón',
      isFinal: false,
      decided: 'b',
      illustrated: false,
      strokes: [
        { seed: 1, optionKey: 'a', amountCents: 500, late: false },
        { seed: 2, optionKey: 'b', amountCents: 500, late: false },
        { seed: 3, optionKey: 'b', amountCents: 500, late: false },
      ],
    };
    expect(panelSummary(panel)).toBe(
      'Capítulo 1, «Se levanta el telón»: 3 trazos (1 círculo de A, 2 triángulos de B). Ganó B.',
    );
    expect(panelSummary({ ...panel, strokes: [] })).toBe('Capítulo 1, «Se levanta el telón»: aún sin trazos.');
  });
});
