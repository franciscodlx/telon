import Pusher from 'pusher-js';
import { useCallback, useEffect, useRef, useState } from 'react';
import { api, ApiError, type ShowView, type StoryEvent } from '../api';
import { boot } from '../boot';

export type Connection = 'connecting' | 'live' | 'polling';

const POLL_MS = 2000;
const SAFETY_POLL_MS = 15000;

let client: Pusher | null = null;
function realtimeClient(): Pusher | null {
  const rt = boot.realtime;
  if (!rt) return null;
  client ??= new Pusher(rt.key, {
    cluster: '',
    wsHost: rt.host,
    wsPort: rt.port,
    wssPort: rt.port,
    forceTLS: rt.scheme === 'https',
    enabledTransports: ['ws', 'wss'],
    disableStats: true,
  });
  return client;
}

/**
 * La función en vivo. Cada hecho trae número de secuencia (bitácora show_events):
 * - por WebSocket (Reverb) cuando hay conexión;
 * - sondeando /events?after=N cada 2 s cuando no (y cada 15 s aunque haya, por si se perdió uno).
 * Ambos caminos pasan por ingest(), que descarta repetidos por secuencia: nunca se cuenta dos veces.
 * Tras cada hecho se vuelve a pedir la vista completa (la fuente de verdad es el servidor).
 */
export function useShowLive(showId: string, onEvent?: (e: StoryEvent) => void) {
  const [show, setShow] = useState<ShowView | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [connection, setConnection] = useState<Connection>(boot.realtime ? 'connecting' : 'polling');
  const sequence = useRef(-1);
  const handler = useRef(onEvent);
  const refreshTimer = useRef<ReturnType<typeof setTimeout> | undefined>(undefined);

  useEffect(() => {
    handler.current = onEvent;
  }, [onEvent]);

  const refresh = useCallback(async () => {
    try {
      const view = await api.show(showId);
      if (sequence.current < 0) sequence.current = view.lastSequence;
      setShow(view);
      setError(null);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'Sin conexión con el servidor. Reintentando…');
    }
  }, [showId]);

  const scheduleRefresh = useCallback(() => {
    clearTimeout(refreshTimer.current);
    refreshTimer.current = setTimeout(() => void refresh(), 120);
  }, [refresh]);

  const ingest = useCallback(
    (events: StoryEvent[]) => {
      if (sequence.current < 0) {
        scheduleRefresh();
        return;
      }
      let fresh = false;
      for (const e of [...events].sort((x, y) => x.sequence - y.sequence)) {
        if (e.sequence <= sequence.current) continue;
        sequence.current = e.sequence;
        fresh = true;
        handler.current?.(e);
      }
      if (fresh) scheduleRefresh();
    },
    [scheduleRefresh],
  );

  const catchUp = useCallback(async () => {
    if (sequence.current < 0) return refresh();
    try {
      const { events } = await api.events(showId, sequence.current);
      ingest(events);
    } catch {
      // Se reintenta en el siguiente ciclo.
    }
  }, [showId, ingest, refresh]);

  useEffect(() => {
    void refresh();
    const pusher = realtimeClient();
    if (!pusher) return;
    const channel = pusher.subscribe(`funcion.${showId}`);
    channel.bind_global((name: string, data: unknown) => {
      if (name.startsWith('pusher:') || typeof data !== 'object' || data === null) return;
      ingest([data as StoryEvent]);
    });
    const onState = ({ current }: { current: string }) => {
      const live = current === 'connected';
      setConnection(live ? 'live' : 'polling');
      if (live) void catchUp(); // lo que pasó mientras no había conexión
    };
    pusher.connection.bind('state_change', onState);
    if (pusher.connection.state === 'connected') setConnection('live');
    // Si el WebSocket no abre pronto, decirlo: mientras tanto ya se está sondeando.
    const giveUp = setTimeout(() => {
      if (pusher.connection.state !== 'connected') setConnection('polling');
    }, 3000);
    return () => {
      clearTimeout(giveUp);
      pusher.connection.unbind('state_change', onState);
      channel.unbind_global();
      pusher.unsubscribe(`funcion.${showId}`);
    };
  }, [showId, refresh, ingest, catchUp]);

  useEffect(() => {
    const id = setInterval(() => void catchUp(), connection === 'live' ? SAFETY_POLL_MS : POLL_MS);
    return () => {
      clearInterval(id);
    };
  }, [connection, catchUp]);

  useEffect(() => () => clearTimeout(refreshTimer.current), []);

  return { show, error, connection, refresh };
}
