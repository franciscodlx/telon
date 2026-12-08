import AxeBuilder from '@axe-core/playwright';
import { expect, type Page, test } from '@playwright/test';
import { closeVotingViaApi, createShowViaApi } from './helpers';

/** Iteración 8 (ADR 0017): caso 15, «Fábrica de encargos con IA». */
async function expectNoAxeViolations(page: Page) {
  const results = await new AxeBuilder({ page })
    .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice'])
    .analyze();
  expect(results.violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).join(', ')}`)).toEqual([]);
}

test('un encargo pagado aparece en la sala y el siguiente capítulo lo cumple', async ({ page, context, request }) => {
  const show = await createShowViaApi(request);
  const stage = await context.newPage();
  await stage.goto(`/f/${show.id}`);

  await page.goto(`/v/${show.id}`);
  await page.getByRole('radio', { name: /^B\b/ }).check();
  await page.getByRole('checkbox', { name: /Agregar un encargo: el voto cuesta \$30\.00 MXN/ }).check();
  await expect(page.getByRole('radio', { name: /Ver un código QR/ })).toBeDisabled();
  await page.getByLabel('¿Qué quieres que pase en la historia?').fill('que aparezca un perro astronauta');
  await expect(page.getByText('48 caracteres disponibles')).toBeVisible();
  await page.getByLabel('Tu celular (10 dígitos)').fill('5512345678');
  await expectNoAxeViolations(page);
  await page.getByRole('button', { name: 'Votar por B con encargo, $30.00 MXN' }).click();

  await expect(page.getByRole('heading', { name: 'Revisa la app de tu banco' })).toBeFocused();
  await page.getByRole('button', { name: 'Simular pago del banco (demo)' }).click();
  await expect(page.getByRole('heading', { name: '¡Tu voto por B contó!' })).toBeVisible();
  await expect(page.getByText('se cumple si gana B')).toBeVisible();

  // La sala lo ve en vivo
  const inPlay = stage.getByRole('region', { name: 'Encargos en juego' });
  await expect(inPlay).toContainText('«que aparezca un perro astronauta»');
  await expect(stage.getByTestId('tally-b')).toContainText('1 voto');

  // Gana B: el capítulo 2 cumple el encargo
  await closeVotingViaApi(request, show.currentChapterId);
  await expect(stage.getByText('Capítulo 2', { exact: true })).toBeVisible();
  await expect(stage.getByText('Encargo del público', { exact: true })).toBeVisible();
  await expect(stage.locator('.chapter')).toContainText('que aparezca un perro astronauta');
  await expectNoAxeViolations(stage);
});

test('un encargo no apto se rechaza antes de cobrar', async ({ page, request }) => {
  const show = await createShowViaApi(request);

  await page.goto(`/v/${show.id}`);
  await page.getByRole('radio', { name: /^A\b/ }).check();
  await page.getByRole('checkbox', { name: /Agregar un encargo/ }).check();
  await page.getByLabel('¿Qué quieres que pase en la historia?').fill('que saquen una pistola');
  await page.getByLabel('Tu celular (10 dígitos)').fill('5512345678');
  await page.getByRole('button', { name: 'Votar por A con encargo, $30.00 MXN' }).click();

  await expect(page.getByRole('alert')).toContainText('Tu encargo no pasó la revisión');
  await expect(page.getByRole('heading', { name: '¿Cómo sigue la historia?' })).toBeVisible();
});
