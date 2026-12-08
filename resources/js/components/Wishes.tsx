import type { ChapterView, ShowView } from '../api';
import { optionIdentity } from '../lib/options';
import { OptionMark } from './OptionMark';

/** El encargo que este capítulo cumple: alguien del público pagó por él (ADR 0017). */
export function WishFulfilled({ chapter }: { chapter: ChapterView }) {
  if (!chapter.wish) return null;
  return (
    <p className="wish-fulfilled">
      <span className="wish-tag">Encargo del público</span> «{chapter.wish}»
    </p>
  );
}

/** Encargos pagados del capítulo en votación: se cumple el primero de la opción que gane. */
export function WishesInPlay({ show }: { show: ShowView }) {
  if (!show.wishesEnabled || show.wishes.length === 0) return null;
  return (
    <section className="wishes" aria-labelledby="wishes-title">
      <h3 id="wishes-title" className="section-title">
        Encargos en juego
      </h3>
      <ul>
        {show.wishes.map((w, i) => (
          <li key={`${w.optionKey}-${i}`} className={optionIdentity[w.optionKey].className}>
            <OptionMark optionKey={w.optionKey} />
            <span>
              «{w.wish}» <span className="muted">· si gana {optionIdentity[w.optionKey].letter}</span>
            </span>
          </li>
        ))}
      </ul>
    </section>
  );
}
