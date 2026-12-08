import { type APIRequestContext, expect, type Page } from '@playwright/test';
import { ADMIN_TOKEN } from '../playwright.config';

export const unique = (prefix: string) => `${prefix} ${Math.random().toString(36).slice(2, 7)}`;
const auth = { Authorization: `Bearer ${ADMIN_TOKEN}` };

interface Chapter {
  id: string;
  number: number;
  status: string;
}
interface Show {
  id: string;
  currentChapterId: string;
  chapters: Chapter[];
}

/** Crea una función por la API: el capítulo 1 se escribe al momento (cola síncrona, narrador guionado). */
export async function createShowViaApi(request: APIRequestContext, overrides: Record<string, unknown> = {}) {
  const res = await request.post('/api/shows', {
    headers: auth,
    data: {
      title: unique('La noche del faro'),
      premise: 'Una farera descubre que su faro guía barcos que no existen.',
      votePrice: 10,
      maxChapters: 3,
      ...overrides,
    },
  });
  expect(res.status()).toBe(201);
  return (await res.json()) as Show;
}

/** Vota por QR y lo «paga» con el simulador (como si alguien del público escaneara). */
export async function payVoteViaApi(request: APIRequestContext, chapterId: string, option: string) {
  const ticket = await request.post(`/api/chapters/${chapterId}/votes`, { data: { option, channel: 'qr' } });
  expect(ticket.status()).toBe(201);
  const { paymentRequestId } = (await ticket.json()) as { paymentRequestId: string };
  const paid = await request.post('/api/simulator/payments', { data: { paymentRequestId } });
  expect(paid.status()).toBe(202);
}

export async function closeVotingViaApi(request: APIRequestContext, chapterId: string) {
  const res = await request.post(`/api/chapters/${chapterId}/close`, { headers: auth });
  expect(res.status()).toBe(200);
}

export async function enterAsOperator(page: Page) {
  await page.getByLabel('Token del operador').fill(ADMIN_TOKEN);
  await page.getByRole('button', { name: 'Entrar' }).click();
}
