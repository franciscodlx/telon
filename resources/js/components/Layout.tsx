import type { ReactNode } from 'react';
import type { Connection } from '../lib/live';

/** Encabezado común + <main id="contenido"> (destino del enlace «Saltar al contenido»). */
export function Layout({
  children,
  connection,
  wide = false,
  aside,
}: {
  children: ReactNode;
  connection?: Connection;
  wide?: boolean;
  aside?: ReactNode;
}) {
  return (
    <>
      <header className="topbar">
        <a className="brand" href="/">
          <span aria-hidden="true">🎭</span> Telón
        </a>
        {aside}
        {connection && <ConnectionBadge connection={connection} />}
      </header>
      <main id="contenido" tabIndex={-1} className={wide ? 'wide' : undefined}>
        {children}
      </main>
    </>
  );
}

/** Estado de la conexión en texto (no solo color). */
export function ConnectionBadge({ connection }: { connection: Connection }) {
  const label = { live: 'En vivo', polling: 'Actualizando cada 2 s', connecting: 'Conectando…' }[connection];
  return (
    <span className={`badge conn-${connection}`} data-testid="connection">
      <span aria-hidden="true" className="dot" /> {label}
    </span>
  );
}
