import { describe, expect, it } from 'vitest';
import type { ChapterView, ShowView } from '../api';
import { chimeDegree, describeMusic, musicFor } from './music';

const NOW = Date.parse('2026-12-08T20:00:00Z');

const chapter = (over: Partial<ChapterView> = {}): ChapterView => ({
  id: 'c1',
  number: 1,
  title: 'T',
  text: 'x',
  status: 'voting',
  options: [
    { key: 'a', label: 'A' },
    { key: 'b', label: 'B' },
  ],
  tallies: [
    { key: 'a', amountCents: 0, votes: 0 },
    { key: 'b', amountCents: 0, votes: 0 },
  ],
  leader: 'a',
  decided: null,
  closeReason: null,
  votingEndsAt: null,
  goalCents: null,
  raisedCents: 0,
  ...over,
});

const show = (c: ChapterView, over: Partial<ShowView> = {}): ShowView => ({
  id: 's',
  title: 'S',
  premise: 'p',
  status: 'live',
  stage: 'voting',
  votePriceCents: 1000,
  votePriceLabel: '$10.00 MXN',
  goalCents: null,
  wishesEnabled: false,
  wishPriceCents: 3000,
  wishPriceLabel: '$30.00 MXN',
  wishes: [],
  voteSeconds: null,
  maxChapters: 3,
  raisedCents: c.raisedCents,
  raisedLabel: '',
  payments: 0,
  currentChapterId: c.id,
  chapters: [c],
  lastSequence: 0,
  ...over,
});

describe('música que responde al dinero', () => {
  it('sin votos: en espera, lenta', () => {
    expect(musicFor(show(chapter()), NOW)).toEqual({ mood: 'neutral', bpm: 76, intensity: 0.25, urgent: false });
  });

  it('la puntera elige el modo y su dinero sube el tempo', () => {
    const half = chapter({ leader: 'b', raisedCents: 5000, goalCents: 10000, tallies: [{ key: 'a', amountCents: 0, votes: 0 }, { key: 'b', amountCents: 5000, votes: 5 }] });
    expect(musicFor(show(half), NOW)).toMatchObject({ mood: 'b', bpm: 108, intensity: 0.63 });
    const full = chapter({ leader: 'b', raisedCents: 20000, goalCents: 10000, tallies: [{ key: 'a', amountCents: 0, votes: 0 }, { key: 'b', amountCents: 20000, votes: 20 }] });
    expect(musicFor(show(full), NOW)).toMatchObject({ bpm: 140, intensity: 1 });
  });

  it('sin meta usa 20 votos como referencia', () => {
    const c = chapter({ leader: 'a', raisedCents: 10000, tallies: [{ key: 'a', amountCents: 10000, votes: 10 }, { key: 'b', amountCents: 0, votes: 0 }] });
    expect(musicFor(show(c), NOW).bpm).toBe(108);
  });

  it('los últimos 15 segundos aceleran', () => {
    const c = chapter({ votingEndsAt: new Date(NOW + 10_000).toISOString() });
    expect(musicFor(show(c), NOW)).toMatchObject({ urgent: true, bpm: 92 });
  });

  it('escribiendo suena a suspenso; el final, a cierre', () => {
    expect(musicFor(show(chapter(), { stage: 'writing' }), NOW).mood).toBe('writing');
    expect(musicFor(show(chapter(), { stage: 'finished' }), NOW).mood).toBe('finale');
  });

  it('se describe en texto para quien no la oye', () => {
    expect(describeMusic({ mood: 'b', bpm: 108, intensity: 0.6, urgent: true })).toBe(
      'Música va ganando B, menor y tensa, 108 pulsos por minuto, ¡últimos segundos!',
    );
  });

  it('un voto más grande suena más agudo', () => {
    expect(chimeDegree('a', 5000, 1000)).toBeGreaterThan(chimeDegree('a', 1000, 1000));
    expect(chimeDegree('a', 1000, 1000)).toBe(12);
  });
});
