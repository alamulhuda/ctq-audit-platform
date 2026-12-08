#!/usr/bin/env bash
#
# Jalankan demo lewat tunnel Cloudflare (quick tunnel) dalam satu perintah:
#
#   composer tunnel
#
# Yang dilakukan:
#   1. pastikan server Laravel hidup di 127.0.0.1:8000 (nyalakan kalau belum)
#   2. build aset produksi (Vite dev di 127.0.0.1:5173 tidak bisa diakses dari HP)
#   3. sembunyikan public/hot supaya Laravel memakai aset hasil build
#   4. nyalakan cloudflared, tampilkan URL https://xxx.trycloudflare.com
#   5. saat Ctrl+C: cloudflared mati dan public/hot dikembalikan (HMR normal lagi)
#
set -euo pipefail

cd "$(dirname "$0")/.."

APP_PORT="${APP_PORT:-8000}"
APP_HOST="http://127.0.0.1:${APP_PORT}"
HOT_FILE="public/hot"
HOT_BACKUP="storage/app/vite-hot.backup"
SERVE_LOG="storage/logs/tunnel-serve.log"
TUNNEL_LOG="storage/logs/tunnel-cloudflared.log"
BUILD_LOG="storage/logs/tunnel-build.log"

SERVER_PID=""
TUNNEL_PID=""
HOT_MOVED=0

cleanup() {
    trap - INT TERM EXIT
    echo
    if [[ -n "$TUNNEL_PID" ]] && kill -0 "$TUNNEL_PID" 2>/dev/null; then
        kill "$TUNNEL_PID" 2>/dev/null || true
        wait "$TUNNEL_PID" 2>/dev/null || true
    fi
    if [[ "$HOT_MOVED" -eq 1 && -f "$HOT_BACKUP" ]]; then
        mv "$HOT_BACKUP" "$HOT_FILE"
        echo "↩  public/hot dikembalikan — mode Vite dev (HMR) aktif lagi."
    fi
    if [[ -n "$SERVER_PID" ]]; then
        # php artisan serve menjalankan `php -S` sebagai proses anak.
        for child in $(pgrep -P "$SERVER_PID" 2>/dev/null || true); do
            kill "$child" 2>/dev/null || true
        done
        kill "$SERVER_PID" 2>/dev/null || true
        echo "⏹  Server Laravel (port ${APP_PORT}) dihentikan."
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
require npm
require cloudflared "Pasang dulu: brew install cloudflared"

mkdir -p storage/logs storage/app

# 1. Server Laravel
if curl -s -o /dev/null -m 3 "$APP_HOST/login"; then
    echo "✔ Server Laravel sudah jalan di ${APP_HOST}"
else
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

# 4. Tunnel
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

# Tunggu koneksi edge Cloudflare terdaftar dulu sebelum mengecek HTTP.
for i in $(seq 1 20); do
    grep -q 'Registered tunnel connection' "$TUNNEL_LOG" 2>/dev/null && break
    kill -0 "$TUNNEL_PID" 2>/dev/null || break
    sleep 1
done

# Cek DNS lewat 1.1.1.1 dulu supaya DNS lokal / mDNSResponder macOS tidak
# terkena negative cache (NXDOMAIN) akibat dicek terlalu cepat.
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

  Status /login  : HTTP ${HTTP_CODE}
  Log tunnel     : ${TUNNEL_LOG}

  Tunnel ini publik — matikan dengan Ctrl+C (jangan Ctrl+Z).
  Selama mode ini HMR mati; kembali normal otomatis saat keluar.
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
