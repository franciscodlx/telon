import { expect, type Page, test } from '@playwright/test';
import { createShowViaApi, enterAsOperator, payVoteViaApi } from './helpers';

/** La CSP de producción no rompe nada: WebSocket, QR (data:), ilustraciones, música y voz. */
const collectViolations = async (page: Page) => {
  await page.addInitScript(() => {
    const w = window as unknown as { __csp: string[] };
    w.__csp = [];
    document.addEventListener('securitypolicyviolation', (e) => {
      w.__csp.push(`${e.violatedDirective} ${e.blockedURI}`);
    });
  });
  return () => page.evaluate(() => (window as unknown as { __csp: string[] }).__csp);
};

test('ninguna pantalla viola la Content-Security-Policy', async ({ page, request }) => {
  const violations = await collectViolations(page);
  const show = await createShowViaApi(request);

  const res = await page.goto(`/f/${show.id}`);
  expect(res?.headers()['content-security-policy']).toContain("script-src 'self'");
  await expect(page.getByTestId('connection')).toHaveText(/En vivo/);
  await expect(page.getByRole('img', { name: /opción A/ })).toBeVisible();
  await page.getByRole('button', { name: 'Activar música' }).click();
  await payVoteViaApi(request, show.currentChapterId, 'a');
  await expect(page.getByTestId('tally-a')).toContainText('1 voto');
  expect(await violations()).toEqual([]);

  await page.goto(`/m/${show.id}`);
  await expect(page.locator('[data-testid="mural"] image')).toHaveCount(1);
  expect(await violations()).toEqual([]);

  await page.goto(`/v/${show.id}`);
  await expect(page.getByRole('heading', { name: '¿Cómo sigue la historia?' })).toBeVisible();
  expect(await violations()).toEqual([]);

  await page.goto(`/operador?funcion=${show.id}`);
  await enterAsOperator(page);
  await expect(page.getByTestId('health')).toBeVisible();
  expect(await violations()).toEqual([]);
});
