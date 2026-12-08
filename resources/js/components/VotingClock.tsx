import type { ChapterView } from '../api';
import { clock, formatCents } from '../lib/format';
import { useNow } from '../lib/use-now';

/** Tiempo restante y meta de la votación. No es región viva: anunciar cada segundo sería ruido. */
export function VotingClock({ chapter }: { chapter: ChapterView }) {
  const now = useNow();
  const left = chapter.votingEndsAt ? (Date.parse(chapter.votingEndsAt) - now) / 1000 : null;
  return (
    <p className="voting-clock">
      {left !== null && (
        <span>
          Cierra en <time dateTime={`PT${Math.max(0, Math.round(left))}S`}>{clock(left)}</time>
        </span>
      )}
      {chapter.goalCents !== null && <span>Meta por opción: {formatCents(chapter.goalCents)}</span>}
      {left === null && chapter.goalCents === null && <span>El operador cierra la votación</span>}
    </p>
  );
}
