import { useEffect, useState } from 'react';
import { api, type ShowStats, type ShowView } from '../api';
import { statRows } from '../lib/stats';

/**
 * «Los números de la función» (ADR 0018): medidos en esta función, no en una presentación.
 * Se vuelve a pedir cuando cambia la bitácora (nuevo pago, cierre, capítulo).
 */
export function ShowNumbers({ show, headingLevel = 3 }: { show: ShowView; headingLevel?: 2 | 3 }) {
  const [stats, setStats] = useState<ShowStats | null>(null);

  useEffect(() => {
    let alive = true;
    api
      .stats(show.id)
      .then((s) => alive && setStats(s))
      .catch(() => undefined);
    return () => {
      alive = false;
    };
  }, [show.id, show.lastSequence]);

  const Heading = headingLevel === 2 ? 'h2' : 'h3';
  return (
    <section className="show-numbers" aria-labelledby={`numeros-${show.id}`} data-testid="show-numbers">
      <Heading id={`numeros-${show.id}`}>Los números de la función</Heading>
      {stats ? (
        <dl>
          {statRows(stats).map(([term, value]) => (
            <div key={term}>
              <dt>{term}</dt>
              <dd>{value}</dd>
            </div>
          ))}
        </dl>
      ) : (
        <p className="muted">Contando…</p>
      )}
    </section>
  );
}
