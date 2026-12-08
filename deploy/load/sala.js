// k6: una sala en vivo. Modelo abierto (tasa constante de llegadas): si el sistema se atora, se ve como
// latencia e iteraciones perdidas, no como «menos carga».
//   - pagos:     escanean el QR de una opción y pagan; el «banco» entrega cada webhook 2 veces (reintento)
//   - celulares: piden el cobro a su celular y lo pagan; 3 entregas por cargo
//   - publico:   pantallas y celulares sin WebSocket sondeando la función cada 2 s
import http from 'k6/http';
import { check, sleep } from 'k6';

const BASE = __ENV.BASE || 'http://web:7270';
const TOKEN = __ENV.TOKEN;
const RATE = Number(__ENV.RATE || 10);
const PUSH_RATE = Number(__ENV.PUSH_RATE || 2);
const DURATION = __ENV.DURATION || '30s';
const VUS = Number(__ENV.VUS || 150);
const json = { headers: { 'Content-Type': 'application/json', Accept: 'application/json' } };

export const options = {
  scenarios: {
    pagos: { executor: 'constant-arrival-rate', rate: RATE, timeUnit: '1s', duration: DURATION, preAllocatedVUs: 30, maxVUs: 100, exec: 'pagar' },
    celulares: { executor: 'constant-arrival-rate', rate: PUSH_RATE, timeUnit: '1s', duration: DURATION, preAllocatedVUs: 10, maxVUs: 50, exec: 'votarCelular' },
    publico: { executor: 'constant-vus', vus: VUS, duration: DURATION, exec: 'mirar' },
  },
  thresholds: {
    http_req_failed: ['rate<0.01'],
    'http_req_duration{grupo:lectura}': ['p(95)<300'],
    'http_req_duration{grupo:voto}': ['p(95)<500'],
    'http_req_duration{grupo:pago}': ['p(95)<500'],
    checks: ['rate>0.99'],
  },
  summaryTrendStats: ['avg', 'p(50)', 'p(95)', 'p(99)', 'max'],
};

export function setup() {
  const res = http.post(`${BASE}/api/shows`, JSON.stringify({
    title: 'Prueba de carga', premise: 'Una sala llena vota al mismo tiempo para ver si Telón aguanta.',
    votePrice: 10, maxChapters: 2,
  }), { headers: { ...json.headers, Authorization: `Bearer ${TOKEN}` } });
  if (res.status !== 201) throw new Error(`no se creó la función: ${res.status} ${res.body}`);
  // En producción el capítulo 1 se escribe en la cola: esperar a que abra la votación.
  let show = res.json();
  for (let i = 0; i < 40 && show.stage !== 'voting'; i++) {
    sleep(0.5);
    show = http.get(`${BASE}/api/shows/${show.id}`).json();
  }
  if (show.stage !== 'voting') throw new Error('el capítulo 1 no abrió a tiempo');
  const tickets = ['a', 'b', 'c'].map((option) =>
    http.post(`${BASE}/api/chapters/${show.currentChapterId}/votes`, JSON.stringify({ option, channel: 'qr' }), json).json('paymentRequestId'));
  return { showId: show.id, chapterId: show.currentChapterId, tickets };
}

export function pagar(d) {
  const paymentRequestId = d.tickets[Math.floor(Math.random() * d.tickets.length)];
  const res = http.post(`${BASE}/api/simulator/payments`, JSON.stringify({ paymentRequestId, deliveries: 2 }), { ...json, tags: { grupo: 'pago' } });
  check(res, { 'pago aceptado': (r) => r.status === 202 });
}

export function votarCelular(d) {
  const phone = `55${String(Math.floor(Math.random() * 1e8)).padStart(8, '0')}`;
  const option = ['a', 'b', 'c'][Math.floor(Math.random() * 3)];
  const vote = http.post(`${BASE}/api/chapters/${d.chapterId}/votes`, JSON.stringify({ option, channel: 'push', phone }), { ...json, tags: { grupo: 'voto' } });
  if (!check(vote, { 'cobro al celular emitido': (r) => r.status === 201 })) return;
  const paid = http.post(`${BASE}/api/simulator/payments`, JSON.stringify({ paymentRequestId: vote.json('paymentRequestId'), deliveries: 3 }), { ...json, tags: { grupo: 'pago' } });
  check(paid, { 'pago del celular aceptado': (r) => r.status === 202 });
}

export function mirar(d) {
  const view = http.get(`${BASE}/api/shows/${d.showId}`, { tags: { grupo: 'lectura' } });
  check(view, { 'vista ok': (r) => r.status === 200 });
  const after = view.status === 200 ? view.json('lastSequence') : 0;
  const events = http.get(`${BASE}/api/shows/${d.showId}/events?after=${Math.max(0, after - 20)}`, { tags: { grupo: 'lectura' } });
  check(events, { 'bitácora ok': (r) => r.status === 200 });
  sleep(2);
}
