import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { closeVotingViaApi, createShowViaApi, payVoteViaApi } from './helpers';

/** Capas del reto: 12 «Mural colectivo» y 13 «Música que responde al dinero». */

test('el mural crece en vivo: cada pago pinta la figura de su opción', async ({ page, request }) => {
  const show = await createShowViaApi(request);
  await page.goto(`/m/${show.id}`);
  const panel = page.getByRole('img', { name: /Capítulo 1/ });
  await expect(panel).toHaveAccessibleName(/aún sin trazos/);

  await payVoteViaApi(request, show.currentChapterId, 'b');
  await payVoteViaApi(request, show.currentChapterId, 'b');
  await payVoteViaApi(request, show.currentChapterId, 'a');
  await expect(panel).toHaveAccessibleName(/3 trazos \(1 círculo de A, 2 triángulos de B\)/);
  await expect(page.locator('[data-testid="mural"] polygon')).toHaveCount(2);

  await closeVotingViaApi(request, show.currentChapterId);
  await expect(panel).toHaveAccessibleName(/Ganó B/);
  await expect(page.getByRole('img', { name: /Capítulo 2.*aún sin trazos/ })).toBeVisible();

  const axe = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa', 'best-practice']).analyze();
  expect(axe.violations.map((v) => v.id)).toEqual([]);
});

test('la música sigue a la opción que va ganando y se describe en texto', async ({ page, request }) => {
  const show = await createShowViaApi(request);
  await page.goto(`/f/${show.id}`);
  await page.getByRole('button', { name: 'Activar música' }).click();
  await expect(page.getByRole('button', { name: 'Música: sonando' })).toHaveAttribute('aria-pressed', 'true');
  await expect(page.getByTestId('music')).toContainText('en espera, 76 pulsos por minuto');

  await payVoteViaApi(request, show.currentChapterId, 'c');
  await expect(page.getByTestId('music')).toContainText('va ganando C, dórica y juguetona');
  await expect(page.getByTestId('music')).not.toContainText('76 pulsos');

  await page.getByLabel('Volumen').fill('0.2');
  await page.getByRole('button', { name: 'Música: sonando' }).click();
  await expect(page.getByTestId('music')).toHaveCount(0);
});

test('al final el escenario muestra el mural junto con la historia', async ({ page, request }) => {
  const show = await createShowViaApi(request, { maxChapters: 2 });
  await payVoteViaApi(request, show.currentChapterId, 'a');
  await closeVotingViaApi(request, show.currentChapterId);
  await page.goto(`/f/${show.id}`);
  await expect(page.getByRole('heading', { name: 'El mural que pintó la sala' })).toBeVisible();
  await expect(page.getByRole('img', { name: /1 trazo \(1 círculo de A\)\. Ganó A/ })).toBeVisible();
  const axe = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa', 'best-practice']).analyze();
  expect(axe.violations.map((v) => v.id)).toEqual([]);
});
