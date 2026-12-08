import { useState } from 'react';
import type { ShowView } from '../api';
import { announce } from '../lib/announcer';
import { decisionSentence, formatCents } from '../lib/format';
import { ChapterIllustration } from './ChapterIllustration';
import { MuralLegend, MuralView, useMural } from './MuralView';
import { ShowNumbers } from './ShowNumbers';

/**
 * El final: lo que la sala pagó por escribir. En la pantalla grande y en cada celular («llévate la
 * historia»), con el mural y la historia completa con cada decisión del público.
 */
export function FinishedStory({ show, shareable = false }: { show: ShowView; shareable?: boolean }) {
  const mural = useMural(show);
  return (
    <section className="finished" aria-labelledby="fin-title">
      <h2 id="fin-title">Fin</h2>
      <p className="lead">
        La sala escribió esta historia con {show.payments} {show.payments === 1 ? 'pago' : 'pagos'}:{' '}
        {formatCents(show.raisedCents)}.
      </p>
      {shareable && <ShareStory show={show} />}
      <ShowNumbers show={show} />
      <h3>El mural que pintó la sala</h3>
      <MuralLegend />
      <MuralView mural={mural} compact />
      <h3>La historia completa</h3>
      <ol className="story-recap">
        {show.chapters.map((c) => (
          <li key={c.id}>
            <h4>
              {c.options.length ? `Capítulo ${c.number}: ` : 'Final: '}
              {c.title}
            </h4>
            <ChapterIllustration chapter={c} />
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

/** Compartir con la hoja nativa del celular; si no existe, copiar la liga. */
function ShareStory({ show }: { show: ShowView }) {
  const [copied, setCopied] = useState(false);
  const url = `${window.location.origin}/v/${show.id}`;
  const share = async () => {
    const data = { title: `Telón · ${show.title}`, text: 'La historia que escribimos pagando con CoDi', url };
    if (typeof navigator.share === 'function') {
      try {
        await navigator.share(data);
        return;
      } catch {
        // La persona canceló o el navegador no pudo: se copia la liga.
      }
    }
    try {
      await navigator.clipboard.writeText(url);
      setCopied(true);
      announce('Liga copiada.');
    } catch {
      setCopied(false);
    }
  };
  return (
    <p className="actions">
      <button type="button" className="primary" onClick={() => void share()}>
        Compartir la historia
      </button>
      {copied && <span className="muted">Liga copiada: {url}</span>}
    </p>
  );
}
