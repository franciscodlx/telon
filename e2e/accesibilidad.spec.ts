import AxeBuilder from '@axe-core/playwright';
import { expect, type Page, test } from '@playwright/test';
import { createShowViaApi, enterAsOperator, payVoteViaApi } from './helpers';

const audit = async (page: Page) => {
  const results = await new AxeBuilder({ page })
    .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice'])
    .analyze();
  expect(
    results.violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).join(', ')}`),
  ).toEqual([]);
};

for (const scheme of ['light', 'dark'] as const) {
  test.describe(`modo ${scheme === 'light' ? 'claro' : 'oscuro'}`, () => {
    test.use({ colorScheme: scheme });

    test('portada y panel del operador sin violaciones WCAG 2.2 AA', async ({ page, request }) => {
      const show = await createShowViaApi(request);
      await page.goto('/');
      await audit(page);
      await page.goto(`/operador?funcion=${show.id}`);
      await audit(page);
      await enterAsOperator(page);
      await expect(page.getByTestId('stage')).toHaveText('Votando');
      await audit(page);
    });

    test('escenario votando y con avisos sin violaciones', async ({ page, request }) => {
      const show = await createShowViaApi(request);
      await page.goto(`/f/${show.id}`);
      await expect(page.getByRole('img', { name: /opción C/ })).toBeVisible();
      await payVoteViaApi(request, show.currentChapterId, 'b');
      await expect(page.getByTestId('tally-b')).toContainText('1 voto');
      await audit(page);
    });

    test('celular: formulario y voto confirmado sin violaciones', async ({ page, request }) => {
      const show = await createShowViaApi(request);
      await page.goto(`/v/${show.id}`);
      await expect(page.getByRole('heading', { name: '¿Cómo sigue la historia?' })).toBeVisible();
      await audit(page);
      await page.getByRole('radio', { name: /A.*Seguir la luz del faro/ }).check();
      await page.getByLabel('Tu celular (10 dígitos)').fill('5512345678');
      await page.getByRole('button', { name: /Votar por A/ }).click();
      await page.getByRole('button', { name: 'Simular pago del banco (demo)' }).click();
      await expect(page.getByRole('heading', { name: '¡Tu voto por A contó!' })).toBeVisible();
      await audit(page);
    });
  });
}

test('se vota solo con teclado y el error del celular se anuncia', async ({ page, request }) => {
  const show = await createShowViaApi(request);
  await page.goto(`/v/${show.id}`);
  await page.keyboard.press('Tab');
  await expect(page.getByRole('link', { name: 'Saltar al contenido' })).toBeFocused();
  await page.keyboard.press('Enter');

  await page.getByRole('radio', { name: /C.*Preguntarle al gato del teatro/ }).focus();
  await page.keyboard.press('Space');
  await expect(page.getByRole('radio', { name: /C.*Preguntarle/ })).toBeChecked();

  const phone = page.getByLabel('Tu celular (10 dígitos)');
  await phone.fill('123');
  await phone.press('Enter');
  await expect(phone).toHaveAttribute('aria-invalid', 'true');
  await expect(page.getByText('Escribe un celular de 10 dígitos.')).toBeVisible();

  await phone.fill('5512345678');
  await phone.press('Enter');
  await expect(page.getByRole('heading', { name: 'Revisa la app de tu banco' })).toBeFocused();
});

test('el tamaño de letra del celular se recuerda', async ({ page, request }) => {
  const show = await createShowViaApi(request);
  await page.goto(`/v/${show.id}`);
  await page.getByRole('radio', { name: 'enorme' }).check();
  await page.reload();
  await expect(page.getByRole('radio', { name: 'enorme' })).toBeChecked();
});

test('el voto ya pagado por QR suma en el celular sin recargar', async ({ page, request }) => {
  const show = await createShowViaApi(request);
  await page.goto(`/v/${show.id}`);
  await payVoteViaApi(request, show.currentChapterId, 'a');
  await expect(page.getByTestId('tally-a')).toContainText('1 voto');
});
