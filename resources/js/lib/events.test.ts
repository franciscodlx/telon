import { describe, expect, it } from 'vitest';
import type { StoryEvent } from '../api';
import { describeEvent } from './events';

const ev = (type: string, payload: Record<string, unknown>): StoryEvent => ({
  sequence: 1,
  type,
  payload,
  occurredAt: '2026-12-08T20:00:00-06:00',
});

describe('describeEvent', () => {
  it('cuenta un voto con monto y letra', () => {
    expect(describeEvent(ev('VoteCounted', { optionKey: 'b', amountCents: 2000 }))).toBe(
      'Voto de $20.00 para la opción B.',
    );
  });

  it('anuncia la ganadora al cerrar', () => {
    expect(describeEvent(ev('VotingClosed', { winner: { key: 'a', label: 'Subir al faro' } }))).toBe(
      'Cerró la votación: ganó A, «Subir al faro».',
    );
  });

  it('distingue capítulo con votación y final', () => {
    expect(describeEvent(ev('ChapterOpened', { number: 2, title: 'El faro', isFinal: false }))).toContain('votar');
    expect(describeEvent(ev('ChapterOpened', { number: 4, title: 'Amanecer', isFinal: true }))).toBe(
      'Final: «Amanecer».',
    );
  });

  it('no falla con tipos desconocidos o datos incompletos', () => {
    expect(describeEvent(ev('Otro', {}))).toBe('Otro');
    expect(describeEvent(ev('VoteCounted', {}))).toBe('Voto de $0.00 para la opción .');
  });
});
