import { type FormEvent, useCallback, useEffect, useState } from 'react';
import {
  api,
  ApiError,
  type Health,
  type ServiceState,
  type OptionKey,
  type ShowSummary,
  type StoryEvent,
  type WebhookDeliveryRow,
} from '../api';
import { boot } from '../boot';
import { AdminGate, useAdminSession } from '../components/AdminGate';
import { Layout } from '../components/Layout';
import { Tallies } from '../components/Tallies';
import { VotingClock } from '../components/VotingClock';
import { announce } from '../lib/announcer';
import { describeEvent } from '../lib/events';
import { currentChapter, formatCents } from '../lib/format';
import { useShowLive } from '../lib/live';
import { ShowNumbers } from '../components/ShowNumbers';
import { optionIdentity } from '../lib/options';

const selectedFromUrl = () => new URLSearchParams(window.location.search).get('funcion');

/** Panel del operador: crear funciones, abrir pantallas y llevar la función en vivo. */
export function Operator() {
  return (
    <Layout wide>
      <AdminGate>
        <OperatorHome />
      </AdminGate>
    </Layout>
  );
}

function useAdminCall() {
  const { reject } = useAdminSession();
  return useCallback(
    async <T,>(fn: () => Promise<T>): Promise<T | null> => {
      try {
        return await fn();
      } catch (e) {
        if (e instanceof ApiError && e.status === 401) {
          reject();
          return null;
        }
        throw e;
      }
    },
    [reject],
  );
}

function OperatorHome() {
  const admin = useAdminCall();
  const [shows, setShows] = useState<ShowSummary[]>([]);
  const [selected, setSelected] = useState<string | null>(selectedFromUrl);

  const load = useCallback(async () => {
    const res = await admin(() => api.shows()).catch(() => null);
    if (res) setShows(res.shows);
  }, [admin]);

  useEffect(() => {
    void load();
  }, [load]);

  const select = (id: string) => {
    const url = new URL(window.location.href);
    url.searchParams.set('funcion', id);
    window.history.pushState(null, '', url);
    setSelected(id);
  };

  useEffect(() => {
    const onPop = () => setSelected(selectedFromUrl());
    window.addEventListener('popstate', onPop);
    return () => window.removeEventListener('popstate', onPop);
  }, []);

  return (
    <div className="operator">
      <h1>Panel del operador</h1>
      {boot.simulator && (
        <p className="notice">
          Modo <strong>simulador</strong>: ningún cobro es real. Los botones «Simular» hacen de banco.
        </p>
      )}
      <ServiceStatus />
      <div className="operator-grid">
        <div>
          <CreateShowForm
            onCreated={(id) => {
              void load();
              select(id);
            }}
          />
          <section className="card" aria-labelledby="shows-title">
            <h2 id="shows-title">Funciones</h2>
            {shows.length === 0 ? (
              <p className="muted">Aún no hay funciones.</p>
            ) : (
              <ul className="show-list">
                {shows.map((s) => (
                  <li key={s.id}>
                    <button
                      type="button"
                      className="link"
                      aria-current={selected === s.id ? 'true' : undefined}
                      onClick={() => select(s.id)}
                    >
                      {s.title}
                    </button>{' '}
                    <span className="muted">{s.status === 'finished' ? '· terminada' : '· en vivo'}</span>
                  </li>
                ))}
              </ul>
            )}
          </section>
        </div>
        {selected ? <ControlPanel key={selected} showId={selected} /> : <Webhooks />}
      </div>
    </div>
  );
}

function CreateShowForm({ onCreated }: { onCreated: (id: string) => void }) {
  const admin = useAdminCall();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const submit = async (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    const text = (k: string) => String(f.get(k) ?? '').trim();
    const num = (k: string) => (text(k) === '' ? undefined : Number(text(k)));
    const voteSeconds = num('voteSeconds');
    const goal = num('goal');
    setBusy(true);
    setError(null);
    try {
      const show = await admin(() =>
        api.createShow({
          title: text('title'),
          premise: text('premise'),
          votePrice: num('votePrice') ?? 10,
          maxChapters: num('maxChapters') ?? 4,
          ...(voteSeconds !== undefined ? { voteSeconds } : {}),
          ...(goal !== undefined ? { goal } : {}),
        }),
      );
      if (show) {
        announce(`Función «${show.title}» creada.`);
        onCreated(show.id);
      }
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'No se pudo crear la función.');
    } finally {
      setBusy(false);
    }
  };

  return (
    <section className="card" aria-labelledby="new-title">
      <h2 id="new-title">Nueva función</h2>
      <form onSubmit={(e) => void submit(e)}>
        <div className="field">
          <label htmlFor="title">Título</label>
          <input id="title" name="title" required maxLength={120} data-error="title-error" />
          <span id="title-error" className="error-msg">
            Ponle un título a la función.
          </span>
        </div>
        <div className="field">
          <label htmlFor="premise">Premisa</label>
          <span id="premise-hint" className="hint">
            De qué trata, en una o dos frases. Es lo que lee quien escribe el primer capítulo.
          </span>
          <textarea
            id="premise"
            name="premise"
            required
            minLength={10}
            maxLength={1000}
            rows={3}
            aria-describedby="premise-hint"
            data-error="premise-error"
          />
          <span id="premise-error" className="error-msg">
            Escribe al menos 10 caracteres.
          </span>
        </div>
        <div className="field-row">
          <div className="field">
            <label htmlFor="votePrice">Precio del voto (MXN)</label>
            <input id="votePrice" name="votePrice" type="number" min={1} max={1000} step="0.01" defaultValue={10} required data-error="price-error" />
            <span id="price-error" className="error-msg">
              Entre $1 y $1,000.
            </span>
          </div>
          <div className="field">
            <label htmlFor="maxChapters">Capítulos</label>
            <input id="maxChapters" name="maxChapters" type="number" min={2} max={12} defaultValue={4} required data-error="chapters-error" />
            <span id="chapters-error" className="error-msg">
              Entre 2 y 12.
            </span>
          </div>
        </div>
        <div className="field-row">
          <div className="field">
            <label htmlFor="voteSeconds">Segundos por votación</label>
            <span id="seconds-hint" className="hint">
              Vacío: la cierras tú.
            </span>
            <input id="voteSeconds" name="voteSeconds" type="number" min={15} max={3600} defaultValue={90} aria-describedby="seconds-hint" data-error="seconds-error" />
            <span id="seconds-error" className="error-msg">
              Entre 15 y 3600 segundos.
            </span>
          </div>
          <div className="field">
            <label htmlFor="goal">Meta por opción (MXN)</label>
            <span id="goal-hint" className="hint">
              Opcional: cierra al llegar.
            </span>
            <input id="goal" name="goal" type="number" min={1} step="0.01" aria-describedby="goal-hint" data-error="goal-error" />
            <span id="goal-error" className="error-msg">
              Mínimo $1.
            </span>
          </div>
        </div>
        {error && (
          <p className="error-banner" role="alert">
            {error}
          </p>
        )}
        <button className="primary" type="submit" disabled={busy}>
          {busy ? 'Creando…' : 'Crear y escribir el capítulo 1'}
        </button>
      </form>
    </section>
  );
}

function ControlPanel({ showId }: { showId: string }) {
  const admin = useAdminCall();
  const [log, setLog] = useState<StoryEvent[]>([]);
  const [message, setMessage] = useState<string | null>(null);
  const onEvent = useCallback((e: StoryEvent) => setLog((l) => [e, ...l].slice(0, 30)), []);
  const { show, error, connection } = useShowLive(showId, onEvent);
  const chapter = show ? currentChapter(show) : null;

  const act = async (label: string, fn: () => Promise<unknown>) => {
    setMessage(null);
    try {
      const res = await admin(fn);
      if (res !== null) {
        setMessage(label);
        announce(label);
      }
    } catch (e) {
      setMessage(e instanceof ApiError ? e.message : 'No se pudo completar la acción.');
    }
  };

  const simulateVote = (key: OptionKey) =>
    act(`Voto simulado por ${optionIdentity[key].letter}.`, async () => {
      if (!chapter) return;
      const t = await api.requestVote(chapter.id, key, 'qr');
      await api.simulatePayment(t.paymentRequestId);
    });

  if (!show) {
    return (
      <p className={error ? 'error-banner' : 'muted'} role={error ? 'alert' : undefined}>
        {error ?? 'Cargando la función…'}
      </p>
    );
  }

  const origin = window.location.origin;
  return (
    <section className="card control" aria-labelledby="control-title">
      <div className="control-head">
        <h2 id="control-title">{show.title}</h2>
        <span className="badge" data-testid="connection">
          {connection === 'live' ? 'En vivo' : 'Actualizando cada 2 s'}
        </span>
      </div>
      <p className="screen-links">
        <a href={`/f/${show.id}`} target="_blank" rel="noopener">
          Abrir pantalla grande<span className="visually-hidden"> (pestaña nueva)</span>
        </a>
        <a href={`/v/${show.id}`} target="_blank" rel="noopener">
          Abrir página de voto<span className="visually-hidden"> (pestaña nueva)</span>
        </a>
        <a href={`/m/${show.id}`} target="_blank" rel="noopener">
          Abrir mural<span className="visually-hidden"> (pestaña nueva)</span>
        </a>
        <span className="muted">Liga para el público: {`${origin}/v/${show.id}`}</span>
      </p>
      <dl className="stats">
        <div>
          <dt>Etapa</dt>
          <dd data-testid="stage">{{ voting: 'Votando', writing: 'Escribiendo', finished: 'Terminada' }[show.stage]}</dd>
        </div>
        <div>
          <dt>Recaudado</dt>
          <dd>{formatCents(show.raisedCents)}</dd>
        </div>
        <div>
          <dt>Pagos</dt>
          <dd>{show.payments}</dd>
        </div>
        <div>
          <dt>Capítulo</dt>
          <dd>
            {chapter ? chapter.number : 0} de {show.maxChapters}
          </dd>
        </div>
      </dl>

      {chapter && show.stage === 'voting' && (
        <>
          <h3>
            Capítulo {chapter.number}: {chapter.title}
          </h3>
          <VotingClock chapter={chapter} />
          <Tallies chapter={chapter} />
        </>
      )}

      <div className="actions" role="group" aria-label="Acciones de la función">
        {chapter && show.stage === 'voting' && (
          <button type="button" className="primary" onClick={() => void act('Votación cerrada.', () => api.closeVoting(chapter.id))}>
            Cerrar votación ahora
          </button>
        )}
        {show.stage === 'writing' && (
          <button type="button" onClick={() => void act('Se pidió escribir el siguiente capítulo.', () => api.advance(show.id))}>
            Reintentar escritura
          </button>
        )}
        <button type="button" onClick={() => void act('Conciliación con Pey hecha.', () => api.reconcile())}>
          Conciliar con Pey
        </button>
        {boot.simulator &&
          chapter &&
          show.stage === 'voting' &&
          chapter.options.map((o) => (
            <button key={o.key} type="button" className="ghost" onClick={() => void simulateVote(o.key)}>
              Simular voto por {optionIdentity[o.key].letter}
            </button>
          ))}
      </div>
      {boot.simulator && chapter && show.stage === 'voting' && (
        <form
          className="crowd"
          aria-labelledby="crowd-title"
          onSubmit={(e) => {
            e.preventDefault();
            const f = new FormData(e.currentTarget);
            const votes = Number(f.get('votes') ?? 20);
            const seconds = Number(f.get('seconds') ?? 30);
            void act(`Público simulado: ${votes} votos en ${seconds} s.`, () => api.crowd(chapter.id, votes, seconds));
          }}
        >
          <h3 id="crowd-title">Público simulado (ensayo)</h3>
          <div className="field-row">
            <div className="field">
              <label htmlFor="crowd-votes">Votos</label>
              <input id="crowd-votes" name="votes" type="number" min={1} max={100} defaultValue={20} required />
            </div>
            <div className="field">
              <label htmlFor="crowd-seconds">A lo largo de (segundos)</label>
              <input id="crowd-seconds" name="seconds" type="number" min={0} max={300} defaultValue={30} required />
            </div>
          </div>
          <button type="submit">Soltar al público</button>
        </form>
      )}
      {message && (
        <p className="notice" data-testid="operator-message">
          {message}
        </p>
      )}

      {show && <ShowNumbers show={show} />}

      <h3>Bitácora en vivo</h3>
      {log.length === 0 ? (
        <p className="muted">Aquí aparece cada voto, cierre y capítulo nuevo.</p>
      ) : (
        <ol className="log" reversed tabIndex={0} aria-label="Bitácora en vivo">
          {log.map((e) => (
            <li key={e.sequence}>
              <time dateTime={e.occurredAt}>{new Date(e.occurredAt).toLocaleTimeString('es-MX')}</time>{' '}
              {describeEvent(e)}
            </li>
          ))}
        </ol>
      )}
      <Webhooks />
    </section>
  );
}

const outcomes: Record<string, string> = {
  applied: 'Voto contado',
  duplicate: 'Repetida (ignorada)',
  ignored: 'Evento ignorado',
  unmatched: 'Sin voto asociado',
  unconfirmed: 'Sin confirmar con Pey',
};

/** Notificaciones del banco: prueba de que llegan antes de la demo (y de que no se cuentan dos veces). */
function Webhooks() {
  const admin = useAdminCall();
  const [rows, setRows] = useState<WebhookDeliveryRow[]>([]);
  useEffect(() => {
    let alive = true;
    const load = async () => {
      const res = await admin(() => api.webhooks()).catch(() => null);
      if (alive && res) setRows(res.deliveries.slice(0, 10));
    };
    void load();
    const id = setInterval(() => void load(), 5000);
    return () => {
      alive = false;
      clearInterval(id);
    };
  }, [admin]);

  return (
    <section aria-labelledby="hooks-title" className="hooks">
      <h3 id="hooks-title">Notificaciones del banco</h3>
      {rows.length === 0 ? (
        <p className="muted">Todavía no llega ninguna. Haz un pago de prueba antes de la demo.</p>
      ) : (
        <table>
          <caption className="visually-hidden">Últimas notificaciones de Pey</caption>
          <thead>
            <tr>
              <th scope="col">Hora</th>
              <th scope="col">Evento</th>
              <th scope="col">Resultado</th>
            </tr>
          </thead>
          <tbody>
            {rows.map((r) => (
              <tr key={r.deliveryId}>
                <td>
                  <time dateTime={r.receivedAt}>{new Date(r.receivedAt).toLocaleTimeString('es-MX')}</time>
                </td>
                <td>{r.eventType}</td>
                <td>{outcomes[r.outcome] ?? r.outcome}</td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
    </section>
  );
}

const KIND_TEXT: Record<string, string> = {
  codi_not_enabled: 'CoDi todavía no está activado en la cuenta de Pey: no se pueden crear QR ni cobros al celular.',
  rejected: 'Pey rechazó la última operación.',
  unavailable: 'Pey no respondió en el último intento.',
  fallback: 'El modelo falló en el último capítulo: se usó el guion de respaldo.',
  failed: 'La última ilustración falló: el capítulo siguió sin imagen.',
};

function stateText(s: ServiceState, idle: string): string {
  if (s.ok === null) return idle;
  if (s.ok) return `Bien (${new Date(s.at ?? '').toLocaleTimeString('es-MX')})`;
  return `${KIND_TEXT[s.kind ?? ''] ?? 'Falló.'}${s.message ? ` Detalle: ${s.message}` : ''}`;
}

/** Estado de Pey, del narrador y del ilustrador: para saber antes de la demo que todo responde. */
function ServiceStatus() {
  const admin = useAdminCall();
  const [health, setHealth] = useState<Health | null>(null);
  useEffect(() => {
    let alive = true;
    const load = async () => {
      const res = await admin(() => api.health()).catch(() => null);
      if (alive && res) setHealth(res);
    };
    void load();
    const id = setInterval(() => void load(), 10_000);
    return () => {
      alive = false;
      clearInterval(id);
    };
  }, [admin]);
  if (!health) return null;

  const codiOff = health.pey.kind === 'codi_not_enabled' && health.pey.ok === false;
  return (
    <section className="card" aria-labelledby="health-title" data-testid="health">
      <h2 id="health-title">Estado de los servicios</h2>
      {codiOff && (
        <p className="error-banner">
          CoDi aún no está activo en tu cuenta de Pey. Todo lo demás funciona; en cuanto lo activen, los QR aparecen
          solos en la pantalla (se reintenta cada minuto).
        </p>
      )}
      <dl className="health-list">
        <div>
          <dt>Pey ({health.pey.mode === 'live' ? 'dinero real' : 'simulador'})</dt>
          <dd>{stateText(health.pey, 'Sin operaciones todavía.')}</dd>
        </div>
        <div>
          <dt>Narrador ({health.narrator.writer})</dt>
          <dd>{stateText(health.narrator, health.narrator.writer === 'scripted' ? 'Guion (sin red).' : 'Aún no escribe.')}</dd>
        </div>
        <div>
          <dt>Ilustraciones ({health.illustrator.driver})</dt>
          <dd>{stateText(health.illustrator, health.illustrator.driver === 'none' ? 'Desactivadas.' : 'Aún no ilustra.')}</dd>
          <dt>Encargos ({health.moderator.driver})</dt>
          <dd>
            {stateText(
              health.moderator,
              health.moderator.driver === 'none' ? 'Desactivados.' : 'Aún no se ha revisado ningún encargo.',
            )}
          </dd>
        </div>
        <div>
          <dt>Tiempo real</dt>
          <dd>{health.realtime === 'reverb' ? 'WebSocket (Reverb)' : 'Sondeo cada 2 s'}</dd>
        </div>
      </dl>
    </section>
  );
}

