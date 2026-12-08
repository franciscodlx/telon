import { expect, test } from '@playwright/test';
import { closeVotingViaApi, createShowViaApi, payVoteViaApi } from './helpers';

test('el escenario se actualiza por WebSocket (Reverb) y muestra el aviso del voto', async ({ page, request }) => {
  const show = await createShowViaApi(request);
  await page.goto(`/f/${show.id}`);
  await expect(page.getByTestId('connection')).toHaveText(/En vivo/);

  await payVoteViaApi(request, show.currentChapterId, 'c');
  await expect(page.getByTestId('tally-c')).toContainText('1 voto');
});

test('sin WebSocket la pantalla sigue al día sondeando la bitácora', async ({ page, request }) => {
  await page.routeWebSocket(/.*/, (ws) => {
    ws.close();
  });
  const show = await createShowViaApi(request);
  await page.goto(`/f/${show.id}`);
  await expect(page.getByTestId('connection')).toHaveText(/Actualizando cada 2 s/);

  await payVoteViaApi(request, show.currentChapterId, 'a');
  await payVoteViaApi(request, show.currentChapterId, 'a');
  await expect(page.getByTestId('tally-a')).toContainText('2 votos');

  await closeVotingViaApi(request, show.currentChapterId);
  await expect(page.getByText('Capítulo 2', { exact: true })).toBeVisible();
});

test('el final muestra la historia completa con lo que eligió la sala', async ({ page, request }) => {
  const show = await createShowViaApi(request, { maxChapters: 2 });
  await payVoteViaApi(request, show.currentChapterId, 'a');
  await closeVotingViaApi(request, show.currentChapterId);

  await page.goto(`/f/${show.id}`);
  await expect(page.getByRole('heading', { name: 'Fin', exact: true })).toBeVisible();
  await expect(page.getByText(/La sala eligió A: Seguir la luz del faro/)).toBeVisible();
});
