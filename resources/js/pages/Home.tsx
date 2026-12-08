import { boot, writerName } from '../boot';
import { Layout } from '../components/Layout';

/** Portada: qué es Telón y cómo se juega, en tres pasos. */
export function Home() {
  return (
    <Layout>
      <section className="hero" aria-labelledby="home-title">
        <h1 id="home-title">La historia que paga el público</h1>
        <p className="lead">
          Una función en vivo donde cada pago CoDi es un voto. La sala decide cómo sigue la historia y{' '}
          {writerName() ? `${writerName()} escribe` : 'se escribe'} el siguiente capítulo en segundos.
        </p>
        <ol className="steps">
          <li>
            <strong>Lee o escucha</strong> el capítulo en la pantalla grande (con narración y subtítulos).
          </li>
          <li>
            <strong>Vota pagando</strong>: escanea el QR de tu opción con la app de tu banco, o pide el cobro a tu
            celular.
          </li>
          <li>
            <strong>Gana la opción con más dinero</strong> y la historia sigue por ahí, en vivo.
          </li>
        </ol>
        <p>
          <a className="button primary" href="/operador">
            Entrar al panel del operador
          </a>
        </p>
        {boot.simulator && (
          <p className="notice">Este servidor está en modo simulador: ningún cobro es real.</p>
        )}
      </section>
    </Layout>
  );
}
