import { describe, expect, it } from 'vitest';
import type { ShowView, VoteStatus } from '../api';
import { ticketFromStatus } from './vote-ticket';

const show = {
  chapters: [
    { id: 'ch1', options: [{ key: 'a', label: 'Subir al faro' }, { key: 'b', label: 'Abrir la caja' }] },
  ],
} as unknown as ShowView;

const status = (over: Partial<VoteStatus> = {}): VoteStatus => ({
  paymentRequestId: 'pr1',
  channel: 'LINK',
  chapterId: 'ch1',
  optionKey: 'b',
  paid: true,
  amountLabel: '$10.00 MXN',
  wish: null,
  expired: false,
  expiresAt: '2026-12-08T20:00:00Z',
  ...over,
});

describe('ticketFromStatus (regreso de la página de pago con tarjeta)', () => {
  it('rearma el boleto con la opción y el monto del voto', () => {
    expect(ticketFromStatus(show, status())).toMatchObject({
      paymentRequestId: 'pr1',
      channel: 'LINK',
      option: { key: 'b', label: 'Abrir la caja' },
      amountLabel: '$10.00 MXN',
      paymentUrl: null,
    });
  });

  it('ignora un voto de otra función o de una opción que no existe', () => {
    expect(ticketFromStatus(show, status({ chapterId: 'otro' }))).toBeNull();
    expect(ticketFromStatus(show, status({ optionKey: 'c' }))).toBeNull();
  });
});
