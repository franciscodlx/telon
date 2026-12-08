/** Cliente de la API de Telón. Tipos espejo de GetShowView / VoteTicket / GetVoteStatus. */
export type OptionKey = 'a' | 'b' | 'c';

export interface StoryOption {
  key: OptionKey;
  label: string;
}

export interface Tally {
  key: OptionKey;
  amountCents: number;
  votes: number;
}

export interface ChapterView {
  id: string;
  number: number;
  title: string;
  text: string;
  status: 'voting' | 'decided' | 'final';
  options: StoryOption[];
  tallies: Tally[];
  leader: OptionKey | null;
  decided: OptionKey | null;
  closeReason: 'goal' | 'deadline' | 'manual' | null;
  votingEndsAt: string | null;
  goalCents: number | null;
  raisedCents: number;
  /** Tiene ilustración en /media/chapters/{id} (Muse Image o cartel guionado). */
  illustrated?: boolean;
  /** Encargo del público que este capítulo cumple (ADR 0017). */
  wish?: string | null;
}

export interface WishInPlay {
  optionKey: OptionKey;
  wish: string;
}

export interface ShowView {
  id: string;
  title: string;
  premise: string;
  status: 'live' | 'finished';
  stage: 'writing' | 'voting' | 'finished';
  votePriceCents: number;
  votePriceLabel: string;
  goalCents: number | null;
  wishesEnabled: boolean;
  wishPriceCents: number;
  wishPriceLabel: string;
  wishes: WishInPlay[];
  voteSeconds: number | null;
  maxChapters: number;
  raisedCents: number;
  raisedLabel: string;
  payments: number;
  currentChapterId: string | null;
  chapters: ChapterView[];
  lastSequence: number;
}

export interface StoryEvent {
  sequence: number;
  type: string;
  payload: Record<string, unknown>;
  occurredAt: string;
}

export type Channel = 'qr' | 'push' | 'link';

export interface VoteTicket {
  paymentRequestId: string;
  channel: 'CODI_QR' | 'CODI_PUSH' | 'LINK';
  chapterId: string;
  option: StoryOption;
  amountCents: number;
  amountLabel: string;
  qrString: string | null;
  codiQrId: string | null;
  phone: string | null;
  /** Página de pago con tarjeta de Pey (canal LINK). */
  paymentUrl: string | null;
  wish: string | null;
  numRef: string;
  expiresAt: string;
}

export interface VoteStatus {
  paymentRequestId: string;
  channel: VoteTicket['channel'];
  chapterId: string;
  optionKey: OptionKey;
  paid: boolean;
  amountLabel: string;
  wish: string | null;
  expired: boolean;
  expiresAt: string;
}

export interface ShowSummary {
  id: string;
  title: string;
  status: string;
  createdAt: string;
}

export interface WebhookDeliveryRow {
  deliveryId: string;
  eventType: string;
  outcome: string;
  receivedAt: string;
}

export class ApiError extends Error {
  constructor(
    public readonly status: number,
    message: string,
    /** Tipo de falla del servidor, p. ej. CODI_NOT_ENABLED cuando Pey aún no activa CoDi. */
    public readonly type: string | null = null,
  ) {
    super(message);
  }
}

const TOKEN_KEY = 'telon.adminToken';
export const session = {
  token: (): string | null => sessionStorage.getItem(TOKEN_KEY),
  save: (token: string) => {
    sessionStorage.setItem(TOKEN_KEY, token);
  },
  clear: () => {
    sessionStorage.removeItem(TOKEN_KEY);
  },
};

async function call<T>(method: string, path: string, body?: unknown, admin = false): Promise<T> {
  const headers: Record<string, string> = { Accept: 'application/json' };
  if (body !== undefined) headers['Content-Type'] = 'application/json';
  const token = admin ? session.token() : null;
  if (token) headers['Authorization'] = `Bearer ${token}`;
  const init: RequestInit = { method, headers };
  if (body !== undefined) init.body = JSON.stringify(body);
  const res = await fetch(`/api${path}`, init);
  const data = (await res.json().catch(() => ({}))) as { error?: string; message?: string; type?: string };
  if (!res.ok) {
    throw new ApiError(res.status, data.error ?? data.message ?? messageFor(res.status), data.type ?? null);
  }
  return data as T;
}

function messageFor(status: number): string {
  if (status === 429) return 'Demasiados intentos seguidos. Espera un momento y vuelve a intentar.';
  if (status === 404) return 'No encontramos esa función.';
  if (status >= 500) return 'El servidor tuvo un problema. Intenta de nuevo.';
  return 'No se pudo completar la acción.';
}

const id = (value: string) => encodeURIComponent(value);

export const api = {
  show: (showId: string) => call<ShowView>('GET', `/shows/${id(showId)}`),
  stats: (showId: string) => call<ShowStats>('GET', `/shows/${id(showId)}/stats`),
  events: (showId: string, after: number) =>
    call<{ events: StoryEvent[] }>('GET', `/shows/${id(showId)}/events?after=${after}`),
  requestVote: (chapterId: string, option: OptionKey, channel: Channel, phone?: string, wish?: string) =>
    call<VoteTicket>('POST', `/chapters/${id(chapterId)}/votes`, {
      option,
      channel,
      ...(phone ? { phone } : {}),
      ...(wish ? { wish } : {}),
    }),
  voteStatus: (paymentRequestId: string) => call<VoteStatus>('GET', `/votes/${id(paymentRequestId)}`),
  simulatePayment: (paymentRequestId: string) =>
    call<{ queued: boolean }>('POST', '/simulator/payments', { paymentRequestId }),

  // Operador (Bearer ADMIN_TOKEN)
  shows: () => call<{ shows: ShowSummary[] }>('GET', '/shows', undefined, true),
  createShow: (input: {
    title: string;
    premise: string;
    votePrice: number;
    maxChapters: number;
    voteSeconds?: number;
    goal?: number;
  }) => call<ShowView>('POST', '/shows', input, true),
  advance: (showId: string) => call<{ queued: boolean }>('POST', `/shows/${id(showId)}/advance`, {}, true),
  closeVoting: (chapterId: string) =>
    call<{ closed: boolean }>('POST', `/chapters/${id(chapterId)}/close`, {}, true),
  reconcile: () => call<Record<string, number>>('POST', '/operator/reconcile', {}, true),
  health: () => call<Health>('GET', '/operator/health', undefined, true),
  crowd: (chapterId: string, votes: number, seconds: number) =>
    call<{ planned: Record<string, number> }>('POST', '/simulator/crowd', { chapterId, votes, seconds }, true),
  webhooks: () =>
    call<{ mode: string; deliveries: WebhookDeliveryRow[] }>('GET', '/operator/webhooks', undefined, true),
};

export interface MuralStroke {
  seed: number;
  optionKey: OptionKey;
  amountCents: number;
  late: boolean;
}

export interface MuralPanel {
  chapterId: string;
  number: number;
  title: string;
  isFinal: boolean;
  decided: OptionKey | null;
  illustrated: boolean;
  strokes: MuralStroke[];
}

export interface Mural {
  showId: string;
  title: string;
  strokeCount: number;
  panels: MuralPanel[];
}

export const muralApi = {
  get: (showId: string) => call<Mural>('GET', `/shows/${encodeURIComponent(showId)}/mural`),
};

/** Los números de la función (ADR 0018). */
export interface ShowStats {
  payments: number;
  raisedCents: number;
  raisedLabel: string;
  byChannel: { qr: number; push: number; link: number };
  lateSupport: number;
  duplicatesBlocked: number;
  countedTwice: number;
  secondsToCount: { p50: number | null; p95: number | null };
  chapters: number;
  wishesPaid: number;
  wishesFulfilled: number;
}

export interface ServiceState {
  ok: boolean | null;
  kind: string | null;
  message: string | null;
  at: string | null;
}

export interface Health {
  pey: ServiceState & { mode: 'live' | 'simulator' };
  narrator: ServiceState & { writer: string };
  illustrator: ServiceState & { driver: string };
  moderator: ServiceState & { driver: string };
  realtime: string;
}

export const illustrationUrl = (chapterId: string) => `/media/chapters/${encodeURIComponent(chapterId)}`;
