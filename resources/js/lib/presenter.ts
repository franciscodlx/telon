import { useCallback, useEffect, useRef, useState } from 'react';

const SHORTCUTS_KEY = 'telon.shortcuts';

/** ¿La tecla es un atajo de la pantalla grande? Nunca mientras se escribe o con modificadores. */
export function shortcutFor(e: Pick<KeyboardEvent, 'key' | 'ctrlKey' | 'metaKey' | 'altKey'>, target: EventTarget | null): 'fullscreen' | 'music' | 'narration' | null {
  if (e.ctrlKey || e.metaKey || e.altKey) return null;
  const el = target as HTMLElement | null;
  if (el && (el.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(el.tagName))) return null;
  switch (e.key.toLowerCase()) {
    case 'f':
      return 'fullscreen';
    case 'm':
      return 'music';
    case 'n':
      return 'narration';
    default:
      return null;
  }
}

/**
 * Pantalla grande en el proyector (ADR 0020): pantalla completa, la pantalla no se apaga (Wake Lock),
 * el cursor se oculta si no se mueve y atajos de una tecla que se pueden apagar (WCAG 2.1.4).
 */
export function usePresenter(actions: { music: () => void; narration: () => void }) {
  const [fullscreen, setFullscreen] = useState(() => document.fullscreenElement !== null);
  const [shortcuts, setShortcuts] = useState(() => localStorage.getItem(SHORTCUTS_KEY) !== 'off');
  const [awake, setAwake] = useState(false);
  const actionsRef = useRef(actions);
  actionsRef.current = actions;

  const toggleFullscreen = useCallback(() => {
    if (document.fullscreenElement) void document.exitFullscreen().catch(() => undefined);
    else void document.documentElement.requestFullscreen?.().catch(() => undefined);
  }, []);

  const toggleShortcuts = useCallback(() => {
    setShortcuts((on) => {
      localStorage.setItem(SHORTCUTS_KEY, on ? 'off' : 'on');
      return !on;
    });
  }, []);

  useEffect(() => {
    const onChange = () => setFullscreen(document.fullscreenElement !== null);
    document.addEventListener('fullscreenchange', onChange);
    return () => document.removeEventListener('fullscreenchange', onChange);
  }, []);

  // Que el proyector no se apague a media función. El navegador suelta el bloqueo al ocultar la pestaña.
  useEffect(() => {
    if (!('wakeLock' in navigator)) return;
    let lock: WakeLockSentinel | null = null;
    let alive = true;
    const acquire = async () => {
      if (document.visibilityState !== 'visible') return;
      try {
        lock = await navigator.wakeLock.request('screen');
        if (!alive) return void lock.release();
        setAwake(true);
        lock.addEventListener('release', () => setAwake(false));
      } catch {
        setAwake(false);
      }
    };
    void acquire();
    document.addEventListener('visibilitychange', acquire);
    return () => {
      alive = false;
      document.removeEventListener('visibilitychange', acquire);
      void lock?.release().catch(() => undefined);
    };
  }, []);

  useEffect(() => {
    if (!shortcuts) return;
    const onKey = (e: KeyboardEvent) => {
      const action = shortcutFor(e, e.target);
      if (!action) return;
      e.preventDefault();
      if (action === 'fullscreen') toggleFullscreen();
      else actionsRef.current[action]();
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [shortcuts, toggleFullscreen]);

  // Cursor oculto tras 3 s quieto (solo la pantalla grande).
  useEffect(() => {
    let timer: ReturnType<typeof setTimeout> | undefined;
    const wake = () => {
      document.body.classList.remove('idle-cursor');
      clearTimeout(timer);
      timer = setTimeout(() => document.body.classList.add('idle-cursor'), 3000);
    };
    wake();
    window.addEventListener('pointermove', wake);
    return () => {
      clearTimeout(timer);
      window.removeEventListener('pointermove', wake);
      document.body.classList.remove('idle-cursor');
    };
  }, []);

  return { fullscreen, toggleFullscreen, shortcuts, toggleShortcuts, awake, canFullscreen: document.fullscreenEnabled };
}
