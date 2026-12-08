# ADR 0008 — Web en React dentro de Laravel, accesible por diseño

- Estado: aceptada · 2026-12-08

## Decisión

- React 19 + TypeScript estricto, compilado con Vite (`laravel-vite-plugin`) desde `resources/js`. Una vista Blade
  (`telon.blade.php`) sirve las cuatro pantallas (`/`, `/operador`, `/f/{id}`, `/v/{id}`) con su configuración en
  un `<script type="application/json">` (`@json` escapa `<`, `>`, `&` y comillas). Sin router ni Inertia: cada URL
  es una pantalla.
- CSS propio con tokens `light-dark` y contraste AA en claro y oscuro (sin Tailwind ni fuentes externas: no hay
  peticiones a terceros en el foro).
- Accesibilidad como requisito, verificada con axe (WCAG 2.2 AA + best practices) en Playwright, en escritorio y
  celular, en modo claro y oscuro:
  - las opciones se distinguen por **letra + figura + color** (●A ▲B ■C), nunca solo por color;
  - una sola región viva «polite» para avisos (voto contado, capítulo nuevo);
  - narración por voz (Web Speech, es-MX) con **subtítulos** en la pantalla grande; botón «Escuchar capítulo» y
    tamaño de letra recordado en el celular;
  - errores de formulario con `:user-invalid` + `aria-invalid` + mensaje enlazado (reutilizado de Arranca);
  - foco al encabezado del estado del pago; enlace «Saltar al contenido»; objetivos de 44 px; `prefers-reduced-motion`
    y `prefers-contrast`.
- El celular paga de preferencia por **notificación CoDi** (no puede escanear su propia pantalla); el QR por opción
  es para la pantalla grande.

## Consecuencias

- Dos toolchains (Composer y npm); `npm run check` corre ambos.
- La lógica de presentación pura (formato, frases, eventos) tiene pruebas Vitest; los flujos, Playwright.
