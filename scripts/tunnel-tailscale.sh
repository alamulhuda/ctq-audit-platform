#!/usr/bin/env bash
#
# Jalankan demo lewat Tailscale Funnel (URL statis HTTPS) dalam satu perintah:
#
#   composer tunnel:tailscale
#
# Yang dilakukan:
#   1. pastikan Tailscale aktif & terhubung
#   2. pastikan server Laravel hidup di 127.0.0.1:8000 (nyalakan kalau belum)
#   3. build aset produksi (Vite dev di 127.0.0.1:5173 tidak bisa diakses dari HP)
#   4. sembunyikan public/hot supaya Laravel memakai aset hasil build
#   5. nyalakan `tailscale funnel 8000`, tampilkan URL statis https://<host>.ts.net
#   6. saat Ctrl+C: funnel dimatikan dan public/hot dikembalikan (HMR normal lagi)
#
set -euo pipefail

cd "$(dirname "$0")/.."

APP_PORT="${APP_PORT:-8000}"
APP_HOST="http://127.0.0.1:${APP_PORT}"
HOT_FILE="public/hot"
HOT_BACKUP="storage/app/vite-hot.backup"
SERVE_LOG="storage/logs/tunnel-serve.log"
FUNNEL_LOG="storage/logs/tunnel-tailscale.log"
BUILD_LOG="storage/logs/tunnel-build.log"

SERVER_PID=""
FUNNEL_PID=""
HOT_MOVED=0

cleanup() {
    trap - INT TERM EXIT
    echo
    if [[ -n "$FUNNEL_PID" ]] && kill -0 "$FUNNEL_PID" 2>/dev/null; then
        kill "$FUNNEL_PID" 2>/dev/null || true
        wait "$FUNNEL_PID" 2>/dev/null || true
    fi
    tailscale funnel --https=443 off >/dev/null 2>&1 || true
    if [[ "$HOT_MOVED" -eq 1 && -f "$HOT_BACKUP" ]]; then
        mv "$HOT_BACKUP" "$HOT_FILE"
        echo "↩  public/hot dikembalikan — mode Vite dev (HMR) aktif lagi."
    fi
    if [[ -n "$SERVER_PID" ]]; then
        for child in $(pgrep -P "$SERVER_PID" 2>/dev/null || true); do
            kill "$child" 2>/dev/null || true
        done
        kill "$SERVER_PID" 2>/dev/null || true
        echo "⏹  Server Laravel (port ${APP_PORT}) dihentikan."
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
require npm
require tailscale "Pasang Tailscale desktop / CLI dulu."

mkdir -p storage/logs storage/app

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

# 1. Server Laravel
if curl -s -o /dev/null -m 3 "$APP_HOST/login"; then
    echo "✔ Server Laravel sudah jalan di ${APP_HOST}"
else
    require php
    echo "→ Menyalakan server Laravel di ${APP_HOST} …"
    php artisan serve --host=127.0.0.1 --port="$APP_PORT" > "$SERVE_LOG" 2>&1 &
    SERVER_PID=$!

    for _ in $(seq 1 30); do
        curl -s -o /dev/null -m 2 "$APP_HOST/login" && break
        sleep 1
    done

    if ! curl -s -o /dev/null -m 3 "$APP_HOST/login"; then
        echo "✖ Server Laravel gagal start. Lihat ${SERVE_LOG}." >&2
        exit 1
    fi
    echo "✔ Server Laravel siap."
fi

# 2. Aset produksi
echo "→ Build aset (npm run build) …"
if ! npm run build > "$BUILD_LOG" 2>&1; then
    tail -20 "$BUILD_LOG" >&2
    echo "✖ Build gagal." >&2
    exit 1
fi
echo "✔ Aset produksi siap."

# 3. Matikan mode Vite dev
if [[ -f "$HOT_FILE" ]]; then
    mv "$HOT_FILE" "$HOT_BACKUP"
    HOT_MOVED=1
    echo "✔ public/hot disingkirkan (halaman pakai aset build, bukan Vite dev)."
elif [[ -f "$HOT_BACKUP" ]]; then
    HOT_MOVED=1
    echo "ℹ public/hot sudah dalam backup dari sesi sebelumnya (akan dikembalikan saat keluar)."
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

  Status /login  : HTTP ${HTTP_CODE}
  Log funnel     : ${FUNNEL_LOG}

  Tunnel ini publik — matikan dengan Ctrl+C (jangan Ctrl+Z).
  Selama mode ini HMR mati; kembali normal otomatis saat keluar.
────────────────────────────────────────────────────────────

EOF

if [[ "$HTTP_CODE" != "200" ]]; then
    echo "⚠ URL belum menjawab 200. Cek log di ${FUNNEL_LOG}:" >&2
    tail -15 "$FUNNEL_LOG" >&2 || true
fi

wait "$FUNNEL_PID" || true
