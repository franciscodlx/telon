import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { boot } from './boot';
import { installFormA11y } from './lib/form-a11y';
import { Home } from './pages/Home';
import { MuralScreen } from './pages/MuralScreen';
import { Operator } from './pages/Operator';
import { Stage } from './pages/Stage';
import { Vote } from './pages/Vote';

function Page() {
  switch (boot.page) {
    case 'stage':
      return <Stage showId={boot.showId ?? ''} />;
    case 'vote':
      return <Vote showId={boot.showId ?? ''} />;
    case 'mural':
      return <MuralScreen showId={boot.showId ?? ''} />;
    case 'operator':
      return <Operator />;
    default:
      return <Home />;
  }
}

installFormA11y();
const root = document.getElementById('root');
if (root) {
  createRoot(root).render(
    <StrictMode>
      <Page />
    </StrictMode>,
  );
}
