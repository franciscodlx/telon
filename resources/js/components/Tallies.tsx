import type { ChapterView } from '../api';
import { formatCents, shares, tallyOf } from '../lib/format';
import { optionIdentity } from '../lib/options';
import { OptionMark } from './OptionMark';

/**
 * Cómo va la votación: barra por opción + cifras en texto. La barra es decorativa; el texto
 * («$30.00 · 3 votos · 75 %») es lo que se lee. Ganadora/puntera marcada con palabra, no color.
 */
export function Tallies({ chapter, large = false }: { chapter: ChapterView; large?: boolean }) {
  const pct = shares(chapter);
  const winner = chapter.decided ?? chapter.leader;
  const raised = chapter.raisedCents > 0;
  return (
    <ul className={`tallies${large ? ' tallies-lg' : ''}`} aria-label="Cómo va la votación">
      {chapter.options.map((o) => {
        const t = tallyOf(chapter, o.key);
        const share = pct[o.key] ?? 0;
        const isWinner = raised && winner === o.key;
        return (
          <li key={o.key} className={optionIdentity[o.key].className} data-testid={`tally-${o.key}`}>
            <div className="tally-head">
              <OptionMark optionKey={o.key} />
              <span className="tally-label">{o.label}</span>
              {isWinner && <span className="pill">{chapter.decided ? 'Elegida' : 'Va ganando'}</span>}
            </div>
            <div className="bar" aria-hidden="true">
              <span style={{ inlineSize: `${share}%` }} />
            </div>
            <p className="tally-numbers">
              {formatCents(t.amountCents)} · {t.votes} {t.votes === 1 ? 'voto' : 'votos'} · {share} %
            </p>
          </li>
        );
      })}
    </ul>
  );
}
