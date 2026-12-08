import { useEffect, useState } from 'react';
import { illustrationUrl, type Mural, muralApi, type MuralPanel, type ShowView } from '../api';
import { panelSummary, polygonPoints, type Shape, shapeFor } from '../lib/mural';
import { optionIdentity } from '../lib/options';

/** Pide el mural de nuevo cada vez que la función cambia (un pago, un capítulo nuevo). */
export function useMural(show: ShowView | null): Mural | null {
  const [mural, setMural] = useState<Mural | null>(null);
  const showId = show?.id;
  const version = show
    ? `${show.payments}-${show.chapters.length}-${show.currentChapterId}-${show.stage}-${show.chapters.filter((c) => c.illustrated).length}`
    : '';
  useEffect(() => {
    if (!showId) return;
    let alive = true;
    muralApi
      .get(showId)
      .then((m) => {
        if (alive) setMural(m);
      })
      .catch(() => undefined);
    return () => {
      alive = false;
    };
  }, [showId, version]);
  return mural;
}

function ShapeMark({ shape }: { shape: Shape }) {
  const cls = shape.late ? 'stroke late' : `stroke ${optionIdentity[shape.option].className}`;
  if (shape.kind === 'circle')
    return <circle className={cls} cx={shape.x} cy={shape.y} r={shape.size / 2} opacity={shape.opacity} />;
  return <polygon className={cls} points={polygonPoints(shape)} opacity={shape.opacity} />;
}

function Panel({ panel }: { panel: MuralPanel }) {
  const summary = panelSummary(panel);
  const decided = panel.decided ? optionIdentity[panel.decided] : null;
  return (
    <figure className={`mural-panel${decided ? ` ${decided.className} decided` : ''}`}>
      <svg viewBox="0 0 100 100" role="img" aria-label={summary} preserveAspectRatio="xMidYMid meet">
        <rect className="canvas" x="0" y="0" width="100" height="100" rx="4" />
        {panel.illustrated && (
          <image
            href={illustrationUrl(panel.chapterId)}
            x="0"
            y="0"
            width="100"
            height="100"
            preserveAspectRatio="xMidYMid slice"
            opacity="0.4"
          />
        )}
        {panel.strokes.map((s) => (
          <ShapeMark key={s.seed} shape={shapeFor(s)} />
        ))}
      </svg>
      <figcaption>
        <span className="panel-number">{panel.isFinal ? 'Final' : `Cap. ${panel.number}`}</span> {panel.title}
        {decided && (
          <span className="panel-winner">
            {' '}
            · ganó <span aria-hidden="true">{decided.shape}</span>
            {decided.letter}
          </span>
        )}
        <span className="muted"> · {panel.strokes.length} {panel.strokes.length === 1 ? 'trazo' : 'trazos'}</span>
      </figcaption>
    </figure>
  );
}

/** Mural colectivo (caso 12): un panel por capítulo; cada pago, una figura. */
export function MuralView({ mural, compact = false }: { mural: Mural | null; compact?: boolean }) {
  if (!mural) return <p className="muted">Preparando el mural…</p>;
  return (
    <div className={`mural${compact ? ' mural-compact' : ''}`} data-testid="mural">
      {mural.panels.map((p) => (
        <Panel key={p.chapterId} panel={p} />
      ))}
    </div>
  );
}

export function MuralLegend() {
  return (
    <p className="mural-legend">
      Cada pago pinta una figura: <span className="opt-a legend-item">● A</span>{' '}
      <span className="opt-b legend-item">▲ B</span> <span className="opt-c legend-item">■ C</span>. Más dinero, figura
      más grande; las tenues llegaron después del cierre.
    </p>
  );
}
