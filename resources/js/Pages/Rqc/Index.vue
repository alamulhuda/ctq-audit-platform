<script setup>
import PwaInstallBanner from '@/Components/Rqc/PwaInstallBanner.vue';
import RovingLayout from '@/Layouts/RovingLayout.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';

const props = defineProps({
    models: { type: Array, default: () => [] },
    hasAssignments: { type: Boolean, default: true },
    todayCount: { type: Number, default: 0 },
    todaySummary: {
        type: Object,
        default: () => ({ sessions: 0, defect: 0, models: 0, pass_rate: null }),
    },
    dailySessionTarget: { type: Number, default: 2 },
    defaultSamplePerProcess: { type: Number, default: 20 },
});

const page = usePage();
const user = computed(() => page.props.auth.user);
const success = computed(() => page.props.flash?.success);
const search = ref('');
const draftCount = ref(0);

onMounted(() => {
    try {
        const prefix = `rqc:draft:${user.value?.id}:`;

        draftCount.value = Object.keys(window.localStorage).filter((key) =>
            key.startsWith(prefix),
        ).length;
    } catch {
        draftCount.value = 0;
    }
});

const sessionCount = computed(
    () => Number(props.todaySummary?.sessions ?? props.todayCount) || 0,
);

const defectCount = computed(() => Number(props.todaySummary?.defect) || 0);

const auditedModelCount = computed(
    () => Number(props.todaySummary?.models) || 0,
);

const passRate = computed(() => {
    const value = props.todaySummary?.pass_rate;

    return value === null || value === undefined ? null : Number(value);
});

const passRateLabel = computed(() =>
    passRate.value === null ? '—' : `${(passRate.value * 100).toFixed(1)}%`,
);

const passRateClass = computed(() => {
    if (passRate.value === null) {
        return 'text-slate-400';
    }

    if (passRate.value >= 0.95) {
        return 'text-emerald-600';
    }

    return passRate.value >= 0.8 ? 'text-slate-900' : 'text-red-600';
});

const targetSessions = computed(
    () => Math.max(1, Number(props.dailySessionTarget) || 2),
);

const targetProgress = computed(() =>
    Math.min(100, Math.round((sessionCount.value / targetSessions.value) * 100)),
);

const initials = computed(() => {
    const words = String(user.value?.name ?? '')
        .trim()
        .split(/\s+/)
        .filter(Boolean);

    if (words.length === 0) {
        return '?';
    }

    return words
        .slice(0, 2)
        .map((word) => word[0].toUpperCase())
        .join('');
});

const greeting = computed(() => {
    const hour = new Date().getHours();

    if (hour < 11) {
        return 'Selamat pagi';
    }

    if (hour < 15) {
        return 'Selamat siang';
    }

    if (hour < 19) {
        return 'Selamat sore';
    }

    return 'Selamat malam';
});

const todayLabel = computed(() =>
    new Date().toLocaleDateString('id-ID', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
    }),
);

const filteredModels = computed(() => {
    const term = search.value.trim().toLowerCase();

    if (!term) {
        return props.models;
    }

    return props.models.filter(
        (model) =>
            model.name.toLowerCase().includes(term) ||
            (model.po_numbers ?? []).some((po) =>
                String(po).toLowerCase().includes(term),
            ),
    );
});

function badgeLabel(model) {
    if (model.purchase_orders_count === 0) {
        return 'Belum ada PO';
    }

    if (model.purchase_orders_count > 1) {
        return `${model.purchase_orders_count} PO Berjalan`;
    }

    return 'CTQ Audit';
}

function badgeClass(model) {
    if (model.purchase_orders_count === 0) {
        return 'bg-amber-100 text-amber-700';
    }

    if (model.purchase_orders_count > 1) {
        return 'bg-slate-100 text-slate-500';
    }

    return 'bg-emerald-100 text-emerald-700';
}
</script>

<template>
    <Head title="Input RQC" />

    <RovingLayout>
        <div class="space-y-4">
            <div
                v-if="success"
                class="flex items-start gap-2 rounded-2xl bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 ring-1 ring-emerald-100"
            >
                <svg
                    class="mt-0.5 h-4 w-4 shrink-0"
                    fill="none"
                    viewBox="0 0 24 24"
                    stroke-width="2"
                    stroke="currentColor"
                >
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        d="M4.5 12.75l6 6 9-13.5"
                    />
                </svg>
                {{ success }}
            </div>

            <PwaInstallBanner />

            <section
                class="overflow-hidden rounded-3xl bg-gradient-to-br from-white via-white to-emerald-50/70 p-4 shadow-sm ring-1 ring-slate-200/60"
            >
                <div class="flex items-start gap-3">
                    <div class="relative shrink-0">
                        <span
                            class="flex h-16 w-16 items-center justify-center rounded-2xl bg-blue-700 text-lg font-bold tracking-wide text-white shadow-sm"
                            aria-hidden="true"
                        >
                            {{ initials }}
                        </span>
                        <span
                            class="absolute -bottom-1 -right-1 h-5 w-5 rounded-full border-[3px] border-white bg-emerald-500"
                        />
                    </div>

                    <div class="min-w-0 flex-1">
                        <p class="text-xs font-medium text-slate-500">
                            {{ greeting }},
                        </p>
                        <h1
                            class="truncate text-xl font-extrabold leading-tight text-slate-900"
                        >
                            {{ user.name }}
                        </h1>
                        <p
                            class="mt-1 flex flex-wrap items-center gap-x-1.5 gap-y-0.5 text-[11px] font-medium text-slate-500"
                        >
                            <svg
                                class="h-3.5 w-3.5 shrink-0 text-slate-400"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke-width="1.7"
                                stroke="currentColor"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5"
                                />
                            </svg>
                            <span class="capitalize">{{ todayLabel }}</span>
                            <span class="text-slate-300">•</span>
                        </p>
                    </div>

                    <span
                        class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-emerald-100 px-2.5 py-1 text-[11px] font-semibold text-emerald-700"
                    >
                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-600" />
                        Aktif
                    </span>
                </div>

                <div class="mt-4 grid grid-cols-2 gap-2.5">
                    <div class="rounded-2xl bg-slate-100/80 p-3">
                        <div class="flex items-start justify-between gap-2">
                            <p
                                class="text-[10px] font-bold uppercase tracking-wide text-slate-600"
                            >
                                Sesi Hari Ini
                            </p>
                            <span
                                class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-blue-100 text-blue-700"
                            >
                                <svg
                                    class="h-4 w-4"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke-width="1.8"
                                    stroke="currentColor"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-4.65 2.164h3.75a1.5 1.5 0 011.5 1.5v8.25a1.5 1.5 0 01-1.5 1.5H6.75a1.5 1.5 0 01-1.5-1.5V9.75a1.5 1.5 0 011.5-1.5z"
                                    />
                                </svg>
                            </span>
                        </div>
                        <p class="mt-2 flex items-baseline gap-1">
                            <span
                                class="text-3xl font-extrabold leading-none text-slate-900"
                            >
                                {{ sessionCount }}
                            </span>
                            <span class="text-xs font-medium text-slate-500">
                                Sesi
                            </span>
                        </p>
                        <p
                            class="mt-2 inline-flex items-center gap-1 rounded-lg bg-white/80 px-2 py-1 text-[10px] font-medium text-slate-600 ring-1 ring-slate-200"
                        >
                            Selesai: {{ sessionCount }}
                            <span class="text-slate-300">•</span>
                            Draft: {{ draftCount }}
                        </p>
                    </div>

                    <div class="rounded-2xl bg-slate-100/80 p-3">
                        <div class="flex items-start justify-between gap-2">
                            <p
                                class="text-[10px] font-bold uppercase tracking-wide text-slate-600"
                            >
                                Pass Rate
                            </p>
                            <span
                                class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-emerald-100 text-emerald-700"
                            >
                                <svg
                                    class="h-4 w-4"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke-width="1.8"
                                    stroke="currentColor"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z"
                                    />
                                </svg>
                            </span>
                        </div>
                        <p
                            class="mt-2 text-3xl font-extrabold leading-none"
                            :class="passRateClass"
                        >
                            {{ passRateLabel }}
                        </p>
                        <p
                            class="mt-2 inline-flex items-center gap-1 rounded-lg bg-emerald-50 px-2 py-1 text-[10px] font-medium text-emerald-700 ring-1 ring-emerald-100"
                        >
                            {{ defectCount }} Defect
                            <span class="text-emerald-400">•</span>
                            {{ auditedModelCount }} Model
                        </p>
                    </div>
                </div>

                <div class="mt-4 border-t border-slate-200/70 pt-3">
                    <div class="flex items-center justify-between gap-2 text-xs">
                        <span class="flex items-center gap-1.5 font-medium text-slate-600">
                            <svg
                                class="h-4 w-4 text-blue-700"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke-width="1.8"
                                stroke="currentColor"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="M2.25 18L9 11.25l4.306 4.307a11.95 11.95 0 015.814-5.519l2.74-1.22m0 0l-5.94-2.28m5.94 2.28l-2.28 5.941"
                                />
                            </svg>
                            Progres input hari ini:
                            {{ sessionCount }}/{{ targetSessions }} sesi
                        </span>
                        <span class="font-bold text-blue-700">
                            {{ targetProgress }}%
                        </span>
                    </div>
                    <div class="mt-2 h-2 overflow-hidden rounded-full bg-slate-200/80">
                        <div
                            class="h-full rounded-full bg-blue-700 transition-all"
                            :style="{ width: `${targetProgress}%` }"
                        />
                    </div>
                    <p class="mt-1.5 text-[10px] text-slate-500">
                        Target cell: 2 sesi per hari. Sampel tiap sesi mengikuti
                        jumlah qty check seluruh proses dari area yang dipilih.
                    </p>
                </div>
            </section>

            <div class="relative">
                <span
                    class="pointer-events-none absolute inset-y-0 left-0 flex w-11 items-center justify-center text-slate-400"
                >
                    <svg
                        class="h-5 w-5"
                        fill="none"
                        viewBox="0 0 24 24"
                        stroke-width="1.8"
                        stroke="currentColor"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z"
                        />
                    </svg>
                </span>
                <input
                    v-model="search"
                    type="search"
                    placeholder="Cari model atau PO..."
                    class="h-12 w-full rounded-xl border-slate-200 bg-white pl-11 pr-4 text-sm text-slate-800 placeholder:text-slate-400 focus:border-brand-500 focus:ring-brand-500"
                />
            </div>

            <section>
                <div class="mb-3 flex items-end justify-between gap-3 px-0.5">
                    <div>
                        <h2 class="text-lg font-bold text-slate-900">
                            Antrean model
                        </h2>
                        <p class="text-xs text-slate-500">
                            Pilih model yang siap diaudit
                        </p>
                    </div>
                    <span
                        v-if="models.length"
                        class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-white px-2.5 py-1 text-[11px] font-medium text-slate-600 ring-1 ring-slate-200"
                    >
                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-500" />
                        {{ models.length }} model aktif
                    </span>
                </div>

                <div
                    v-if="models.length === 0"
                    class="rounded-3xl border border-dashed border-slate-300 bg-white/70 p-8 text-center"
                >
                    <span
                        class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-slate-100"
                    >
                        <svg
                            class="h-6 w-6 text-slate-400"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke-width="1.5"
                            stroke="currentColor"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5m8.25 3v6.75m0 0l-3-3m3 3l3-3M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z"
                            />
                        </svg>
                    </span>
                    <p class="mt-3 font-semibold text-slate-800">
                        {{
                            hasAssignments
                                ? 'Belum ada model dengan setup CTQ aktif.'
                                : 'Belum ada model yang ditugaskan untuk Anda.'
                        }}
                    </p>
                    <p class="mt-1 text-sm text-slate-500">
                        {{
                            hasAssignments
                                ? 'Hubungi admin untuk melengkapi setup model, area, dan defect.'
                                : 'Hubungi admin agar model tugas Anda diatur.'
                        }}
                    </p>
                </div>

                <div
                    v-else-if="filteredModels.length === 0"
                    class="rounded-3xl border border-dashed border-slate-300 bg-white/70 p-8 text-center"
                >
                    <p class="font-semibold text-slate-800">
                        Model tidak ditemukan.
                    </p>
                    <p class="mt-1 text-sm text-slate-500">
                        Coba kata kunci lain atau nomor PO yang berbeda.
                    </p>
                    <button
                        type="button"
                        class="mt-3 text-sm font-semibold text-brand-700"
                        @click="search = ''"
                    >
                        Hapus pencarian
                    </button>
                </div>

                <ul v-else class="space-y-2.5">
                    <li v-for="model in filteredModels" :key="model.id">
                        <Link
                            :href="route('rqc.input.create', model.id)"
                            class="group flex items-center gap-3 rounded-2xl bg-white p-3.5 shadow-sm ring-1 ring-slate-200/60 transition hover:ring-brand-300 active:bg-slate-50"
                        >
                            <span
                                class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-[#e6eefb] text-[#1d4f8f]"
                            >
                                <svg
                                    class="h-6 w-6"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke-width="1.5"
                                    stroke="currentColor"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        d="M21 7.5l-9-5.25L3 7.5m18 0l-9 5.25m9-5.25v9l-9 5.25M3 7.5l9 5.25M3 7.5v9l9 5.25m0-9v9"
                                    />
                                </svg>
                            </span>

                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                    <p
                                        class="truncate text-[16px] font-bold leading-tight text-slate-900"
                                    >
                                        {{ model.name }}
                                    </p>
                                    <span
                                        class="shrink-0 rounded-full px-2 py-0.5 text-[10px] font-semibold"
                                        :class="badgeClass(model)"
                                    >
                                        {{ badgeLabel(model) }}
                                    </span>
                                </div>
                                <p
                                    class="mt-1 flex items-center gap-1.5 text-xs text-slate-500"
                                >
                                    <svg
                                        class="h-3.5 w-3.5 text-slate-400"
                                        fill="none"
                                        viewBox="0 0 24 24"
                                        stroke-width="1.7"
                                        stroke="currentColor"
                                    >
                                        <path
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            d="M10.5 6h9.75M10.5 6a1.5 1.5 0 11-3 0m3 0a1.5 1.5 0 10-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-9.75 0h9.75"
                                        />
                                    </svg>
                                    <span>{{ model.processes_count }} proses</span>
                                    <span class="text-slate-300">·</span>
                                    <span># {{ model.purchase_orders_count }} PO</span>
                                </p>
                            </div>

                            <span
                                class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-slate-300 transition group-hover:bg-brand-50 group-hover:text-brand-600"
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
                                        d="M8.25 4.5l7.5 7.5-7.5 7.5"
                                    />
                                </svg>
                            </span>
                        </Link>
                    </li>
                </ul>
            </section>

            <section
                class="flex items-start gap-3 rounded-2xl bg-[#eef1f6] p-4"
            >
                <span
                    class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#dde6f3] text-[#1d4f8f]"
                >
                    <svg
                        class="h-5 w-5"
                        fill="none"
                        viewBox="0 0 24 24"
                        stroke-width="1.7"
                        stroke="currentColor"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z"
                        />
                    </svg>
                </span>
                <div class="min-w-0">
                    <p class="text-sm font-bold text-slate-800">Prosedur CTQ Aktif</p>
                    <p class="mt-0.5 text-sm leading-relaxed text-slate-600">
                        Qty check per proses mengikuti setup CTQ (bawaan
                        {{ defaultSamplePerProcess }} pcs).
                    </p>
                </div>
            </section>
        </div>
    </RovingLayout>
</template>
