import type { OptionKey, ShowView } from '../api';
import { currentChapter } from './format';
import { optionIdentity } from './options';

/**
 * Música que responde al dinero (caso 13): reglas puras, probadas, de estado de la función → música.
 * - La opción que va ganando elige el modo (A mayor y brillante, B menor y tensa, C dórica y juguetona).
 * - El dinero de la puntera respecto a la meta (o a 20 votos si no hay meta) sube el tempo y la intensidad.
 * - Los últimos 15 s de la votación aceleran (urgencia). Escribiendo: suspenso. Final: cierre luminoso.
 */
export type Mood = OptionKey | 'neutral' | 'writing' | 'finale';

export interface MusicParams {
  mood: Mood;
  bpm: number;
  intensity: number; // 0..1
  urgent: boolean;
}

export const SCALES: Record<Mood, number[]> = {
  a: [0, 2, 4, 7, 9], // pentatónica mayor
  b: [0, 3, 5, 7, 10], // pentatónica menor
  c: [0, 2, 3, 5, 7, 9, 10], // dórico
  neutral: [0, 2, 4, 7, 9],
  writing: [0, 3, 7, 10],
  finale: [0, 4, 7, 11, 14],
};

const MOOD_NAME: Record<Mood, string> = {
  a: 'mayor y brillante',
  b: 'menor y tensa',
  c: 'dórica y juguetona',
  neutral: 'en espera',
  writing: 'suspenso',
  finale: 'final luminoso',
};

const clamp01 = (n: number) => Math.min(1, Math.max(0, n));

export function musicFor(show: ShowView, now: number): MusicParams {
  if (show.stage === 'finished') return { mood: 'finale', bpm: 66, intensity: 0.5, urgent: false };
  const chapter = currentChapter(show);
  if (show.stage === 'writing' || !chapter) return { mood: 'writing', bpm: 60, intensity: 0.2, urgent: false };

  const leader = chapter.raisedCents > 0 ? chapter.leader : null;
  const leaderCents = leader ? (chapter.tallies.find((t) => t.key === leader)?.amountCents ?? 0) : 0;
  const target = chapter.goalCents ?? show.votePriceCents * 20;
  const progress = clamp01(target > 0 ? leaderCents / target : 0);
  const secondsLeft = chapter.votingEndsAt ? (Date.parse(chapter.votingEndsAt) - now) / 1000 : Infinity;
  const urgent = secondsLeft <= 15 && secondsLeft > 0;

  return {
    mood: leader ?? 'neutral',
    bpm: Math.round(76 + 64 * progress + (urgent ? 16 : 0)),
    intensity: Math.round(clamp01(0.25 + 0.75 * progress) * 100) / 100,
    urgent,
  };
}

/** La música contada en texto, para quien no la oye. */
export function describeMusic(p: MusicParams): string {
  const who = p.mood === 'a' || p.mood === 'b' || p.mood === 'c' ? `va ganando ${optionIdentity[p.mood].letter}, ` : '';
  return `Música ${who}${MOOD_NAME[p.mood]}, ${p.bpm} pulsos por minuto${p.urgent ? ', ¡últimos segundos!' : '.'}`;
}

/** Nota (semitonos sobre la raíz) de la campanita de un voto: más dinero, más agudo. */
export function chimeDegree(mood: Mood, amountCents: number, votePriceCents: number): number {
  const scale = SCALES[mood];
  const steps = Math.max(0, Math.floor(Math.log2(Math.max(1, amountCents / Math.max(1, votePriceCents))) * 2));
  const idx = Math.min(steps, scale.length * 2 - 1);
  return (scale[idx % scale.length] ?? 0) + 12 * Math.floor(idx / scale.length) + 12;
}
