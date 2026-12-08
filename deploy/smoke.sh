#!/usr/bin/env bash
# Smoke de producción SIN mover dinero: salud, página, webhook alcanzable a través de Cloudflare
# (firma inválida → 401 de la app, no 403 del WAF), WebSocket por el túnel y encabezados.
#   deploy/smoke.sh [https://telon.franciscodlx.dev]
set -uo pipefail
BASE="${1:-https://telon.franciscodlx.dev}"
fail=0
ok() { echo "  ✓ $1"; }
ko() { echo "  ✗ $1"; fail=1; }

health=$(curl -s --max-time 10 "$BASE/healthz")
echo "$health" | grep -q '"ok":true' && echo "$health" | grep -q '"db":true' && ok "salud: $health" || ko "salud: ${health:-sin respuesta}"

page=$(curl -s --max-time 10 "$BASE/")
echo "$page" | grep -q 'id="telon-boot"' && ok "la web responde" || ko "la web no responde"

hook=$(curl -s -o /dev/null -w '%{http_code}' --max-time 10 -X POST "$BASE/webhooks/pey" \
  -H 'Content-Type: application/json' -H 'webhook-id: msg_smoke' -H "webhook-timestamp: $(date +%s)" \
  -H 'webhook-signature: v1,ZmlybWEtaW52YWxpZGE=' --data '{"type":"smoke"}')
[ "$hook" = 401 ] && ok "webhook alcanzable (firma inválida rechazada con 401)" ||
  ko "webhook respondió $hook (403 = WAF/Bot Fight de Cloudflare; agrega una regla Skip para /webhooks/pey)"

# Ruta de voto viva (limitador incluido) sin crear cobros: un capítulo inexistente debe dar 404, nunca 500.
vote=$(curl -s -o /dev/null -w '%{http_code}' --max-time 10 -X POST "$BASE/api/chapters/smoke-no-existe/votes" \
  -H 'Content-Type: application/json' -H 'Accept: application/json' --data '{"option":"a","channel":"qr"}')
[ "$vote" = 404 ] && ok "ruta de voto viva (404 en capítulo inexistente, sin tocar a Pey)" || ko "ruta de voto respondió $vote"

key=$(echo "$page" | sed -n 's/.*"realtime":{"key":"\([^"]*\)".*/\1/p')
host=${BASE#https://}; host=${host#http://}
if [ -n "$key" ]; then
  ws=$(curl -s -o /dev/null -w '%{http_code}' --max-time 5 --http1.1 \
    -H 'Connection: Upgrade' -H 'Upgrade: websocket' -H 'Sec-WebSocket-Version: 13' \
    -H 'Sec-WebSocket-Key: dGhlIHNhbXBsZSBub25jZQ==' -H "Origin: $BASE" "$BASE/app/$key?protocol=7")
  [ "$ws" = 101 ] && ok "WebSocket de Reverb por el túnel ($host)" || ko "WebSocket respondió $ws (las pantallas sondearán)"
else
  ko "la página no trae configuración de Reverb"
fi

curl -sI --max-time 10 "$BASE/" | grep -qi '^x-content-type-options: nosniff' && ok "encabezados de seguridad" || ko "faltan encabezados de seguridad"

exit $fail
