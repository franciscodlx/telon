import { useCallback, useEffect, useRef, useState } from 'react';
import { api, ApiError, type ChapterView, type OptionKey, type ShowView, type StoryEvent, type VoteTicket } from '../api';
import { boot, writerName } from '../boot';
import { Layout } from '../components/Layout';
import { MuralLegend, MuralView, useMural } from '../components/MuralView';
import { OptionMark } from '../components/OptionMark';
import { Qr } from '../components/Qr';
import { Tallies } from '../components/Tallies';
import { VotingClock } from '../components/VotingClock';
import { announce } from '../lib/announcer';
import { describeEvent } from '../lib/events';
import { currentChapter, decisionSentence, formatCents, narration } from '../lib/format';
import { useShowLive } from '../lib/live';
import { optionIdentity } from '../lib/options';
import type { Mood } from '../lib/music';
import { useNarrator } from '../lib/speech';
import { useMusic } from '../lib/use-music';

interface Cheer {
  id: number;
  text: string;
  optionKey: OptionKey | null;
}

/**
 * Pantalla grande del escenario: el capítulo, un QR CoDi por opción (lo escanea el público con
 * la app de su banco), cómo va la votación y la narración por voz con subtítulos.
 */
export function Stage({ showId }: { showId: string }) {
  const narrator = useNarrator();
  const [cheers, setCheers] = useState<Cheer[]>([]);
  const pendingNarration = useRef<string | null>(null);
  const sound = useRef<{ chime: (m: Mood, cents: number) => void; fanfare: (m: Mood) => void } | null>(null);

  const onEvent = useCallback(
    (e: StoryEvent) => {
      const text = describeEvent(e);
      if (e.type === 'VoteCounted' || e.type === 'LateSupportReceived') {
        const key = e.payload['optionKey'];
        const cheer = { id: e.sequence, text, optionKey: (typeof key === 'string' ? key : null) as OptionKey | null };
        setCheers((list) => [cheer, ...list].slice(0, 4));
        if (cheer.optionKey) sound.current?.chime(cheer.optionKey, Number(e.payload['amountCents'] ?? 0));
      }
      if (e.type === 'VotingClosed') {
        const winner = (e.payload['winner'] as { key?: OptionKey } | undefined)?.key;
        if (winner) sound.current?.fanfare(winner);
      }
      if (e.type === 'ChapterOpened') pendingNarration.current = String(e.payload['chapterId'] ?? '');
      if (e.type === 'VotingClosed') narrator.say([text]);
      announce(text);
    },
    [narrator],
  );

  const { show, error, connection } = useShowLive(showId, onEvent);
  const chapter = show ? currentChapter(show) : null;
  const music = useMusic(show);
  sound.current = music;

  // Narrar el capítulo nuevo cuando la vista ya lo trae.
  useEffect(() => {
    if (chapter && pendingNarration.current === chapter.id) {
      pendingNarration.current = null;
      narrator.say(narration(chapter));
    }
  }, [chapter, narrator]);

  const controls = (
    <div className="stage-controls" role="group" aria-label="Sonido">
      {narrator.available && (
        <button type="button" className="ghost" aria-pressed={narrator.enabled} onClick={narrator.toggle}>
          {narrator.enabled ? 'Narración: activa' : 'Activar narración'}
        </button>
      )}
      {music.available && (
        <>
          <button type="button" className="ghost" aria-pressed={music.playing} onClick={music.toggle}>
            {music.playing ? 'Música: sonando' : 'Activar música'}
          </button>
          <label className="volume">
            <span>Volumen</span>
            <input
              type="range"
              min={0}
              max={1}
              step={0.05}
              value={music.volume}
              onChange={(e) => music.changeVolume(Number(e.target.value))}
            />
          </label>
        </>
      )}
    </div>
  );

  if (!show) {
    return (
      <Layout connection={connection} wide>
        <p className={error ? 'error-banner' : 'muted'} role={error ? 'alert' : undefined}>
          {error ?? 'Abriendo el telón…'}
        </p>
      </Layout>
    );
  }

  return (
    <Layout connection={connection} wide aside={controls}>
      <div className="stage">
        <header className="stage-head">
          <h1>{show.title}</h1>
          <p className="stage-total" data-testid="raised">
            <span className="muted">Recaudado</span> <strong>{formatCents(show.raisedCents)}</strong>{' '}
            <span className="muted">
              · {show.payments} {show.payments === 1 ? 'pago' : 'pagos'}
            </span>
          </p>
        </header>

        {music.playing && (
          <p className="music-caption" data-testid="music">
            <span aria-hidden="true">♪</span> {music.description}
          </p>
        )}
        {error && (
          <p className="error-banner" role="alert">
            {error}
          </p>
        )}

        {show.stage === 'voting' && chapter && <VotingStage show={show} chapter={chapter} />}
        {show.stage === 'writing' && <WritingStage show={show} />}
        {show.stage === 'finished' && <FinishedStage show={show} />}

        <ol className="cheers" aria-hidden="true">
          {cheers.map((c) => (
            <li key={c.id} className={c.optionKey ? optionIdentity[c.optionKey].className : undefined}>
              {c.text}
            </li>
          ))}
        </ol>
      </div>

      {narrator.caption && (
        <p className="caption" aria-hidden="true" data-testid="caption">
          {narrator.caption}
        </p>
      )}
    </Layout>
  );
}

function ChapterText({ chapter }: { chapter: ChapterView }) {
  return (
    <article className="chapter" aria-labelledby={`cap-${chapter.id}`}>
      <p className="eyebrow">{chapter.options.length ? `Capítulo ${chapter.number}` : 'Final'}</p>
      <h2 id={`cap-${chapter.id}`}>{chapter.title}</h2>
      {chapter.text.split(/\n+/).map((p, i) => (
        <p key={i}>{p}</p>
      ))}
    </article>
  );
}

function VotingStage({ show, chapter }: { show: ShowView; chapter: ChapterView }) {
  const voteUrl = `${window.location.origin}/v/${show.id}`;
  return (
    <div className="stage-grid">
      <div className="stage-story">
        <ChapterText chapter={chapter} />
        <section aria-labelledby="count-title">
          <h2 id="count-title" className="section-title">
            Cómo va
          </h2>
          <VotingClock chapter={chapter} />
          <Tallies chapter={chapter} large />
        </section>
      </div>
      <section className="vote-panel" aria-labelledby="vote-title">
        <h2 id="vote-title">¿Cómo sigue? Escanea con la app de tu banco</h2>
        <p className="muted">
          Cada voto cuesta <strong>{show.votePriceLabel}</strong> con CoDi. Gana la opción con más dinero.
        </p>
        <div className="qr-grid">
          {chapter.options.map((o) => (
            <OptionQr key={`${chapter.id}-${o.key}`} chapter={chapter} optionKey={o.key} label={o.label} />
          ))}
        </div>
        <div className="phone-cta">
          <Qr value={voteUrl} label={`Código QR para votar desde el celular: ${voteUrl}`} size={110} />
          <p>
            ¿Prefieres que el cobro te llegue al celular? Escanea aquí o abre{' '}
            <strong>{voteUrl.replace(/^https?:\/\//, '')}</strong>
          </p>
        </div>
      </section>
    </div>
  );
}

/** QR CoDi de una opción. El servidor reutiliza el mismo cobro mientras esté vigente. */
function OptionQr({ chapter, optionKey, label }: { chapter: ChapterView; optionKey: OptionKey; label: string }) {
  const [ticket, setTicket] = useState<VoteTicket | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [simulating, setSimulating] = useState(false);
  const id = optionIdentity[optionKey];

  useEffect(() => {
    let alive = true;
    let timer: ReturnType<typeof setTimeout> | undefined;
    const load = async () => {
      try {
        const t = await api.requestVote(chapter.id, optionKey, 'qr');
        if (!alive) return;
        setTicket(t);
        setError(null);
        // Pedir otro poco antes de que venza (el servidor devuelve el mismo si sigue vigente).
        const msLeft = Date.parse(t.expiresAt) - Date.now() - 30_000;
        timer = setTimeout(() => void load(), Math.max(10_000, msLeft));
      } catch (e) {
        if (!alive) return;
        setError(e instanceof ApiError ? e.message : 'No se pudo generar el QR');
        timer = setTimeout(() => void load(), 5_000);
      }
    };
    void load();
    return () => {
      alive = false;
      clearTimeout(timer);
    };
  }, [chapter.id, optionKey]);

  const simulate = async () => {
    if (!ticket) return;
    setSimulating(true);
    try {
      await api.simulatePayment(ticket.paymentRequestId);
    } finally {
      setSimulating(false);
    }
  };

  return (
    <figure className={`option-qr ${id.className}`}>
      <figcaption>
        <OptionMark optionKey={optionKey} size="lg" />
        <span>{label}</span>
      </figcaption>
      {ticket?.qrString ? (
        <Qr
          value={ticket.qrString}
          label={`Código QR CoDi para votar por la opción ${id.letter} (${id.shapeName}), ${ticket.amountLabel}`}
          size={170}
        />
      ) : (
        <div className="qr-placeholder" aria-hidden="true" />
      )}
      {error && <p className="error-msg visible">{error}</p>}
      {boot.simulator && ticket && (
        <button type="button" className="ghost small" onClick={() => void simulate()} disabled={simulating}>
          Simular pago<span className="visually-hidden"> por {id.letter}</span> (demo)
        </button>
      )}
    </figure>
  );
}

function WritingStage({ show }: { show: ShowView }) {
  const last = show.chapters.at(-1);
  const decision = last ? decisionSentence(last) : null;
  const next = (last?.number ?? 0) + 1;
  const name = writerName();
  const writer = name ? `${name} está escribiendo` : 'Escribiendo';
  return (
    <section className="writing" aria-labelledby="writing-title">
      {decision && <p className="decision">{decision}</p>}
      <h2 id="writing-title">
        <span className="quill" aria-hidden="true">
          ✒️
        </span>{' '}
        {writer} {last ? `el capítulo ${next}…` : 'el primer capítulo…'}
      </h2>
      <p className="muted">La historia sigue por donde decidió la sala. Unos segundos.</p>
    </section>
  );
}

function FinishedStage({ show }: { show: ShowView }) {
  const mural = useMural(show);
  return (
    <section className="finished" aria-labelledby="fin-title">
      <h2 id="fin-title">Fin</h2>
      <p className="lead">
        La sala escribió esta historia con {show.payments} {show.payments === 1 ? 'pago' : 'pagos'} CoDi:{' '}
        {formatCents(show.raisedCents)}.
      </p>
      <h3>El mural que pintó la sala</h3>
      <MuralLegend />
      <MuralView mural={mural} compact />
      <h3>La historia completa</h3>
      <ol className="story-recap">
        {show.chapters.map((c) => (
          <li key={c.id}>
            <h3>
              {c.options.length ? `Capítulo ${c.number}: ` : 'Final: '}
              {c.title}
            </h3>
            {c.text.split(/\n+/).map((p, i) => (
              <p key={i}>{p}</p>
            ))}
            {c.decided && <p className="decision">{decisionSentence(c)}</p>}
          </li>
        ))}
      </ol>
    </section>
  );
}
