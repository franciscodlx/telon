import type { StoryEvent } from '../api';
import { formatCents } from './format';

const str = (v: unknown): string => (typeof v === 'string' ? v : '');
const num = (v: unknown): number => (typeof v === 'number' ? v : 0);
const letter = (v: unknown): string => str(v).toUpperCase();

/** Un hecho de la función contado para personas (bitácora del operador, avisos y lector de pantalla). */
export function describeEvent(e: StoryEvent): string {
  const p = e.payload;
  switch (e.type) {
    case 'ShowCreated':
      return `Se creó la función «${str(p['title'])}».`;
    case 'ChapterOpened':
      return p['isFinal'] === true
        ? `Final: «${str(p['title'])}».`
        : `Capítulo ${num(p['number'])}: «${str(p['title'])}». Ya se puede votar.`;
    case 'VoteCounted':
      return `Voto de ${formatCents(num(p['amountCents']))} para la opción ${letter(p['optionKey'])}.`;
    case 'WishPaid':
      return `Nuevo encargo para la opción ${letter(p['optionKey'])}: «${str(p['wish'])}». Se cumple si gana.`;
    case 'LateSupportReceived':
      return `Apoyo de ${formatCents(num(p['amountCents']))} después del cierre (no cambia la decisión).`;
    case 'VotingClosed': {
      const winner = p['winner'] as { key?: unknown; label?: unknown } | undefined;
      return `Cerró la votación: ganó ${letter(winner?.key)}, «${str(winner?.label)}».`;
    }
    case 'ChapterWritingDelayed':
      return `El capítulo ${num(p['number'])} está tardando; se usó el respaldo o se reintenta.`;
    case 'ChapterIllustrated':
      return `El capítulo ${num(p['number'])} ya tiene ilustración.`;
    case 'ShowFinished':
      return 'Terminó la función. ¡Gracias por jugar!';
    default:
      return e.type;
  }
}
