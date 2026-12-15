<script setup>
import { computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft, Home, LogOut, ShieldAlert } from 'lucide-vue-next';

const props = defineProps({
    status: { type: Number, default: 403 },
    title: { type: String, default: 'Akses Ditolak' },
    message: {
        type: String,
        default: 'Akun ini tidak memiliki izin untuk membuka halaman tersebut.',
    },
    home_url: { type: String, default: '/' },
    user: { type: Object, default: null },
});

const roleLabel = computed(() => {
    const role = props.user?.role;
    if (role === 'admin') return 'Admin';
    if (role === 'auditor') return 'Auditor';
    if (role === 'document') return 'Document';
    if (role === 'roving') return 'Roving';
    return role || 'Pengguna';
});

const homeButtonLabel = computed(() => {
    if (props.home_url === '/rqc') return 'Kembali ke RQC';
    if (props.home_url === '/ctq-documents') return 'Buka CTQ Document';
    if (props.home_url === '/admin/ctq-documents') return 'Ke Panel CTQ Document';
    return 'Kembali ke Beranda';
});

function switchAccount() {
    router.post('/logout');
}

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
                    class="pointer-events-none absolute -right-10 -top-10 size-36 rounded-full bg-sky-400/10 blur-2xl"
                />
                <div
                    class="pointer-events-none absolute -bottom-10 -left-10 size-36 rounded-full bg-rose-500/15 blur-2xl"
                />

                <div class="relative flex flex-col items-center">
                    <div
                        class="flex size-16 items-center justify-center rounded-2xl bg-rose-500/15 text-rose-300 ring-1 ring-rose-400/30"
                    >
                        <ShieldAlert class="size-8" />
                    </div>

                    <span
                        class="mt-4 inline-flex items-center rounded-full bg-rose-500/20 px-3 py-1 text-[11px] font-bold uppercase tracking-wider text-rose-200 ring-1 ring-rose-400/30"
                    >
                        Error {{ status }} &middot; Terbatas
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

                <!-- Active account info -->
                <div
                    v-if="user"
                    class="mt-5 flex items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3"
                >
                    <div class="min-w-0">
                        <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">
                            Masuk sebagai
                        </p>
                        <p class="mt-0.5 truncate text-sm font-bold text-slate-800">
                            {{ user.name }}
                        </p>
                        <p v-if="user.nik" class="font-mono text-[11px] text-slate-500">
                            {{ user.nik }}
                        </p>
                    </div>
                    <span
                        class="shrink-0 rounded-lg bg-slate-200/80 px-2.5 py-1 text-[11px] font-bold uppercase tracking-wide text-slate-700"
                    >
                        {{ roleLabel }}
                    </span>
                </div>

                <!-- Actions -->
                <div class="mt-6 flex flex-col gap-2.5">
                    <Link
                        :href="home_url"
                        class="inline-flex h-11 w-full items-center justify-center gap-2 rounded-xl bg-[#0661b4] px-4 text-sm font-bold text-white shadow-sm transition hover:bg-[#055299] active:scale-[0.99]"
                    >
                        <Home class="size-4" />
                        <span>{{ homeButtonLabel }}</span>
                    </Link>

                    <div class="grid grid-cols-2 gap-2.5">
                        <button
                            type="button"
                            class="inline-flex h-10 items-center justify-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                            @click="goBack"
                        >
                            <ArrowLeft class="size-3.5" />
                            <span>Sebelumnya</span>
                        </button>

                        <button
                            v-if="user"
                            type="button"
                            class="inline-flex h-10 items-center justify-center gap-1.5 rounded-xl border border-rose-200 bg-rose-50 px-3 text-xs font-semibold text-rose-700 transition hover:bg-rose-100"
                            @click="switchAccount"
                        >
                            <LogOut class="size-3.5" />
                            <span>Ganti Akun</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
