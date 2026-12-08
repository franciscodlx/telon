import { describe, expect, it } from 'vitest';
import type { ChapterView } from '../api';
import { clock, decisionSentence, formatCents, narration, phoneDigits, sentences, shares } from './format';

const chapter = (over: Partial<ChapterView> = {}): ChapterView => ({
  id: 'c1',
  number: 2,
  title: 'El faro',
  text: 'La luz se apagó. ¿Quién subió? Nadie… respondió.',
  status: 'voting',
  options: [
    { key: 'a', label: 'Subir al faro' },
    { key: 'b', label: 'Huir al pueblo' },
  ],
  tallies: [
    { key: 'a', amountCents: 3000, votes: 3 },
    { key: 'b', amountCents: 1000, votes: 1 },
  ],
  leader: 'a',
  decided: null,
  closeReason: null,
  votingEndsAt: null,
  goalCents: null,
  raisedCents: 4000,
  ...over,
});

describe('formato', () => {
  it('muestra pesos mexicanos desde centavos', () => {
    expect(formatCents(123456)).toBe('$1,234.56');
  });

  it('cuenta regresiva mm:ss sin negativos', () => {
    expect(clock(125)).toBe('02:05');
    expect(clock(-4)).toBe('00:00');
  });

  it('parte el texto en frases para los subtítulos', () => {
    expect(sentences('La luz se apagó. ¿Quién subió? Nadie… respondió')).toEqual([
      'La luz se apagó.',
      '¿Quién subió?',
      'Nadie…',
      'respondió',
    ]);
  });

  it('normaliza celulares con lada de país', () => {
    expect(phoneDigits('+52 1 55 1234 5678')).toBe('5512345678');
    expect(phoneDigits('55-1234-5678')).toBe('5512345678');
  });

  it('reparte porcentajes por dinero', () => {
    expect(shares(chapter())).toEqual({ a: 75, b: 25 });
    expect(shares(chapter({ tallies: [] }))).toEqual({});
  });

  it('dice qué eligió la sala y por qué', () => {
    expect(decisionSentence(chapter({ decided: 'b', closeReason: 'goal' }))).toBe(
      'La sala eligió B: Huir al pueblo (llegó a la meta).',
    );
    expect(decisionSentence(chapter())).toBeNull();
  });

  it('narra título, texto y opciones; el final dice «Fin»', () => {
    const lines = narration(chapter());
    expect(lines[0]).toBe('Capítulo 2. El faro.');
    expect(lines.at(-1)).toBe('Opción B: Huir al pueblo.');
    expect(narration(chapter({ options: [] })).at(-1)).toBe('Fin.');
  });
});
