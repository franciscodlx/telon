import { expect, test } from '@playwright/test';
import { enterAsOperator, unique } from './helpers';

/**
 * La función completa, como en la demo: el operador crea la función, el escenario muestra los QR,
 * alguien vota desde el celular (notificación CoDi), el escenario lo ve en vivo, el operador
 * cierra y la historia sigue por la opción ganadora.
 */
test('de la función nueva al capítulo 2 decidido por la sala', async ({ page, context }) => {
  const title = unique('El faro');

  // Operador
  await page.goto('/operador');
  await enterAsOperator(page);
  await page.getByLabel('Título').fill(title);
  await page.getByLabel('Premisa').fill('Una farera descubre que su faro guía barcos que no existen.');
  await page.getByLabel('Segundos por votación').fill('');
  await page.getByRole('button', { name: 'Crear y escribir el capítulo 1' }).click();
  await expect(page.getByRole('heading', { name: title })).toBeVisible();
  await expect(page.getByTestId('stage')).toHaveText('Votando');

  // Escenario (pantalla grande)
  const stage = await context.newPage();
  const showUrl = new URL(page.url()).searchParams.get('funcion');
  await stage.goto(`/f/${showUrl}`);
  await expect(stage.getByText('Capítulo 1', { exact: true })).toBeVisible();
  await expect(stage.getByRole('img', { name: /Código QR CoDi para votar por la opción A/ })).toBeVisible();
  await expect(stage.getByRole('img', { name: /Código QR CoDi para votar por la opción B/ })).toBeVisible();
  await expect(stage.getByTestId('connection')).toHaveText(/En vivo/);

  // Celular: vota B con notificación CoDi
  const phone = await context.newPage();
  await phone.goto(`/v/${showUrl}`);
  await phone.getByRole('radio', { name: /B.*Abrir la caja que zumba/ }).check();
  await phone.getByLabel('Tu celular (10 dígitos)').fill('55 1234 5678');
  await phone.getByRole('button', { name: 'Votar por B con $10.00 MXN' }).click();
  await expect(phone.getByRole('heading', { name: 'Revisa la app de tu banco' })).toBeFocused();
  await expect(phone.getByText('••••5678')).toBeVisible();
  await phone.getByRole('button', { name: 'Simular pago del banco (demo)' }).click();
  await expect(phone.getByRole('heading', { name: '¡Tu voto por B contó!' })).toBeVisible();

  // El escenario lo ve sin recargar
  await expect(stage.getByTestId('tally-b')).toContainText('1 voto');
  await expect(stage.getByTestId('tally-b')).toContainText('Va ganando');
  await expect(stage.getByTestId('raised')).toContainText('$10.00');

  // El operador cierra: gana B y se escribe el capítulo 2
  await page.getByRole('button', { name: 'Cerrar votación ahora' }).click();
  await expect(stage.getByText('Capítulo 2', { exact: true })).toBeVisible();
  await expect(stage.getByText(/El público eligió «Abrir la caja que zumba»/)).toBeVisible();
  await expect(phone.getByRole('button', { name: 'Ver el capítulo nuevo' })).toBeVisible();
  await phone.getByRole('button', { name: 'Ver el capítulo nuevo' }).click();
  await expect(phone.getByText('Capítulo 2', { exact: true })).toBeVisible();
  await expect(page.getByText(/Cerró la votación: ganó B/)).toBeVisible();
});
