import type { OptionKey } from '../api';

/**
 * Identidad de cada opción. Nunca solo color (WCAG 1.4.1): letra + figura + nombre de color,
 * así se puede decir en voz alta («vota por la B, el triángulo») y distinguir sin ver colores.
 */
export const optionIdentity: Record<OptionKey, { letter: string; shape: string; shapeName: string; className: string }> = {
  a: { letter: 'A', shape: '●', shapeName: 'círculo', className: 'opt-a' },
  b: { letter: 'B', shape: '▲', shapeName: 'triángulo', className: 'opt-b' },
  c: { letter: 'C', shape: '■', shapeName: 'cuadrado', className: 'opt-c' },
};
