#!/usr/bin/env bash
#
# Jalankan demo lewat Tailscale Funnel (URL statis HTTPS) dalam satu perintah:
#
#   npm run tunnel:tailscale
#
# Yang dilakukan:
#   1. pastikan Tailscale aktif & terhubung
#   2. build aset & backend produksi (`npm run build`) agar tidak bergantung Vite dev/HMR
#   3. tautkan `.env` dan `storage/` ke `build/` agar konfigurasi & foto upload tetap terbaca
#   4. nyalakan server produksi AdonisJS di 127.0.0.1:${APP_PORT} (default 3334, tidak ganggu dev :3333)
#   5. nyalakan `tailscale funnel ${APP_PORT}`, tampilkan URL statis https://<host>.ts.net
#   6. saat Ctrl+C: funnel & server produksi dimatikan bersih
#
set -euo pipefail

cd "$(dirname "$0")/.."
ROOT_DIR="$(pwd)"

APP_PORT="${APP_PORT:-3334}"
APP_HOST="http://127.0.0.1:${APP_PORT}"
SERVE_LOG="storage/logs/tunnel-serve.log"
FUNNEL_LOG="storage/logs/tunnel-tailscale.log"
BUILD_LOG="storage/logs/tunnel-build.log"

SERVER_PID=""
FUNNEL_PID=""

cleanup() {
    trap - INT TERM EXIT
    echo
    if [[ -n "$FUNNEL_PID" ]] && kill -0 "$FUNNEL_PID" 2>/dev/null; then
        kill "$FUNNEL_PID" 2>/dev/null || true
        wait "$FUNNEL_PID" 2>/dev/null || true
    fi
    tailscale funnel --https=443 off >/dev/null 2>&1 || true
    if [[ -n "$SERVER_PID" ]] && kill -0 "$SERVER_PID" 2>/dev/null; then
        for child in $(pgrep -P "$SERVER_PID" 2>/dev/null || true); do
            kill "$child" 2>/dev/null || true
        done
        kill "$SERVER_PID" 2>/dev/null || true
        echo "⏹  Server AdonisJS produksi (port ${APP_PORT}) dihentikan."
    fi
    echo "Tailscale Funnel ditutup."
}
trap cleanup INT TERM EXIT

require() {
    command -v "$1" >/dev/null 2>&1 || {
        echo "✖ '$1' tidak ditemukan. ${2:-}" >&2
        exit 1
    }
}

require curl
require node
require npm
require tailscale "Pasang Tailscale desktop / CLI dulu."

mkdir -p storage/logs storage/uploads

# 0. Cek koneksi Tailscale
if ! tailscale status --self=true --peers=false >/dev/null 2>&1; then
    echo "✖ Tailscale belum terhubung. Nyalakan dulu dari ikon Tailscale di menu bar (Connect)." >&2
    exit 1
fi

TS_HOST=$(tailscale status --json 2>/dev/null | sed -n 's/.*"DNSName": *"\([^"]*\)".*/\1/p' | head -1 | sed 's/\.$//')
if [[ -z "$TS_HOST" ]]; then
    echo "✖ Gagal membaca DNSName Tailscale. Pastikan MagicDNS aktif di https://login.tailscale.com/admin/dns" >&2
    exit 1
fi
TUNNEL_URL="https://${TS_HOST}"
echo "✔ Tailscale terhubung (${TUNNEL_URL})"

# 1. Build produksi (Vite + TypeScript -> build/)
echo "→ Build produksi (npm run build) …"
if ! npm run build > "$BUILD_LOG" 2>&1; then
    tail -25 "$BUILD_LOG" >&2
    echo "✖ Build gagal. Lihat ${BUILD_LOG}." >&2
    exit 1
fi
echo "✔ Build produksi siap."

# 2. Tautkan .env dan storage/ ke build/
if [[ -f "${ROOT_DIR}/.env" ]]; then
    ln -sfn "${ROOT_DIR}/.env" "${ROOT_DIR}/build/.env"
fi
rm -rf "${ROOT_DIR}/build/storage"
ln -sfn "${ROOT_DIR}/storage" "${ROOT_DIR}/build/storage"

# 3. Server AdonisJS produksi
if curl -s -o /dev/null -m 2 "$APP_HOST/login"; then
    echo "ℹ Port ${APP_PORT} sudah dipakai proses lain — pastikan itu server produksi (bukan Vite dev)."
else
    echo "→ Menyalakan server AdonisJS produksi di ${APP_HOST} …"
    (
        cd "${ROOT_DIR}/build"
        NODE_ENV=production HOST=127.0.0.1 PORT="$APP_PORT" exec node bin/server.js
    ) > "$SERVE_LOG" 2>&1 &
    SERVER_PID=$!

    for _ in $(seq 1 30); do
        if ! kill -0 "$SERVER_PID" 2>/dev/null; then
            echo "✖ Server AdonisJS berhenti tak terduga. Log:" >&2
            tail -25 "$SERVE_LOG" >&2 || true
            exit 1
        fi
        curl -s -o /dev/null -m 2 "$APP_HOST/login" && break
        sleep 1
    done

    if ! curl -s -o /dev/null -m 3 "$APP_HOST/login"; then
        echo "✖ Server AdonisJS gagal start. Lihat ${SERVE_LOG}." >&2
        tail -25 "$SERVE_LOG" >&2 || true
        exit 1
    fi
    echo "✔ Server AdonisJS siap di ${APP_HOST}."
fi

# 4. Tailscale Funnel
echo "→ Menyalakan Tailscale Funnel ke port ${APP_PORT} …"
: > "$FUNNEL_LOG"
tailscale funnel "$APP_PORT" > "$FUNNEL_LOG" 2>&1 &
FUNNEL_PID=$!

HTTP_CODE="000"
for i in $(seq 1 15); do
    if ! kill -0 "$FUNNEL_PID" 2>/dev/null; then
        echo "✖ Tailscale Funnel berhenti tak terduga. Log:" >&2
        cat "$FUNNEL_LOG" >&2 || true
        exit 1
    fi
    HTTP_CODE=$(curl -s -o /dev/null -m 5 -w '%{http_code}' "${TUNNEL_URL}/login" 2>/dev/null || true)
    HTTP_CODE="${HTTP_CODE:-000}"
    if [[ "$HTTP_CODE" == "200" ]]; then
        break
    fi
    echo "  … percobaan ${i}/15: HTTP ${HTTP_CODE} (menunggu Funnel siap)"
    sleep 2
done

cat <<EOF

────────────────────────────────────────────────────────────
  Demo CTQ Audit siap (Tailscale Funnel — URL Statis)
  ${TUNNEL_URL}

  Login roving   : 264169 / roving1234   → ${TUNNEL_URL}/rqc
  Login admin    : 264168 / huda1234     → ${TUNNEL_URL}/admin
  Login auditor  : 264170 / auditor1234  → ${TUNNEL_URL}/

  Port lokal     : ${APP_PORT} (NODE_ENV=production)
  Status /login  : HTTP ${HTTP_CODE}
  Log server     : ${SERVE_LOG}
  Log funnel     : ${FUNNEL_LOG}

  Tunnel ini publik — matikan dengan Ctrl+C (jangan Ctrl+Z).
────────────────────────────────────────────────────────────

EOF

if [[ "$HTTP_CODE" != "200" ]]; then
    echo "⚠ URL belum menjawab 200. Cek log di ${FUNNEL_LOG}:" >&2
    tail -15 "$FUNNEL_LOG" >&2 || true
fi

wait "$FUNNEL_PID" || true
