import type { ShowStats } from '../api';

const plural = (n: number, one: string, many: string) => `${n.toLocaleString('es-MX')} ${n === 1 ? one : many}`;

/** Tiempo del banco a la pantalla, dicho para personas: el banco reporta en segundos. */
export function secondsLabel(s: number | null): string {
  if (s === null) return 'sin pagos aún';
  if (s < 1) return 'menos de 1 s';
  return `${s.toLocaleString('es-MX')} s`;
}

/** Filas de «Los números de la función»: término y valor, listas para una lista de definiciones. */
export function statRows(s: ShowStats): Array<[string, string]> {
  const channels = [
    s.byChannel.qr && plural(s.byChannel.qr, 'QR', 'QR'),
    s.byChannel.push && plural(s.byChannel.push, 'al celular', 'al celular'),
    s.byChannel.link && plural(s.byChannel.link, 'con tarjeta', 'con tarjeta'),
  ].filter(Boolean);
  return [
    ['Pagos confirmados con Pey', `${plural(s.payments, 'pago', 'pagos')} · ${s.raisedLabel}`],
    ['Cómo pagó la sala', channels.length ? channels.join(' · ') : 'sin pagos aún'],
    ['Avisos repetidos del banco', `${plural(s.duplicatesBlocked, 'bloqueado', 'bloqueados')} · ${plural(s.countedTwice, 'pago contado dos veces', 'pagos contados dos veces')}`],
    ['Del banco a la pantalla', `${secondsLabel(s.secondsToCount.p50)} (mediana) · ${secondsLabel(s.secondsToCount.p95)} (p95)`],
    ['Encargos', `${plural(s.wishesPaid, 'pagado', 'pagados')} · ${plural(s.wishesFulfilled, 'cumplido', 'cumplidos')}`],
    ['Capítulos', plural(s.chapters, 'capítulo', 'capítulos')],
  ];
}
