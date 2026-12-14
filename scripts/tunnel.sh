#!/usr/bin/env bash
#
# Jalankan demo lewat tunnel Cloudflare (quick tunnel) dalam satu perintah:
#
#   npm run tunnel
#
# Yang dilakukan:
#   1. build aset & backend produksi (`npm run build`) agar tidak bergantung Vite dev/HMR
#   2. tautkan `.env` dan `storage/` ke `build/` agar konfigurasi & foto upload tetap terbaca
#   3. nyalakan server produksi AdonisJS di 127.0.0.1:${APP_PORT} (default 3334)
#   4. nyalakan cloudflared, tampilkan URL https://xxx.trycloudflare.com
#   5. saat Ctrl+C: cloudflared & server produksi dimatikan bersih
#
set -euo pipefail

cd "$(dirname "$0")/.."
ROOT_DIR="$(pwd)"

APP_PORT="${APP_PORT:-3334}"
APP_HOST="http://127.0.0.1:${APP_PORT}"
SERVE_LOG="storage/logs/tunnel-serve.log"
TUNNEL_LOG="storage/logs/tunnel-cloudflared.log"
BUILD_LOG="storage/logs/tunnel-build.log"

SERVER_PID=""
TUNNEL_PID=""

cleanup() {
    trap - INT TERM EXIT
    echo
    if [[ -n "$TUNNEL_PID" ]] && kill -0 "$TUNNEL_PID" 2>/dev/null; then
        kill "$TUNNEL_PID" 2>/dev/null || true
        wait "$TUNNEL_PID" 2>/dev/null || true
    fi
    if [[ -n "$SERVER_PID" ]] && kill -0 "$SERVER_PID" 2>/dev/null; then
        for child in $(pgrep -P "$SERVER_PID" 2>/dev/null || true); do
            kill "$child" 2>/dev/null || true
        done
        kill "$SERVER_PID" 2>/dev/null || true
        echo "⏹  Server AdonisJS produksi (port ${APP_PORT}) dihentikan."
    fi
    echo "Tunnel ditutup."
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
require cloudflared "Pasang dulu: brew install cloudflared"

mkdir -p storage/logs storage/uploads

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

# 4. Tunnel Cloudflare
echo "→ Menyalakan cloudflared …"
: > "$TUNNEL_LOG"
cloudflared tunnel --url "$APP_HOST" --no-autoupdate --protocol http2 > "$TUNNEL_LOG" 2>&1 &
TUNNEL_PID=$!

TUNNEL_URL=""
for i in $(seq 1 40); do
    TUNNEL_URL=$(grep -o 'https://[a-z0-9-]*\.trycloudflare\.com' "$TUNNEL_LOG" | head -1 || true)
    [[ -n "$TUNNEL_URL" ]] && break
    kill -0 "$TUNNEL_PID" 2>/dev/null || break
    if (( i % 5 == 0 )); then
        echo "  … masih menunggu URL dari Cloudflare (${i}s)"
    fi
    sleep 1
done

if [[ -z "$TUNNEL_URL" ]]; then
    echo "✖ Gagal membuat tunnel. Lihat ${TUNNEL_LOG}." >&2
    tail -20 "$TUNNEL_LOG" >&2 || true
    exit 1
fi

echo "✔ URL tunnel dibuat: ${TUNNEL_URL}"

TUNNEL_HOST="${TUNNEL_URL#https://}"

for i in $(seq 1 20); do
    grep -q 'Registered tunnel connection' "$TUNNEL_LOG" 2>/dev/null && break
    kill -0 "$TUNNEL_PID" 2>/dev/null || break
    sleep 1
done

echo "→ Mengecek propagasi DNS (1.1.1.1) & respon /login …"
EDGE_IP=""
if command -v dig >/dev/null 2>&1; then
    for i in $(seq 1 15); do
        EDGE_IP=$(dig +short @1.1.1.1 A "$TUNNEL_HOST" 2>/dev/null | grep -E '^[0-9]+\.[0-9]+\.[0-9]+\.[0-9]+$' | head -1 || true)
        [[ -n "$EDGE_IP" ]] && break
        echo "  … menunggu DNS 1.1.1.1 (${i}/15)"
        sleep 2
    done
else
    sleep 5
fi

HTTP_CODE="000"
for i in $(seq 1 15); do
    if [[ -n "$EDGE_IP" ]]; then
        HTTP_CODE=$(curl -s -o /dev/null -m 5 -w '%{http_code}' --resolve "${TUNNEL_HOST}:443:${EDGE_IP}" "${TUNNEL_URL}/login" 2>/dev/null || true)
    else
        HTTP_CODE=$(curl -s -o /dev/null -m 5 -w '%{http_code}' "${TUNNEL_URL}/login" 2>/dev/null || true)
    fi
    HTTP_CODE="${HTTP_CODE:-000}"
    if [[ "$HTTP_CODE" == "200" ]]; then
        break
    fi
    echo "  … percobaan ${i}/15: HTTP ${HTTP_CODE} (menunggu edge Cloudflare)"
    sleep 2
done

cat <<EOF

────────────────────────────────────────────────────────────
  Demo CTQ Audit siap
  ${TUNNEL_URL}

  Login roving   : 264169 / roving1234   → ${TUNNEL_URL}/rqc
  Login admin    : 264168 / huda1234     → ${TUNNEL_URL}/admin
  Login auditor  : 264170 / auditor1234  → ${TUNNEL_URL}/

  Port lokal     : ${APP_PORT} (NODE_ENV=production)
  Status /login  : HTTP ${HTTP_CODE}
  Log server     : ${SERVE_LOG}
  Log tunnel     : ${TUNNEL_LOG}

  Tunnel ini publik — matikan dengan Ctrl+C (jangan Ctrl+Z).
────────────────────────────────────────────────────────────

EOF

if [[ "$HTTP_CODE" == "200" ]] && command -v dig >/dev/null 2>&1; then
    LOCAL_IP=$(dig +short A "$TUNNEL_HOST" 2>/dev/null | grep -E '^[0-9]+\.[0-9]+\.[0-9]+\.[0-9]+$' | head -1 || true)
    if [[ -z "$LOCAL_IP" ]]; then
        echo "ℹ Tunnel aktif (HTTP 200 via Cloudflare), tapi DNS lokal belum meresolve domain ini." >&2
        echo "  Buka dari HP (4G/5G) atau atur DNS perangkat ke 1.1.1.1 / 8.8.8.8 jika browser lokal gagal membuka." >&2
    fi
fi

if [[ "$HTTP_CODE" != "200" ]]; then
    echo "⚠ URL belum menjawab 200 (DNS trycloudflare kadang butuh ~1 menit). Coba buka lagi." >&2
fi

wait "$TUNNEL_PID" || true
