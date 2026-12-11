<script setup>
import { usePwaInstall } from '@/Support/usePwaInstall';

const {
    canPromptInstall,
    showIosHint,
    shouldShowBanner,
    triggerInstall,
    dismissBanner,
} = usePwaInstall();
</script>

<template>
    <section
        v-if="shouldShowBanner"
        class="relative flex items-start gap-3 rounded-2xl border border-blue-200/80 bg-gradient-to-r from-white to-blue-50/80 p-3.5 shadow-sm"
        aria-label="Pasang aplikasi CTQ RQC"
    >
        <img
            src="/icons/icon-192.png"
            alt="CTQ RQC"
            class="h-11 w-11 shrink-0 rounded-xl shadow-sm"
            draggable="false"
        />

        <div class="min-w-0 flex-1 pr-6">
            <template v-if="canPromptInstall">
                <p class="text-sm font-bold text-slate-900">
                    Pasang Aplikasi CTQ RQC
                </p>
                <p class="mt-0.5 text-xs leading-relaxed text-slate-600">
                    Buka layar penuh dari layar utama HP tanpa address bar.
                </p>
                <button
                    type="button"
                    class="mt-2.5 inline-flex items-center gap-1.5 rounded-xl bg-blue-700 px-3.5 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:bg-blue-800 active:bg-blue-900"
                    @click="triggerInstall"
                >
                    <svg
                        class="h-3.5 w-3.5"
                        fill="none"
                        viewBox="0 0 24 24"
                        stroke-width="2"
                        stroke="currentColor"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3"
                        />
                    </svg>
                    Pasang
                </button>
            </template>

            <template v-else-if="showIosHint">
                <p class="text-sm font-bold text-slate-900">
                    Tambahkan ke Layar Utama
                </p>
                <p class="mt-0.5 text-xs leading-relaxed text-slate-600">
                    Ketuk ikon
                    <span class="font-semibold text-slate-800">Bagikan (Share)</span>
                    di browser, lalu pilih
                    <span class="font-semibold text-slate-800">Tambah ke Layar Utama</span>
                    untuk tampilan layar penuh.
                </p>
            </template>
        </div>

        <button
            type="button"
            class="absolute right-2.5 top-2.5 flex h-7 w-7 items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-600"
            aria-label="Tutup banner pasang aplikasi"
            @click="dismissBanner"
        >
            <svg
                class="h-4 w-4"
                fill="none"
                viewBox="0 0 24 24"
                stroke-width="2"
                stroke="currentColor"
            >
                <path
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    d="M6 18L18 6M6 6l12 12"
                />
            </svg>
        </button>
    </section>
</template>
