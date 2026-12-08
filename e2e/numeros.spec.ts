import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { closeVotingViaApi, createShowViaApi } from './helpers';

/** Iteración 9 (ADR 0018): los números de la función, medidos en la función misma. */
test('al final, la sala ve los números: pagos, canales y avisos repetidos bloqueados', async ({ page, request }) => {
  const show = await createShowViaApi(request, { maxChapters: 2 });

  // Un pago QR que Pey avisa 3 veces y uno con tarjeta.
  const qr = await request.post(`/api/chapters/${show.currentChapterId}/votes`, { data: { option: 'a', channel: 'qr' } });
  const qrId = ((await qr.json()) as { paymentRequestId: string }).paymentRequestId;
  expect((await request.post('/api/simulator/payments', { data: { paymentRequestId: qrId, deliveries: 3 } })).status()).toBe(202);
  const card = await request.post(`/api/chapters/${show.currentChapterId}/votes`, { data: { option: 'a', channel: 'link' } });
  const cardId = ((await card.json()) as { paymentRequestId: string }).paymentRequestId;
  expect((await request.post('/api/simulator/payments', { data: { paymentRequestId: cardId } })).status()).toBe(202);
  await closeVotingViaApi(request, show.currentChapterId);

  await page.goto(`/f/${show.id}`);
  const numbers = page.getByTestId('show-numbers');
  await expect(numbers).toContainText('2 pagos · $20.00 MXN');
  await expect(numbers).toContainText('1 QR · 1 con tarjeta');
  await expect(numbers).toContainText('2 bloqueados · 0 pagos contados dos veces');
  await expect(numbers).toContainText('2 capítulos');

  const results = await new AxeBuilder({ page })
    .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice'])
    .analyze();
  expect(results.violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).join(', ')}`)).toEqual([]);
});
