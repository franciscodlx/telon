#!/usr/bin/env bash
# Prueba de carga de punta a punta, local y sin dinero: la imagen de producción en simulador + k6.
# Al final espera a que la cola entregue todo y corre `telon:audit`: cada pago contado UNA vez.
#   deploy/load/run.sh                         # 10 pagos/s + 2 celulares/s + 150 pantallas, 30 s
#   RATE=25 VUS=300 DURATION=60s deploy/load/run.sh
#   KEEP=1 deploy/load/run.sh                  # deja el stack arriba en http://127.0.0.1:7276
set -euo pipefail
cd "$(dirname "$0")/../.."
P=telon-carga
C=(docker compose -p "$P" -f deploy/compose.yaml -f deploy/load/compose.load.yaml)
TOKEN="carga-$(openssl rand -hex 12)"

umask 077
cat > deploy/load/.env.load <<ENV
APP_KEY=base64:$(openssl rand -base64 32)
ADMIN_TOKEN=$TOKEN
PEY_MODE=simulator
STORY_WRITER=scripted
ILLUSTRATOR=scripted
WISH_MODERATOR=scripted
TELON_VOTE_RATE_PER_MINUTE=1000000
TELON_PUSH_PER_PHONE=1000000
LOG_LEVEL=warning
REVERB_APP_ID=telon
REVERB_APP_KEY=$(openssl rand -hex 16)
REVERB_APP_SECRET=$(openssl rand -hex 24)
ENV
umask 022

cleanup() { [ "${KEEP:-0}" = 1 ] || "${C[@]}" down -v --remove-orphans >/dev/null 2>&1 || true; rm -f deploy/load/.env.load; }
trap cleanup EXIT

echo "→ levantando la imagen de producción en simulador (4 workers)"
"${C[@]}" up -d --build --scale worker=4 >/dev/null
for _ in $(seq 1 60); do curl -sf http://127.0.0.1:7276/healthz >/dev/null && break; sleep 2; done

echo "→ k6: la sala vota"
set +e
docker run --rm -i --network "${P}_default" \
  -e BASE=http://web:7270 -e TOKEN="$TOKEN" -e RATE="${RATE:-10}" -e PUSH_RATE="${PUSH_RATE:-2}" \
  -e VUS="${VUS:-150}" -e DURATION="${DURATION:-30s}" grafana/k6 run --quiet - < deploy/load/sala.js
K6=$?
set -e

echo "→ esperando a que la cola entregue todos los webhooks"
start=$(date +%s)
for _ in $(seq 1 120); do
  pending=$("${C[@]}" exec -T web php artisan tinker --execute="echo DB::table('jobs')->count();" 2>/dev/null | tr -dc '0-9')
  [ "${pending:-1}" = 0 ] && break
  sleep 1
done
echo "  cola vacía en $(( $(date +%s) - start )) s después de la carga"

echo "→ auditoría de consistencia"
"${C[@]}" exec -T web php artisan telon:audit
AUDIT=$?
exit $(( K6 != 0 || AUDIT != 0 ))
