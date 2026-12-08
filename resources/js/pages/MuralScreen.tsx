import { Layout } from '../components/Layout';
import { MuralLegend, MuralView, useMural } from '../components/MuralView';
import { formatCents } from '../lib/format';
import { useShowLive } from '../lib/live';

/** Segunda pantalla: el mural colectivo crece con cada pago, en vivo. */
export function MuralScreen({ showId }: { showId: string }) {
  const { show, error, connection } = useShowLive(showId);
  const mural = useMural(show);
  return (
    <Layout connection={connection} wide>
      {error && (
        <p className="error-banner" role="alert">
          {error}
        </p>
      )}
      {show && (
        <>
          <header className="stage-head">
            <h1>Mural colectivo · {show.title}</h1>
            <p className="stage-total">
              <strong>{mural?.strokeCount ?? 0}</strong> <span className="muted">trazos ·</span>{' '}
              <strong>{formatCents(show.raisedCents)}</strong>
            </p>
          </header>
          <MuralLegend />
          <MuralView mural={mural} />
        </>
      )}
    </Layout>
  );
}
