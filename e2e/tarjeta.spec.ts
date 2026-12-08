import AxeBuilder from '@axe-core/playwright';
import { expect, type Page, test } from '@playwright/test';
import { createShowViaApi } from './helpers';

/** Iteración 7 (ADR 0016): quien no tiene CoDi vota con tarjeta por la liga de pago de Pey. */
async function expectNoAxeViolations(page: Page) {
  const results = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice']).analyze();
  expect(results.violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).join(', ')}`)).toEqual([]);
}

test('sin CoDi: vota con tarjeta desde el celular y su voto cuenta', async ({ page, request }) => {
  const show = await createShowViaApi(request);

  await page.goto(`/v/${show.id}`);
  await page.getByRole('radio', { name: /^C\b/ }).check();
  await page.getByRole('radio', { name: 'Con tarjeta (si tu banco no tiene CoDi)' }).check();
  await expect(page.getByLabel('Tu celular (10 dígitos)')).toHaveCount(0);
  await page.getByRole('button', { name: 'Votar por C con $10.00 MXN' }).click();

  await expect(page.getByRole('heading', { name: 'Paga con tarjeta para votar por C' })).toBeFocused();
  await expectNoAxeViolations(page);
  await page.getByRole('button', { name: 'Simular pago con tarjeta (demo)' }).click();
  await expect(page.getByRole('heading', { name: '¡Tu voto por C contó!' })).toBeVisible();
  await expect(page.getByTestId('tally-c')).toContainText('1 voto');
});

test('al regresar de la página de pago, el celular dice si el voto contó', async ({ page, request }) => {
  const show = await createShowViaApi(request);
  const res = await request.post(`/api/chapters/${show.currentChapterId}/votes`, { data: { option: 'a', channel: 'link' } });
  expect(res.status()).toBe(201);
  const ticket = (await res.json()) as { paymentRequestId: string; paymentUrl: string };
  expect(ticket.paymentUrl).toContain(`/v/${show.id}?voto=${ticket.paymentRequestId}`);

  // Pey ya cobró la tarjeta; el aviso llega mientras la persona regresa a Telón.
  expect((await request.post('/api/simulator/payments', { data: { paymentRequestId: ticket.paymentRequestId } })).status()).toBe(202);
  await page.goto(new URL(ticket.paymentUrl).pathname + new URL(ticket.paymentUrl).search);

  await expect(page.getByRole('heading', { name: '¡Tu voto por A contó!' })).toBeVisible();
  await expect(page.getByText('Pagaste $10.00 MXN')).toBeVisible();
  await expectNoAxeViolations(page);

  await page.getByRole('button', { name: 'Votar otra vez' }).click();
  await expect(page).toHaveURL(new RegExp(`/v/${show.id}$`));
  await expect(page.getByRole('heading', { name: '¿Cómo sigue la historia?' })).toBeVisible();
});
