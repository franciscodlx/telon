import type { ShowView, VoteStatus, VoteTicket } from '../api';

/** Rearma el boleto de un voto con tarjeta a partir de su estado (al regresar de Pey). */
export function ticketFromStatus(show: ShowView, s: VoteStatus): VoteTicket | null {
  const option = show.chapters.find((c) => c.id === s.chapterId)?.options.find((o) => o.key === s.optionKey);
  if (!option) return null;
  return {
    paymentRequestId: s.paymentRequestId,
    channel: s.channel,
    chapterId: s.chapterId,
    option,
    amountCents: 0,
    amountLabel: s.amountLabel,
    qrString: null,
    codiQrId: null,
    phone: null,
    paymentUrl: null,
    wish: s.wish,
    numRef: '',
    expiresAt: s.expiresAt,
  };
}
