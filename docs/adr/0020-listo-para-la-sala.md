# ADR 0020 — Listo para la sala: ligas que se comparten y pantalla para el proyector

- Estado: aceptada · 2026-12-08

## Contexto

La función crece por su liga: el QR de la pantalla y el botón «Compartir» del final llevan a `/v/{función}`. Una
liga sin vista previa se ve en WhatsApp como texto suelto, y una con título e ilustración invita a abrirla. Además,
en la demo la pantalla grande corre en una laptop conectada al proyector: no debe apagarse, el cursor no debe
estorbar y quien opera no debería buscar botones con el mouse frente a la sala.

## Decisión

- **Vista previa (Open Graph):** `GetLinkPreview` da título, descripción (lo que se hace en esa página y la premisa,
  200 caracteres como máximo) y la ilustración más reciente. `PageController` la pone en `<head>` (`og:*`,
  `twitter:card`) en `/f`, `/v` y `/m`.
  - Las URL son absolutas desde `APP_URL`, porque los rastreadores no siguen rutas relativas.
  - Solo hay `og:image` con imagen JPEG, PNG o WebP: las redes no muestran SVG, así que el cartel guionado no
    cuenta.
  - Blade escapa el título y la premisa que escribió el operador.
  - Si la función no existe, se sirve la página sin vista previa y la app muestra el error.
- **Modo proyector** (`usePresenter`, solo en la pantalla grande):
  - **Pantalla completa** con botón y con la tecla `F`.
  - **Wake Lock** (`navigator.wakeLock`): la pantalla no se apaga mientras la pestaña está visible, y el bloqueo se
    vuelve a pedir al regresar a ella.
  - **Cursor oculto** tras 3 s sin moverse.
  - **Atajos de una tecla:** `F`, `M` (música) y `N` (narración). Nunca actúan con Ctrl, Cmd o Alt (Ctrl+F sigue
    buscando) ni mientras se escribe. Para cumplir WCAG 2.1.4 se pueden **apagar** con un botón, y la preferencia
    se recuerda.

## Consecuencias

- El Wake Lock depende del navegador: en uno sin soporte, la checklist de `docs/DEMO.md` pide desactivar el ahorro
  de energía de la laptop.
- WhatsApp y otras redes guardan la vista previa en caché: si se comparte antes de que exista la ilustración, puede
  quedarse sin imagen un rato.
