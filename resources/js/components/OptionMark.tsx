import type { OptionKey } from '../api';
import { optionIdentity } from '../lib/options';

/** Letra + figura de la opción. La figura es decorativa; la letra se lee. */
export function OptionMark({ optionKey, size = 'md' }: { optionKey: OptionKey; size?: 'md' | 'lg' }) {
  const id = optionIdentity[optionKey];
  return (
    <span className={`mark ${id.className} mark-${size}`}>
      <span aria-hidden="true" className="shape">
        {id.shape}
      </span>
      <span className="letter">{id.letter}</span>
    </span>
  );
}
