import { describe, expect, it } from 'vitest';
import { shortcutFor } from './presenter';

const key = (k: string, mods: Partial<{ ctrlKey: boolean; metaKey: boolean; altKey: boolean }> = {}) => ({
  key: k,
  ctrlKey: false,
  metaKey: false,
  altKey: false,
  ...mods,
});
const el = (tagName: string, isContentEditable = false) => ({ tagName, isContentEditable }) as unknown as EventTarget;

describe('atajos de la pantalla grande', () => {
  it('F, M y N, sin importar mayúsculas', () => {
    expect(shortcutFor(key('f'), null)).toBe('fullscreen');
    expect(shortcutFor(key('M'), el('BUTTON'))).toBe('music');
    expect(shortcutFor(key('n'), el('DIV'))).toBe('narration');
    expect(shortcutFor(key('x'), null)).toBeNull();
  });

  it('nunca al escribir ni con modificadores (Ctrl+F sigue buscando)', () => {
    expect(shortcutFor(key('f', { ctrlKey: true }), null)).toBeNull();
    expect(shortcutFor(key('m', { metaKey: true }), null)).toBeNull();
    expect(shortcutFor(key('n'), el('INPUT'))).toBeNull();
    expect(shortcutFor(key('f'), el('DIV', true))).toBeNull();
  });
});
