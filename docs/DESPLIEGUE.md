# Despliegue en el homelab (nitro-lab)

```
Público / Pey ──https──▶ Cloudflare (TLS, DNS) ──túnel nitro-lab──▶ cloudflared (host)
                                                        └──▶ 127.0.0.1:7270 → web (FrankenPHP)
                                                                              ├─ /app/* → reverb:8080 (WebSocket)
                                                                              └─ Laravel → /var/lib/telon/telon.sqlite
                                                             worker · scheduler · reverb (misma imagen)
```

Mismo patrón que Arranca y Prende: compose propio en `~/telon` del servidor, escuchando solo en `127.0.0.1:7270`.
Decisiones en el [ADR 0013](adr/0013-despliegue-frankenphp-en-homelab.md).

## 1. Publicar la ruta en el túnel (una vez, en el panel)

Cloudflare → **Networks → Tunnels → nitro-lab → Routes → Add route → Published application**:

| Campo     | Valor                     |
| --------- | ------------------------- |
| Subdomain | `telon`                   |
| Domain    | `franciscodlx.dev`        |
| Service   | `HTTP` · `localhost:7270` |

Los WebSockets pasan por el túnel sin configuración extra.

## 2. Desplegar en modo simulador (sin dinero real)

```bash
deploy/deploy.sh                 # o deploy/deploy.sh franciscodlx@<ip-de-nitro-lab>
deploy/smoke.sh                  # solo lectura: salud, web, webhook alcanzable, WebSocket, encabezados
```

La primera vez el servidor crea `~/telon/.env` en modo simulador con `APP_KEY`, `ADMIN_TOKEN` y llaves de Reverb
nuevas. El token del operador: `ssh franciscodlx@nitro-lab 'grep ADMIN_TOKEN ~/telon/.env'`.

## 3. Narrador con Muse

En tu `.env` local: `STORY_WRITER=muse` y `MODEL_API_KEY=…`. Pruébalo antes con `composer eval:muse` (8 llamadas a
Muse, cuesta poco pero cuesta). Luego `deploy/deploy.sh --sync-env`.

Ilustraciones: `ILLUSTRATOR=muse` (una imagen por capítulo con la misma `MODEL_API_KEY`; cuesta por imagen) o
`scripted` (cartel SVG sin red). Se guardan en el volumen (`/var/lib/telon/illustrations`).

## 4. Registrar el webhook en Pey

portal.pey.mx → **Desarrollador** → engrane de la API key **de Telón** → **URL del Webhook**:

```
https://telon.franciscodlx.dev/webhooks/pey
```

**Crear Secreto de Webhook** → copia el `whsec_…` (Pey lo muestra una sola vez) a tu `.env` como
`PEY_WEBHOOK_SECRET`. Pey permite un webhook por API key: no reutilices la key de Arranca o Prende.

El mismo webhook recibe los pagos CoDi (`codi.qr.payment_received`, `codi.pn.payment_received`) y los de tarjeta
(`payment_link.status_updated`, ADR 0016). Si el portal permite elegir eventos, deja los tres activos.

## 5. Pasar a dinero real

En tu `.env` local: `PEY_MODE=live`, `PEY_API_KEY`, `PEY_WEBHOOK_SECRET`, `ADMIN_TOKEN` (≥ 16 caracteres) y
`APP_KEY`. `APP_URL` y las variables de Reverb las fija `compose.yaml`.

```bash
deploy/deploy.sh --sync-env      # copia tu .env (permisos 600) y redepliega; el preflight valida todo
```

## 6. Ensayo con un cargo de $1 (antes de la demo)

Mientras Pey no active CoDi, el operador muestra en **Estado de los servicios**: «CoDi todavía no está activado en la
cuenta de Pey» y la pantalla grande dice «CoDi aún no está activo» (reintenta cada minuto; en cuanto lo activen, los
QR aparecen solos). Para ensayar el pitch mientras tanto, corre una copia local en simulador y usa
**Público simulado** en el operador.

1. `deploy/smoke.sh` en verde.
2. Operador → crea una función con **voto de $1**, 2 capítulos, sin tiempo (cierras tú).
3. Abre la pantalla grande y escanea el QR de la opción A con tu app bancaria. Paga $1.
4. En segundos: aviso en la pantalla, figura en el mural, campanita. En el operador, **Notificaciones del banco**
   muestra «Voto contado». En portal.pey.mx → Webhook Logs: `200 {"outcome":"applied"}`; los reintentos de Pey, `duplicate`.
5. Si el banco cobró pero no llegó el aviso: **Conciliar con Pey** (también corre solo cada 30 s).
6. Cierra la votación: Muse escribe el final.

**Con tarjeta (no depende de CoDi):** desde el celular elige «Con tarjeta», paga $1 en la página de Pey y al
regresar el celular dice «¡Tu voto contó!». En Webhook Logs, `payment_link.status_updated` → `200 {"outcome":"applied"}`.
Es la forma de ensayar con dinero real **mientras Pey activa CoDi**.

| Síntoma en Webhook Logs | Causa probable |
| --- | --- |
| `401` | `PEY_WEBHOOK_SECRET` no corresponde al webhook actual. |
| `503` | Pey aún no confirma la transacción; reintenta y se aplica. |
| `403` / página de Cloudflare | Bot Fight Mode / WAF: agrega una regla *Skip* para `/webhooks/pey`. |
| `200 unmatched` | El pago no es de un cobro de Telón. |

## Operación

```bash
ssh franciscodlx@nitro-lab
cd ~/telon
docker compose -f src/deploy/compose.yaml ps
docker compose -f src/deploy/compose.yaml logs -f web worker
docker compose -f src/deploy/compose.yaml exec web php artisan telon:preflight
docker compose -f src/deploy/compose.yaml down        # apagar (los datos quedan en el volumen telon_data)
```

Respaldo de la base:

```bash
docker run --rm -v telon_data:/data -v "$PWD":/out alpine cp /data/telon.sqlite /out/
```
