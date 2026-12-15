<script setup>
import { computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft, FileSearch, Home } from 'lucide-vue-next';

const props = defineProps({
    status: { type: Number, default: 404 },
    title: { type: String, default: 'Dokumen Tidak Ditemukan' },
    message: {
        type: String,
        default:
            'Halaman atau dokumen yang Anda cari tidak ditemukan. QR Code mungkin sudah diperbarui atau data telah dihapus.',
    },
    home_url: { type: String, default: '/' },
});

const homeButtonLabel = computed(() => {
    if (props.home_url === '/rqc') return 'Kembali ke RQC';
    if (props.home_url === '/ctq-documents') return 'Buka CTQ Document';
    if (props.home_url === '/admin/ctq-documents') return 'Ke Panel CTQ Document';
    return 'Kembali ke Beranda';
});

function goBack() {
    if (typeof window !== 'undefined' && window.history.length > 1) {
        window.history.back();
    } else {
        router.visit(props.home_url || '/');
    }
}
</script>

<template>
    <Head :title="`${status} — ${title}`" />

    <div
        class="flex min-h-[100dvh] flex-col items-center justify-center bg-slate-100 px-4 py-8 text-slate-900"
    >
        <div
            class="w-full max-w-md overflow-hidden rounded-[24px] bg-white shadow-[0_24px_60px_-24px_rgba(15,23,42,0.25)] ring-1 ring-slate-200/80"
        >
            <!-- Top navy accent header -->
            <div class="relative overflow-hidden bg-[#0d1f33] px-6 pb-8 pt-7 text-center text-white">
                <div
                    class="pointer-events-none absolute -right-10 -top-10 size-36 rounded-full bg-sky-400/15 blur-2xl"
                />
                <div
                    class="pointer-events-none absolute -bottom-10 -left-10 size-36 rounded-full bg-amber-400/15 blur-2xl"
                />

                <div class="relative flex flex-col items-center">
                    <div
                        class="flex size-16 items-center justify-center rounded-2xl bg-amber-400/15 text-amber-300 ring-1 ring-amber-400/30"
                    >
                        <FileSearch class="size-8" />
                    </div>

                    <span
                        class="mt-4 inline-flex items-center rounded-full bg-amber-400/20 px-3 py-1 text-[11px] font-bold uppercase tracking-wider text-amber-200 ring-1 ring-amber-400/30"
                    >
                        Error {{ status }} &middot; Tidak Ditemukan
                    </span>

                    <h1 class="mt-3 text-xl font-extrabold tracking-tight text-white sm:text-2xl">
                        {{ title }}
                    </h1>
                </div>
            </div>

            <!-- Body -->
            <div class="px-6 py-6">
                <p class="text-center text-sm leading-relaxed text-slate-600">
                    {{ message }}
                </p>

                <!-- Actions -->
                <div class="mt-6 flex flex-col gap-2.5">
                    <Link
                        :href="home_url"
                        class="inline-flex h-11 w-full items-center justify-center gap-2 rounded-xl bg-[#0661b4] px-4 text-sm font-bold text-white shadow-sm transition hover:bg-[#055299] active:scale-[0.99]"
                    >
                        <Home class="size-4" />
                        <span>{{ homeButtonLabel }}</span>
                    </Link>

                    <button
                        type="button"
                        class="inline-flex h-10 w-full items-center justify-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                        @click="goBack"
                    >
                        <ArrowLeft class="size-3.5" />
                        <span>Halaman Sebelumnya</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
