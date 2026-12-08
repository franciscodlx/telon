import { useCallback, useEffect, useRef, useState } from 'react';

/** Narración en voz (Web Speech API, es-MX) con subtítulo de la frase que se está diciendo. */
export const canSpeak = (): boolean => typeof window !== 'undefined' && 'speechSynthesis' in window;

function spanishVoice(): SpeechSynthesisVoice | undefined {
  const voices = window.speechSynthesis.getVoices();
  return (
    voices.find((v) => v.lang.toLowerCase() === 'es-mx') ?? voices.find((v) => v.lang.toLowerCase().startsWith('es'))
  );
}

export function useNarrator() {
  const [enabled, setEnabled] = useState(false);
  const [caption, setCaption] = useState<string | null>(null);
  const run = useRef(0);

  const stop = useCallback(() => {
    run.current += 1;
    if (canSpeak()) window.speechSynthesis.cancel();
    setCaption(null);
  }, []);

  /** Lee las frases en orden; una nueva narración corta la anterior. */
  const say = useCallback(
    (lines: string[], force = false) => {
      if ((!enabled && !force) || !canSpeak() || lines.length === 0) return;
      stop();
      const mine = run.current;
      const voice = spanishVoice();
      lines.forEach((line, i) => {
        const u = new SpeechSynthesisUtterance(line);
        u.lang = 'es-MX';
        u.rate = 0.95;
        if (voice) u.voice = voice;
        u.onstart = () => {
          if (run.current === mine) setCaption(line);
        };
        if (i === lines.length - 1) {
          u.onend = () => {
            if (run.current === mine) setCaption(null);
          };
        }
        window.speechSynthesis.speak(u);
      });
    },
    [enabled, stop],
  );

  useEffect(() => stop, [stop]);

  return {
    available: canSpeak(),
    enabled,
    caption,
    say,
    stop,
    /** Debe llamarse desde un clic: los navegadores bloquean la voz sin un gesto de la persona. */
    toggle: () => {
      if (enabled) stop();
      setEnabled(!enabled);
    },
  };
}
