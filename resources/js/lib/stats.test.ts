import { describe, expect, it } from 'vitest';
import type { ShowStats } from '../api';
import { secondsLabel, statRows } from './stats';

const stats: ShowStats = {
  payments: 1051,
  raisedCents: 1051000,
  raisedLabel: '$10,510.00 MXN',
  byChannel: { qr: 900, push: 150, link: 1 },
  lateSupport: 0,
  duplicatesBlocked: 1240,
  countedTwice: 0,
  secondsToCount: { p50: 0, p95: 2 },
  chapters: 3,
  wishesPaid: 1,
  wishesFulfilled: 1,
};

describe('los números de la función', () => {
  it('se leen como frases, con miles y plurales en español', () => {
    const rows = Object.fromEntries(statRows(stats));
    expect(rows['Pagos confirmados con Pey']).toBe('1,051 pagos · $10,510.00 MXN');
    expect(rows['Cómo pagó la sala']).toBe('900 QR · 150 al celular · 1 con tarjeta');
    expect(rows['Avisos repetidos del banco']).toBe('1,240 bloqueados · 0 pagos contados dos veces');
    expect(rows['Del banco a la pantalla']).toBe('menos de 1 s (mediana) · 2 s (p95)');
    expect(rows['Encargos']).toBe('1 pagado · 1 cumplido');
  });

  it('sin pagos no inventa tiempos ni canales', () => {
    const rows = Object.fromEntries(
      statRows({ ...stats, payments: 0, byChannel: { qr: 0, push: 0, link: 0 }, secondsToCount: { p50: null, p95: null } }),
    );
    expect(rows['Cómo pagó la sala']).toBe('sin pagos aún');
    expect(secondsLabel(null)).toBe('sin pagos aún');
  });
});
