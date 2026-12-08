import { type FormEvent, useCallback, useEffect, useRef, useState } from 'react';
import { api, ApiError, type Channel, type ChapterView, type OptionKey, type ShowView, type StoryEvent, type VoteStatus, type VoteTicket } from '../api';
import { boot } from '../boot';
import { ChapterIllustration } from '../components/ChapterIllustration';
import { FinishedStory } from '../components/FinishedStory';
import { Layout } from '../components/Layout';
import { OptionMark } from '../components/OptionMark';
import { Qr } from '../components/Qr';
import { Tallies } from '../components/Tallies';
import { VotingClock } from '../components/VotingClock';
import { announce } from '../lib/announcer';
import { describeEvent } from '../lib/events';
import { clock, currentChapter, decisionSentence, narration, phoneDigits } from '../lib/format';
import { useShowLive } from '../lib/live';
import { optionIdentity } from '../lib/options';
import { useNarrator } from '../lib/speech';
import { useNow } from '../lib/use-now';
import { ticketFromStatus } from '../lib/vote-ticket';

type TextSize = 'normal' | 'grande' | 'enorme';
const SIZES: TextSize[] = ['normal', 'grande', 'enorme'];
const SIZE_KEY = 'telon.textSize';
/** Al volver de la página de pago con tarjeta, Pey regresa a /v/{id}?voto={paymentRequestId}. */
const RETURN_PARAM = 'voto';


/**
 * Votar desde el celular: leer (o escuchar) el capítulo, elegir opción y pagar con CoDi
 * por notificación al celular (o QR). Confirma «tu voto contó» cuando el banco avisa.
 */
export function Vote({ showId }: { showId: string }) {
  const narrator = useNarrator();
  const [size, setSize] = useState<TextSize>(() => (localStorage.getItem(SIZE_KEY) as TextSize | null) ?? 'normal');
  const [ticket, setTicket] = useState<VoteTicket | null>(null);
  const [status, setStatus] = useState<VoteStatus | null>(null);

  const checkStatus = useRef<() => void>(() => undefined);
  const onEvent = useCallback((e: StoryEvent) => {
    if (e.type === 'VoteCounted' || e.type === 'LateSupportReceived') checkStatus.current();
    if (e.type === 'ChapterOpened' || e.type === 'VotingClosed' || e.type === 'ShowFinished') announce(describeEvent(e));
  }, []);
  const { show, error, connection } = useShowLive(showId, onEvent);
  const chapter = show ? currentChapter(show) : null;

  useEffect(() => {
    localStorage.setItem(SIZE_KEY, size);
  }, [size]);

  // De regreso de la página de pago con tarjeta: recupera el voto para decir si ya contó.
  const returning = useRef(new URLSearchParams(window.location.search).get(RETURN_PARAM));
  useEffect(() => {
    const voteId = returning.current;
    if (!voteId || !show) return;
    returning.current = null;
    void api
      .voteStatus(voteId)
      .then((s) => {
        const restored = ticketFromStatus(show, s);
        if (restored) {
          setTicket(restored);
          setStatus(s);
        }
      })
      .catch(() => undefined);
  }, [show]);

  // Estado de un cobro personal pendiente (celular o tarjeta): pregunta al recibir un voto y cada 3 s.
  useEffect(() => {
    if (!ticket || ticket.channel === 'CODI_QR') return;
    let alive = true;
    const check = async () => {
      try {
        const s = await api.voteStatus(ticket.paymentRequestId);
        if (alive) setStatus(s);
      } catch {
        // siguiente intento
      }
    };
    checkStatus.current = () => void check();
    const id = setInterval(() => void check(), 3000);
    return () => {
      alive = false;
      clearInterval(id);
      checkStatus.current = () => undefined;
    };
  }, [ticket]);

  const reset = () => {
    setTicket(null);
    setStatus(null);
    const url = new URL(window.location.href);
    if (url.searchParams.has(RETURN_PARAM)) {
      url.searchParams.delete(RETURN_PARAM);
      history.replaceState(null, '', url);
    }
  };

  if (!show) {
    return (
      <Layout connection={connection}>
        <p className={error ? 'error-banner' : 'muted'} role={error ? 'alert' : undefined}>
          {error ?? 'Cargando la función…'}
        </p>
      </Layout>
    );
  }

  const listen = () => {
    if (!chapter) return;
    if (narrator.caption) narrator.stop();
    else narrator.say(narration(chapter), true);
  };

  return (
    <Layout connection={connection}>
      <div className={`reader text-${size}`}>
        <h1 className="show-title">{show.title}</h1>
        {error && (
          <p className="error-banner" role="alert">
            {error}
          </p>
        )}

        <div className="reader-tools" role="group" aria-label="Lectura">
          {narrator.available && chapter && (
            <button type="button" className="ghost" onClick={listen} aria-pressed={narrator.caption !== null}>
              {narrator.caption ? 'Detener lectura' : 'Escuchar capítulo'}
            </button>
          )}
          <fieldset className="size-picker">
            <legend>Tamaño de letra</legend>
            {SIZES.map((s) => (
              <label key={s}>
                <input type="radio" name="size" value={s} checked={size === s} onChange={() => setSize(s)} />
                {s}
              </label>
            ))}
          </fieldset>
        </div>

        {ticket && chapter ? (
          <TicketView
            show={show}
            chapter={chapter}
            ticket={ticket}
            status={status}
            onDone={reset}
          />
        ) : (
          <>
            {chapter && show.stage !== 'finished' && <ChapterReading chapter={chapter} />}
            {show.stage === 'voting' && chapter && <VoteForm show={show} chapter={chapter} onTicket={setTicket} />}
            {show.stage === 'writing' && <Writing show={show} />}
            {show.stage === 'finished' && <FinishedStory show={show} shareable />}
          </>
        )}
      </div>
    </Layout>
  );
}

function ChapterReading({ chapter }: { chapter: ChapterView }) {
  return (
    <article className="chapter" aria-labelledby={`cap-${chapter.id}`}>
      <ChapterIllustration chapter={chapter} />
      <p className="eyebrow">{chapter.options.length ? `Capítulo ${chapter.number}` : 'Final'}</p>
      <h2 id={`cap-${chapter.id}`}>{chapter.title}</h2>
      {chapter.text.split(/\n+/).map((p, i) => (
        <p key={i}>{p}</p>
      ))}
    </article>
  );
}

function Writing({ show }: { show: ShowView }) {
  const last = show.chapters.at(-1);
  const decision = last ? decisionSentence(last) : null;
  return (
    <section className="writing" aria-labelledby="writing-title">
      {decision && <p className="decision">{decision}</p>}
      <h2 id="writing-title">Escribiendo el siguiente capítulo…</h2>
      <p className="muted">Esta página se actualiza sola.</p>
    </section>
  );
}

function VoteForm({
  show,
  chapter,
  onTicket,
}: {
  show: ShowView;
  chapter: ChapterView;
  onTicket: (t: VoteTicket) => void;
}) {
  const [option, setOption] = useState<OptionKey | null>(null);
  const [channel, setChannel] = useState<Channel>('push');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const submit = async (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    const form = new FormData(e.currentTarget);
    const chosen = form.get('option') as OptionKey | null;
    if (!chosen) return;
    setBusy(true);
    setError(null);
    try {
      const phone = channel === 'push' ? phoneDigits(String(form.get('phone') ?? '')) : undefined;
      onTicket(await api.requestVote(chapter.id, chosen, channel, phone));
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'No se pudo pedir el cobro. Intenta de nuevo.');
    } finally {
      setBusy(false);
    }
  };

  const letter = option ? optionIdentity[option].letter : null;
  return (
    <form className="vote-form" onSubmit={(e) => void submit(e)} aria-labelledby="vote-title">
      <h2 id="vote-title">¿Cómo sigue la historia?</h2>
      <VotingClock chapter={chapter} />
      <fieldset className="options">
        <legend>Elige una opción. Cada voto cuesta {show.votePriceLabel}.</legend>
        {chapter.options.map((o) => (
          <label key={o.key} className={`option-card ${optionIdentity[o.key].className}`}>
            <input
              type="radio"
              name="option"
              value={o.key}
              required
              checked={option === o.key}
              onChange={() => setOption(o.key)}
            />
            <OptionMark optionKey={o.key} size="lg" />
            <span>{o.label}</span>
          </label>
        ))}
      </fieldset>

      <fieldset className="channels">
        <legend>¿Cómo quieres pagar?</legend>
        <label>
          <input type="radio" name="channel" value="push" checked={channel === 'push'} onChange={() => setChannel('push')} />
          Me llega el cobro al celular (CoDi)
        </label>
        <label>
          <input type="radio" name="channel" value="qr" checked={channel === 'qr'} onChange={() => setChannel('qr')} />
          Ver un código QR
        </label>
        <label>
          <input type="radio" name="channel" value="link" checked={channel === 'link'} onChange={() => setChannel('link')} />
          Con tarjeta (si tu banco no tiene CoDi)
        </label>
      </fieldset>

      {channel === 'push' && (
        <div className="field">
          <label htmlFor="phone">Tu celular (10 dígitos)</label>
          <span id="phone-hint" className="hint">
            El de tu cuenta con CoDi. Solo se usa para enviarte este cobro.
          </span>
          <input
            id="phone"
            name="phone"
            type="tel"
            inputMode="numeric"
            autoComplete="tel-national"
            required
            pattern="\+?[\d ]{10,18}"
            aria-describedby="phone-hint"
            data-error="phone-error"
          />
          <span id="phone-error" className="error-msg">
            Escribe un celular de 10 dígitos.
          </span>
        </div>
      )}

      {error && (
        <p className="error-banner" role="alert">
          {error}
        </p>
      )}
      <button type="submit" className="primary big" disabled={busy}>
        {busy ? 'Pidiendo el cobro…' : letter ? `Votar por ${letter} con ${show.votePriceLabel}` : 'Votar'}
      </button>
      <Tallies chapter={chapter} />
    </form>
  );
}

function TicketView({
  show,
  chapter,
  ticket,
  status,
  onDone,
}: {
  show: ShowView;
  chapter: ChapterView;
  ticket: VoteTicket;
  status: VoteStatus | null;
  onDone: () => void;
}) {
  const heading = useRef<HTMLHeadingElement>(null);
  const now = useNow();
  const [simulating, setSimulating] = useState(false);
  const id = optionIdentity[ticket.option.key];
  const isPush = ticket.channel === 'CODI_PUSH';
  const isLink = ticket.channel === 'LINK';
  const paid = status?.paid === true;
  const sameChapter = chapter.id === ticket.chapterId;
  const closed = !sameChapter || chapter.status !== 'voting';
  const left = (Date.parse(ticket.expiresAt) - now) / 1000;

  const title = paid
    ? `¡Tu voto por ${id.letter} contó!`
    : closed
      ? 'La votación ya cerró'
      : isPush
        ? 'Revisa la app de tu banco'
        : isLink
          ? `Paga con tarjeta para votar por ${id.letter}`
          : `Escanea para votar por ${id.letter}`;

  useEffect(() => {
    heading.current?.focus();
    if (paid) announce(title);
  }, [title, paid]);

  const simulate = async () => {
    setSimulating(true);
    try {
      await api.simulatePayment(ticket.paymentRequestId);
    } finally {
      setSimulating(false);
    }
  };

  return (
    <section className={`ticket ${id.className}`} aria-labelledby="ticket-title">
      <h2 id="ticket-title" ref={heading} tabIndex={-1}>
        {title}
      </h2>
      <p className="ticket-choice">
        <OptionMark optionKey={ticket.option.key} size="lg" /> {ticket.option.label}
      </p>

      {paid ? (
        <>
          <p className="lead">Pagaste {ticket.amountLabel}. Mira la pantalla: tu voto ya está en la cuenta.</p>
          <p>
            Tu pago pintó un <span aria-hidden="true">{id.shape}</span> {id.shapeName} en el{' '}
            <a href={`/m/${show.id}`}>mural colectivo</a>.
          </p>
          {sameChapter && <Tallies chapter={chapter} />}
        </>
      ) : closed ? (
        <p>
          {decisionSentence(show.chapters.find((c) => c.id === ticket.chapterId) ?? chapter) ??
            'Ya hay un capítulo nuevo.'}{' '}
          Si aún no pagaste, ya no hace falta.
        </p>
      ) : isLink ? (
        <>
          {ticket.paymentUrl && !boot.simulator ? (
            <>
              <p className="lead">
                Te llevamos a la página de pago segura de Pey por <strong>{ticket.amountLabel}</strong>. Al terminar
                regresas aquí y te decimos si tu voto contó.
              </p>
              <p>
                <a className="button primary big" href={ticket.paymentUrl}>
                  Pagar {ticket.amountLabel} con tarjeta
                </a>
              </p>
            </>
          ) : (
            <p className="lead">
              Tu voto con tarjeta por <strong>{ticket.amountLabel}</strong> está pendiente.
            </p>
          )}
          <p className="muted" role="status">
            Esperando la confirmación del pago…
          </p>
        </>
      ) : isPush ? (
        <>
          <p className="lead">
            Te enviamos un cobro CoDi de <strong>{ticket.amountLabel}</strong> al {ticket.phone}. Ábrelo en la app de
            tu banco y acéptalo.
          </p>
          <p className="muted">
            Referencia {ticket.numRef} · vence en <time dateTime={`PT${Math.max(0, Math.round(left))}S`}>{clock(left)}</time>
          </p>
          <p className="muted" role="status">
            Esperando la confirmación del banco…
          </p>
        </>
      ) : (
        <>
          {ticket.qrString && (
            <Qr
              value={ticket.qrString}
              label={`Código QR CoDi para votar por la opción ${id.letter}, ${ticket.amountLabel}`}
              size={240}
            />
          )}
          <p>
            Escanéalo con la app de tu banco desde otro dispositivo (o en la pantalla grande). Tu voto aparecerá en la
            pantalla en cuanto el banco confirme.
          </p>
        </>
      )}

      <div className="actions">
        {boot.simulator && !paid && !closed && (
          <button type="button" className="ghost" onClick={() => void simulate()} disabled={simulating}>
            {isLink ? 'Simular pago con tarjeta (demo)' : 'Simular pago del banco (demo)'}
          </button>
        )}
        <button type="button" className={paid || closed ? 'primary' : 'ghost'} onClick={onDone}>
          {closed ? 'Ver el capítulo nuevo' : paid ? 'Votar otra vez' : 'Elegir otra opción'}
        </button>
      </div>
    </section>
  );
}
