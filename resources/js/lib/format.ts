import type { ChapterView, OptionKey, ShowView, StoryOption, Tally } from '../api';

const money = new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' });

export const formatCents = (cents: number): string => money.format(cents / 100);

/** «02:05» para un contador; nunca negativo. */
export function clock(totalSeconds: number): string {
  const s = Math.max(0, Math.round(totalSeconds));
  return `${String(Math.floor(s / 60)).padStart(2, '0')}:${String(s % 60).padStart(2, '0')}`;
}

/** Parte un texto en frases para narrarlo con subtítulos (una frase a la vez). */
export function sentences(text: string): string[] {
  return (text.replace(/\s+/g, ' ').trim().match(/[^.!?…]+[.!?…]+["»”]?|[^.!?…]+$/g) ?? [])
    .map((s) => s.trim())
    .filter(Boolean);
}

/** Solo los dígitos de un celular mexicano (quita +52 / 521). */
export function phoneDigits(input: string): string {
  let d = input.replace(/\D/g, '');
  if (d.length === 12 && d.startsWith('52')) d = d.slice(2);
  if (d.length === 13 && d.startsWith('521')) d = d.slice(3);
  return d;
}

export const currentChapter = (show: ShowView): ChapterView | null =>
  show.chapters.find((c) => c.id === show.currentChapterId) ?? null;

export const tallyOf = (chapter: ChapterView, key: OptionKey): Tally =>
  chapter.tallies.find((t) => t.key === key) ?? { key, amountCents: 0, votes: 0 };

/** Porcentaje del dinero de la votación que lleva cada opción (enteros que suman 100 o todo 0). */
export function shares(chapter: ChapterView): Record<string, number> {
  const total = chapter.tallies.reduce((sum, t) => sum + t.amountCents, 0);
  const out: Record<string, number> = {};
  for (const t of chapter.tallies) out[t.key] = total === 0 ? 0 : Math.round((t.amountCents * 100) / total);
  return out;
}

const reasons = { goal: 'llegó a la meta', deadline: 'se acabó el tiempo', manual: 'el operador cerró' } as const;

/** Frase de la decisión, para pantalla y voz: «La sala eligió B: … (llegó a la meta)». */
export function decisionSentence(chapter: ChapterView): string | null {
  const option = chapter.options.find((o) => o.key === chapter.decided);
  if (!option) return null;
  const why = chapter.closeReason ? ` (${reasons[chapter.closeReason]})` : '';
  return `La sala eligió ${option.key.toUpperCase()}: ${option.label}${why}.`;
}

/** Lo que se lee en voz alta al abrir un capítulo: título, texto y opciones. */
export function narration(chapter: ChapterView): string[] {
  const opts = chapter.options.map((o: StoryOption) => `Opción ${o.key.toUpperCase()}: ${o.label}.`);
  return [
    `Capítulo ${chapter.number}. ${chapter.title}.`,
    ...sentences(chapter.text),
    ...(opts.length ? ['¿Cómo sigue la historia? Vota pagando con CoDi.', ...opts] : ['Fin.']),
  ];
}
