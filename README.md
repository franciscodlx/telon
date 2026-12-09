# Telón — la historia que paga el público

> Hackatón México 2026 · reto «Experiencias para una demo en vivo» · caso **11. La historia que paga el público**
> (con 12 *Mural colectivo* y 13 *Música que responde al dinero* como capas en las iteraciones 3).

Una función en vivo donde **cada pago CoDi es un voto**. La pantalla grande muestra el capítulo y un QR por
cada salida posible; el público paga desde su app bancaria, el servidor **confirma el cargo con Pey**, lo cuenta
**una sola vez**, y cuando la votación cierra (por meta, por tiempo o a mano) **Muse (Meta) escribe el siguiente
capítulo** siguiendo lo que el público eligió. Si la IA falla, un narrador de respaldo toma la palabra: la
función nunca se queda en silencio.

```
 pantalla ─ QR por opción ─▶ app bancaria ─ CoDi ─▶ Pey ─ webhook firmado ─▶ /webhooks/pey
                                                     ▲                         │ verifica firma
                                                     └── GET /transaction ◀────┤ confirma en Pey
                                                                               │ libro por transactionId
                       Muse (cola) ◀── votación cerrada ◀── meta / tiempo ◀────┘ suma el voto
```

## Cómo empezar (≤ 2 min, sin dinero real)

Requisitos: PHP 8.4, Composer, Node 22.

```bash
composer install && npm install       # npm install activa husky
cp .env.example .env && php artisan key:generate   # (ya existe si clonaste en esta máquina)
php artisan migrate
composer demo                         # función completa con el simulador de Pey, en consola
composer dev                          # app :7270 + cola + scheduler + Reverb :7272 + Vite :7271
```

Abre **http://localhost:7270/operador** (token: `ADMIN_TOKEN` del `.env`), crea una función y usa
«Abrir pantalla grande» y «Abrir página de voto». En modo simulador los botones «Simular pago» hacen de banco.

| Pantalla | Ruta | Para quién |
|---|---|---|
| Escenario | `/f/{id}` | Proyector: capítulo, un QR CoDi por opción, conteo en vivo, narración por voz con subtítulos |
| Voto | `/v/{id}` | Celular: leer o escuchar, elegir, cobro CoDi al celular y confirmación «tu voto contó» |
| Operador | `/operador` | Crear funciones, cerrar votación, reintentar escritura, conciliar, notificaciones del banco |
| Mural | `/m/{id}` | Segunda pantalla: el mural colectivo crece con cada pago (caso 12) |

En el escenario, **«Activar música»** enciende la música que responde al dinero (caso 13): la opción que va ganando
elige el modo, el dinero sube el tempo, cada voto suena como campanita y la música se describe en texto.

Crear una función y votar por la API (el token está en `.env` → `ADMIN_TOKEN`):

```bash
curl -sX POST localhost:7270/api/shows -H "Authorization: Bearer $ADMIN_TOKEN" -H 'Content-Type: application/json' \
  -d '{"title":"La noche del faro","premise":"Una farera descubre que su faro guía barcos que no existen.","votePrice":5,"maxChapters":3,"goal":10}'
curl -sX POST localhost:7270/api/chapters/<chapterId>/votes -H 'Content-Type: application/json' -d '{"option":"b","channel":"qr"}'
curl -sX POST localhost:7270/api/simulator/payments -H 'Content-Type: application/json' -d '{"ref":"<codiQrId>","deliveries":3}'
curl -s localhost:7270/api/shows/<showId>
```

## Dónde va tu API key de Pey

En el archivo **`.env` de la raíz de este repo** (ignorado por git; nunca en el código ni en el chat):

| Variable | De dónde sale |
|---|---|
| `PEY_API_KEY` | Portal de Pey → API keys. **Usa una key propia para Telón**: Pey permite un webhook por key, y Arranca/Prende ya tienen la suya. |
| `PEY_WEBHOOK_SECRET` | El `whsec_…` que Pey muestra **una sola vez** al registrar el webhook `https://telon.franciscodlx.dev/webhooks/pey`. |
| `PEY_MODE` | `simulator` (por defecto) o `live`. **`live` cobra dinero real**: Pey no tiene sandbox. |
| `MODEL_API_KEY` | Meta Model API, para el narrador Muse (`STORY_WRITER=muse`, recomendado). La misma de tus proyectos `muse/`. Sin ella escribe el guion de respaldo. |
| `ANTHROPIC_API_KEY` | Solo si `STORY_WRITER=claude` (alternativa). |
| `ILLUSTRATOR` | `muse` (Muse Image ilustra cada capítulo, misma `MODEL_API_KEY`), `scripted` (cartel SVG sin red) o `none`. |

En el homelab el `.env` vive en `~/telon/.env` del servidor con permisos `600`; `deploy/deploy.sh --sync-env` copia el tuyo. Guía: [`docs/DESPLIEGUE.md`](docs/DESPLIEGUE.md).

## Calidad

```bash
composer check      # Pint + PHPStan nivel 8 + Pest (unit, feature y arquitectura)
npm run check       # lo anterior + TypeScript estricto + Vitest
composer eval       # evals del narrador (guionado, gratis) · eval:muse / eval:claude = modelo real (cuesta)
deploy/load/run.sh  # carga con k6 sobre la imagen de producción (simulador) + telon:audit
npm run e2e         # Playwright contra la app real + Reverb (puerto 7279, base propia), con axe
```

- **229 pruebas** Pest: dominio, firma Standard Webhooks (con el vector oficial), contrato de Pey (`Http::fake`),
  Muse y Claude con transporte simulado, flujo completo webhook → voto → capítulo, duplicados, webhook perdido + conciliación,
  pagos tardíos, y **reglas de arquitectura** (el dominio es PHP puro, la aplicación solo conoce al dominio).
- **31 pruebas** Vitest (formato, narración, eventos, mural, reglas de música, regreso del pago) y **54 E2E** Playwright (escritorio +
  celular): recorrido completo operador → escenario → celular → cierre → capítulo 2, voto con tarjeta, encargos, WebSocket y respaldo por
  sondeo, mural en vivo, música, final, teclado, y **axe WCAG 2.2 AA en modo claro y oscuro**.
- **Evals del narrador** (`evals/narrator.jsonl`, 9 casos × 11 criterios, incluye cumplir el encargo, gate ≥ 0.9; ADR 0011).
- Husky: `commit-msg` → commitlint (Conventional Commits en español) · `pre-commit` → lint-staged (Pint) + `composer check`.

## API

| Método | Ruta | Quién | Qué |
|---|---|---|---|
| `POST` | `/api/shows` | operador | Crea la función; el capítulo 1 se escribe en la cola |
| `GET` | `/api/shows/{id}` | público | Vista completa: capítulos, conteos, etapa (`writing`/`voting`/`finished`) |
| `GET` | `/api/shows/{id}/events?after=N` | público | Bitácora de hechos para ponerse al día (la vista trae `lastSequence`) |
| `GET` | `/api/shows/{id}/mural` | público | Mural colectivo: un trazo por pago, por capítulo |
| `GET` | `/api/votes/{paymentRequestId}` | público | Estado del voto del celular (`paid` para notificaciones) |
| `POST` | `/api/chapters/{id}/votes` | público | Emite el cobro: `{"option":"a","channel":"qr"}` o `{"channel":"push","phone":"55…"}` |
| `POST` | `/api/chapters/{id}/close` | operador | Cierra la votación a mano |
| `POST` | `/api/shows/{id}/advance` | operador | Red de seguridad: pide escribir el siguiente capítulo (idempotente) |
| `POST` | `/api/operator/reconcile` | operador | «Conciliar ahora» contra Pey |
| `GET` | `/api/operator/webhooks` | operador | Panel «Notificaciones del banco» |
| `GET` | `/api/operator/health` | operador | Estado de Pey (p. ej. CoDi sin activar), narrador e ilustrador |
| `POST` | `/api/simulator/crowd` | operador (solo simulador) | «Público simulado»: `{"chapterId","votes","seconds"}` |
| `GET` | `/media/chapters/{id}` | público | Ilustración del capítulo |
| `POST` | `/webhooks/pey` | Pey | Webhook firmado (Standard Webhooks) |
| `POST` | `/api/simulator/payments` | público (solo simulador) | «Paga» un cobro: `ref` o `paymentRequestId`; `deliveries` 0 = webhook perdido, >1 = duplicados |

## Roadmap por iteraciones

1. ✅ **Núcleo** — dominio + casos de uso (arquitectura limpia), Pey QR/notificación/confirmación, simulador,
   idempotencia en 3 capas, conciliación, narrador Claude + respaldo en cola, cierre por meta/tiempo/mano, demo de consola, ADR 0001–0006.
2. ✅ **Escenario accesible** — React en Vite: pantalla grande (`/f/{id}`) con QR por opción, conteo en vivo,
   narración por voz con subtítulos; voto desde el celular (`/v/{id}`); panel de operador. Reverb (WebSockets) +
   bitácora como respaldo. Playwright + axe. ADR 0007–0008.
3. ✅ **Capas del reto** — 12 *Mural colectivo* (cada pago pinta una figura; el mural crece por capítulo) y 13 *Música que responde
   al dinero* (Web Audio: tempo e instrumentos según la opción líder y lo recaudado). Evals del narrador. ADR 0009–0011.
4. ✅ **Muse e infraestructura** — narrador Meta Muse (Claude como alternativa, mismo prompt y evals), imagen
   FrankenPHP con 4 roles (web, cola, scheduler, Reverb tras Caddy en un solo puerto), `telon:preflight`, despliegue en
   nitro-lab (`deploy/deploy.sh`), smoke sin dinero (`deploy/smoke.sh`), CI en el hub `ci/`. ADR 0012–0013.
   Desplegado en `telon.franciscodlx.dev` (Pey live, Muse).
5. ✅ **Listo para el escenario** — ilustración de cada capítulo con Muse Image (también fondo del mural), Pey sin
   CoDi explicado (424 `CODI_NOT_ENABLED`, reintento cada minuto), «Estado de los servicios» en el operador y
   «Público simulado» para ensayar. ADR 0014.
6. ✅ **Ensayo general** — prueba de carga con k6 sobre la imagen de producción (1,051 pagos en 30 s con avisos
   duplicados: 0 errores, `telon:audit` sin pagos perdidos ni dobles), CSP en las pantallas, «llévate la historia»
   en el celular, colas separadas para ilustraciones y el guion de la demo con plan B ([`docs/DEMO.md`](docs/DEMO.md)).
   Encontró y corrigió un bug de producción (limitador de votos con rutas en caché). ADR 0015.
   Pendiente: ensayo con un cargo real de $1 cuando Pey active CoDi.
7. ✅ **Nadie se queda sin votar** — tercer canal: **pagar con tarjeta** por la liga de pago de Pey para quien no
   tiene CoDi (webhook `payment_link.status_updated`, confirmación con `GET /transaction`, conciliación por liga,
   regreso al celular con «¡tu voto contó!»). ADR 0016.
8. ✅ **Encargos del público** (caso 15, *Fábrica de encargos con IA*) — al votar puedes pagar un encargo («que
   aparezca un perro astronauta»): Muse lo modera **antes de cobrar** (respaldo guionado), la sala lo ve en vivo y,
   si su opción gana, el siguiente capítulo lo cumple. Protegido contra inyección de instrucciones. ADR 0017.
9. ✅ **Los números de la función** — la función mide y muestra sus propios números (`/api/shows/{id}/stats`):
   pagos por canal, avisos repetidos del banco bloqueados, 0 contados dos veces, segundos del banco a la pantalla
   (mediana y p95) y encargos cumplidos; en vivo en el operador y como créditos al final. ADR 0018.
10. ✅ **Seguridad antes de abrir** — modelo de amenazas ([`docs/SEGURIDAD.md`](docs/SEGURIDAD.md)), CORS solo para la
   propia app, máximo de cobros al mismo celular, límite de encargos y de intentos del token de operador, tope de
   tamaño en webhooks; dependencias auditadas e historial sin secretos. ADR 0019.
11. ✅ **Listo para la sala** — ligas con vista previa (Open Graph: título, premisa e ilustración) para compartir en
   WhatsApp y redes; pantalla grande para el proyector: pantalla completa, Wake Lock, cursor oculto y atajos
   `F`/`M`/`N` que se pueden apagar (WCAG 2.1.4). ADR 0020.
12. ✅ **Cierre** — CI del hub instalado, arquitectura y [`CHANGELOG.md`](CHANGELOG.md) al día (versión 1.0.0).
   Lo que falta ya no es código: ensayo con dinero real, medir a Muse real y revisar en dispositivos reales
   (ver «Pendiente fuera del código» en el changelog).

Puertos reservados: 7270 (app; en producción también el WebSocket en `/app/*`), 7271 (Vite), 7272 (Reverb local), 7278–7279 (E2E).

Documentación: [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md) · [`docs/SEGURIDAD.md`](docs/SEGURIDAD.md) · decisiones en [`docs/adr/`](docs/adr/).
