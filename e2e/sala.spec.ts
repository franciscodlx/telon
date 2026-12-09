import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { createShowViaApi } from './helpers';

/** Iteración 11 (ADR 0020): la pantalla grande en el proyector y la liga que se comparte. */
test('la pantalla grande tiene atajos de teclado que se pueden apagar', async ({ page, request }) => {
  const show = await createShowViaApi(request);
  await page.goto(`/f/${show.id}`);
  const controls = page.getByRole('group', { name: 'Controles de la pantalla' });
  await expect(controls.getByText('pantalla completa · M música · N narración')).toBeVisible();

  // M activa la música (Web Audio en el navegador de prueba)
  await page.keyboard.press('m');
  await expect(page.getByRole('button', { name: 'Música: sonando' })).toBeVisible();
  await page.keyboard.press('m');
  await expect(page.getByRole('button', { name: 'Activar música' })).toBeVisible();

  // Se apagan (WCAG 2.1.4) y la preferencia se recuerda
  await controls.getByRole('button', { name: 'Atajos de teclado: activados' }).click();
  await page.keyboard.press('m');
  await expect(page.getByRole('button', { name: 'Activar música' })).toBeVisible();
  await page.reload();
  await expect(page.getByRole('button', { name: 'Atajos de teclado: desactivados' })).toBeVisible();

  const results = await new AxeBuilder({ page })
    .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice'])
    .analyze();
  expect(results.violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).join(', ')}`)).toEqual([]);
});

test('la liga de voto trae vista previa para compartir', async ({ request }) => {
  const show = await createShowViaApi(request, { title: 'El faro que contaba barcos' });
  const html = await (await request.get(`/v/${show.id}`)).text();

  expect(html).toContain('<meta property="og:title" content="El faro que contaba barcos · Telón">');
  expect(html).toContain('Vota cómo sigue la historia');
});
