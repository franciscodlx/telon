import { expect, test } from '@playwright/test';
import { closeVotingViaApi, createShowViaApi, enterAsOperator, payVoteViaApi } from './helpers';

/** Iteración 5: ilustraciones, estado de los servicios y público simulado para ensayar. */

test('cada capítulo trae su ilustración en el escenario, el celular y el mural', async ({ page, request }) => {
  const show = await createShowViaApi(request);
  await page.goto(`/f/${show.id}`);
  const image = page.getByRole('img', { name: 'Ilustración de «Se levanta el telón»' });
  await expect(image).toBeVisible();
  expect(await image.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBeGreaterThan(0);

  await page.goto(`/v/${show.id}`);
  await expect(page.getByRole('img', { name: 'Ilustración de «Se levanta el telón»' })).toBeVisible();

  await page.goto(`/m/${show.id}`);
  await expect(page.locator('[data-testid="mural"] image')).toHaveCount(1);
});

test('el operador ve el estado de los servicios y suelta al público simulado', async ({ page, request }) => {
  const show = await createShowViaApi(request);
  await page.goto(`/operador?funcion=${show.id}`);
  await enterAsOperator(page);

  const health = page.getByTestId('health');
  await expect(health).toContainText('Pey (simulador)');
  await expect(health).toContainText('Ilustraciones (scripted)');

  await page.getByLabel('Votos').fill('5');
  await page.getByLabel('A lo largo de (segundos)').fill('0');
  await page.getByRole('button', { name: 'Soltar al público' }).click();
  await expect(page.getByTestId('operator-message')).toHaveText('Público simulado: 5 votos en 0 s.');
  await expect(page.getByRole('definition').filter({ hasText: /^5$/ })).toBeVisible();
  await expect(health).toContainText(/Pey \(simulador\)Bien/);
});

test('al final, cada celular se lleva la historia completa y puede compartirla', async ({ page, request, context }) => {
  await context.grantPermissions(['clipboard-read', 'clipboard-write']);
  const show = await createShowViaApi(request, { maxChapters: 2 });
  await payVoteViaApi(request, show.currentChapterId, 'b');
  await closeVotingViaApi(request, show.currentChapterId);

  await page.goto(`/v/${show.id}`);
  await expect(page.getByRole('heading', { name: 'Fin', exact: true })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Capítulo 1: Se levanta el telón' })).toBeVisible();
  await expect(page.getByText(/La sala eligió B: Abrir la caja que zumba/)).toBeVisible();
  await expect(page.getByRole('img', { name: /1 trazo \(1 triángulo de B\)/ })).toBeVisible();

  await page.evaluate(() => {
    // Sin hoja nativa de compartir (escritorio): debe copiar la liga.
    Object.defineProperty(navigator, 'share', { value: undefined, configurable: true });
  });
  await page.getByRole('button', { name: 'Compartir la historia' }).click();
  await expect(page.getByText(/Liga copiada/)).toBeVisible();
});
