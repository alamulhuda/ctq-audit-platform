<script setup>
import RovingLayout from '@/Layouts/RovingLayout.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    sessions: { type: Object, required: true },
    filters: {
        type: Object,
        default: () => ({ period: 'all', date: null }),
    },
});

const page = usePage();
const success = computed(() => page.props.flash?.success);
const warning = computed(() => page.props.flash?.warning);

const periods = [
    { key: 'all', label: 'Semua' },
    { key: 'today', label: 'Hari Ini' },
    { key: 'week', label: 'Minggu Ini' },
    { key: 'month', label: 'Bulan Ini' },
];

const activePeriod = computed(() => props.filters?.period ?? 'all');

function filterHref(period) {
    return period === 'all'
        ? route('rqc.history')
        : route('rqc.history', { period });
}

function applyDate(event) {
    const value = event.target.value;

    if (!value) {
        return;
    }

    router.get(
        route('rqc.history'),
        { period: 'date', date: value },
        { preserveScroll: true, preserveState: true, replace: true },
    );
}

function formatPercent(value) {
    return `${(Number(value) * 100).toFixed(1)}%`;
}

function formatDate(value) {
    return new Date(`${value}T00:00:00`).toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
}

function passRateClass(value) {
    const rate = Number(value);

    if (rate >= 1) {
        return 'text-emerald-600';
    }

    return rate >= 0.8 ? 'text-slate-900' : 'text-red-600';
}
</script>

<template>
    <Head title="Riwayat RQC" />

    <RovingLayout subtitle="Riwayat Audit">
        <div class="space-y-4">
            <div
                v-if="success"
                class="rounded-2xl bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 ring-1 ring-emerald-100"
            >
                {{ success }}
            </div>

            <div
                v-if="warning"
                class="rounded-2xl bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800 ring-1 ring-amber-100"
            >
                {{ warning }}
            </div>

            <div class="flex items-center justify-between gap-3">
                <div class="flex min-w-0 items-center gap-2">
                    <h1 class="truncate text-2xl font-extrabold tracking-tight text-slate-900">
                        Riwayat input
                    </h1>
                    <span
                        class="shrink-0 rounded-full bg-slate-200/80 px-2.5 py-1 text-[11px] font-semibold text-slate-600"
                    >
                        {{ sessions.total }} sesi
                    </span>
                </div>
                <Link
                    :href="route('rqc.index')"
                    class="inline-flex shrink-0 items-center gap-1.5 rounded-xl bg-blue-700 px-3.5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-blue-800 active:bg-blue-800"
                >
                    <svg
                        class="h-4 w-4"
                        fill="none"
                        viewBox="0 0 24 24"
                        stroke-width="2.2"
                        stroke="currentColor"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            d="M12 4.5v15m7.5-7.5h-15"
                        />
                    </svg>
                    Input baru
                </Link>
            </div>

            <div class="scrollbar-hide -mx-4 overflow-x-auto px-4 pb-1">
                <div class="flex w-max items-center gap-2">
                    <Link
                        v-for="period in periods"
                        :key="period.key"
                        :href="filterHref(period.key)"
                        preserve-scroll
                        class="shrink-0 rounded-full px-4 py-2 text-sm font-medium transition"
                        :class="
                            activePeriod === period.key
                                ? 'bg-blue-700 text-white shadow-sm'
                                : 'bg-white text-slate-600 ring-1 ring-slate-200 active:bg-slate-50'
                        "
                    >
                        {{ period.label }}
                    </Link>

                    <span
                        v-if="activePeriod === 'date'"
                        class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-blue-700 py-2 pl-3.5 pr-2 text-sm font-medium text-white"
                    >
                        {{ formatDate(filters.date) }}
                        <Link
                            :href="route('rqc.history')"
                            class="flex h-5 w-5 items-center justify-center rounded-full bg-white/20 text-white"
                            aria-label="Hapus filter tanggal"
                        >
                            <svg
                                class="h-3 w-3"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke-width="2.5"
                                stroke="currentColor"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="M6 18L18 6M6 6l12 12"
                                />
                            </svg>
                        </Link>
                    </span>

                    <label
                        class="relative flex h-9 w-10 shrink-0 cursor-pointer items-center justify-center rounded-full bg-white text-slate-600 ring-1 ring-slate-200 active:bg-slate-50"
                        :class="
                            activePeriod === 'date'
                                ? 'bg-[#e6eefb] text-[#1d4f8f] ring-[#d6e3f6]'
                                : ''
                        "
                        aria-label="Pilih tanggal"
                    >
                        <input
                            type="date"
                            class="absolute inset-0 h-full w-full cursor-pointer opacity-0"
                            :value="filters.date ?? ''"
                            aria-label="Pilih tanggal riwayat"
                            @change="applyDate"
                        />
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
                                d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5"
                            />
                        </svg>
                    </label>
                </div>
            </div>

            <div
                v-if="sessions.data.length === 0"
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
                            d="M12 6v6l4 2m5-2a9 9 0 11-18 0 9 9 0 0118 0z"
                        />
                    </svg>
                </span>
                <p class="mt-3 font-semibold text-slate-800">
                    {{
                        activePeriod === 'all'
                            ? 'Belum ada riwayat.'
                            : 'Belum ada sesi pada periode ini.'
                    }}
                </p>
                <p class="mt-1 text-sm text-slate-500">
                    {{
                        activePeriod === 'all'
                            ? 'Sesi yang Anda input akan muncul di sini.'
                            : 'Coba pilih periode lain atau input sesi baru.'
                    }}
                </p>
            </div>

            <ul v-else class="space-y-3">
                <li v-for="session in sessions.data" :key="session.id">
                    <Link
                        :href="route('rqc.history.show', session.id)"
                        class="block rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200/60 transition hover:ring-brand-300 active:bg-slate-50"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex min-w-0 items-center gap-1">
                                <p class="truncate text-lg font-bold text-slate-900">
                                    {{ session.model }}
                                </p>
                                <svg
                                    class="h-4 w-4 shrink-0 text-slate-400"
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
                            </div>

                            <span
                                class="inline-flex shrink-0 items-center gap-1 rounded-full px-2.5 py-1 text-xs font-semibold"
                                :class="
                                    session.defect_rate > 0
                                        ? 'bg-red-50 text-red-600'
                                        : 'bg-emerald-50 text-emerald-700'
                                "
                            >
                                <svg
                                    v-if="session.defect_rate > 0"
                                    class="h-3.5 w-3.5"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke-width="1.8"
                                    stroke="currentColor"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z"
                                    />
                                </svg>
                                <svg
                                    v-else
                                    class="h-3.5 w-3.5"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke-width="1.8"
                                    stroke="currentColor"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z"
                                    />
                                </svg>
                                {{ formatPercent(session.defect_rate) }}
                            </span>
                        </div>

                        <p class="mt-1.5 text-sm font-medium text-slate-700">
                            {{ session.inspected_date }}
                            <span class="text-slate-300">·</span>
                            {{ session.checking_time === 'MORNING' ? 'Morning' : 'Afternoon' }}
                            <span class="text-slate-300">·</span>
                            {{ session.cell }}
                            <span class="text-slate-300">·</span>
                            {{ session.areas?.join(', ') || '—' }}
                        </p>
                        <p class="mt-1 text-sm text-slate-500">
                            # PO {{ session.po_number }}
                            <span v-if="session.article">· {{ session.article }}</span>
                        </p>

                        <dl
                            class="mt-3 grid grid-cols-3 rounded-xl bg-slate-100/80 py-2.5 text-center"
                        >
                            <div>
                                <dt class="text-xs font-medium text-slate-500">Proses</dt>
                                <dd class="text-base font-bold text-slate-900">
                                    {{ session.processes_count }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs font-medium text-slate-500">Defect</dt>
                                <dd
                                    class="text-base font-bold"
                                    :class="
                                        session.total_defect > 0
                                            ? 'text-red-600'
                                            : 'text-slate-900'
                                    "
                                >
                                    {{ session.total_defect }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs font-medium text-slate-500">Pass rate</dt>
                                <dd
                                    class="text-base font-bold"
                                    :class="passRateClass(session.pass_rate)"
                                >
                                    {{ formatPercent(session.pass_rate) }}
                                </dd>
                            </div>
                        </dl>
                    </Link>
                </li>
            </ul>

            <div v-if="sessions.links.length > 3" class="flex flex-wrap gap-2">
                <component
                    :is="link.url ? Link : 'span'"
                    v-for="link in sessions.links"
                    :key="link.label"
                    :href="link.url"
                    class="rounded-xl px-3 py-2 text-sm"
                    :class="
                        link.active
                            ? 'bg-blue-700 font-semibold text-white'
                            : link.url
                              ? 'bg-white text-slate-700 shadow-sm ring-1 ring-slate-200/60'
                              : 'cursor-default bg-slate-100 text-slate-400'
                    "
                >
                    <span v-html="link.label" />
                </component>
            </div>
        </div>
    </RovingLayout>
</template>
