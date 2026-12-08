/** Configuración que el servidor inyecta en la página (ver PageController). */
export interface Realtime {
  key: string;
  host: string;
  port: number;
  scheme: 'http' | 'https';
}

export interface Boot {
  page: 'home' | 'operator' | 'stage' | 'vote' | 'mural';
  showId: string | null;
  simulator: boolean;
  writer: 'muse' | 'claude' | 'scripted';
  realtime: Realtime | null;
}

const fallback: Boot = { page: 'home', showId: null, simulator: false, writer: 'scripted', realtime: null };

function read(): Boot {
  const el = typeof document === 'undefined' ? null : document.getElementById('telon-boot');
  if (!el?.textContent) return fallback;
  try {
    return { ...fallback, ...(JSON.parse(el.textContent) as Partial<Boot>) };
  } catch {
    return fallback;
  }
}

export const boot: Boot = read();

/** Nombre del narrador para la pantalla («Muse está escribiendo…»); el guion no se nombra. */
export const writerName = (): string | null =>
  boot.writer === 'muse' ? 'Muse' : boot.writer === 'claude' ? 'Claude' : null;
