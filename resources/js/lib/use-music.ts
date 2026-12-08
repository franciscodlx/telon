import { useCallback, useEffect, useRef, useState } from 'react';
import type { ShowView } from '../api';
import { describeMusic, type Mood, musicFor } from './music';
import { MusicEngine } from './music-engine';
import { useNow } from './use-now';

/** Une el motor de audio con la función: parámetros cada segundo, campanitas y fanfarria por evento. */
export function useMusic(show: ShowView | null) {
  const engine = useRef<MusicEngine | null>(null);
  const [playing, setPlaying] = useState(false);
  const [volume, setVolume] = useState(0.5);
  const now = useNow();
  const params = show ? musicFor(show, now) : null;
  const votePrice = show?.votePriceCents ?? 1000;

  useEffect(() => {
    if (params) engine.current?.setParams(params);
  }, [params]);

  useEffect(() => () => engine.current?.stop(), []);

  const toggle = useCallback(() => {
    engine.current ??= new MusicEngine();
    if (engine.current.playing) {
      engine.current.stop();
      setPlaying(false);
    } else {
      engine.current.setVolume(volume);
      engine.current.start();
      setPlaying(true);
    }
  }, [volume]);

  const changeVolume = useCallback((v: number) => {
    setVolume(v);
    engine.current?.setVolume(v);
  }, []);

  const chime = useCallback(
    (mood: Mood, amountCents: number) => engine.current?.chime(mood, amountCents, votePrice),
    [votePrice],
  );
  const fanfare = useCallback((mood: Mood) => engine.current?.fanfare(mood), []);

  return {
    available: MusicEngine.available(),
    playing,
    volume,
    toggle,
    changeVolume,
    chime,
    fanfare,
    description: params ? describeMusic(params) : '',
  };
}
