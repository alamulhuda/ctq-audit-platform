<script setup>
import DatePicker from '@/Components/ui/DatePicker.vue';
import RovingLayout from '@/Layouts/RovingLayout.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    sessions: { type: Object, required: true },
    models: { type: Array, default: () => [] },
    filters: {
        type: Object,
        default: () => ({ period: 'all', date: null, q: '', model_id: null }),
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
const activeModelId = computed(() =>
    props.filters?.model_id ? Number(props.filters.model_id) : null,
);
const activeModelName = computed(
    () =>
        props.models.find((m) => Number(m.id) === activeModelId.value)?.name ??
        '',
);

const search = ref(props.filters?.q ?? '');
const filterSheetOpen = ref(false);
const draftModelId = ref(activeModelId.value);

let searchTimer = null;

watch(
    () => props.filters?.q,
    (next) => {
        const normalized = next ?? '';
        if (normalized !== search.value) {
            search.value = normalized;
        }
    },
);

function buildQuery(overrides = {}) {
    const period =
        overrides.period !== undefined ? overrides.period : activePeriod.value;
    const date =
        overrides.date !== undefined ? overrides.date : props.filters?.date;
    const q =
        overrides.q !== undefined ? overrides.q : String(search.value ?? '').trim();
    const modelId =
        overrides.model_id !== undefined
            ? overrides.model_id
            : activeModelId.value;

    const params = {};
    if (period && period !== 'all') {
        params.period = period;
    }
    if (period === 'date' && date) {
        params.date = date;
    }
    if (q) {
        params.q = q;
    }
    if (modelId) {
        params.model_id = modelId;
    }

    return params;
}

function visitHistory(overrides = {}) {
    router.get(route('rqc.history'), buildQuery(overrides), {
        preserveScroll: true,
        preserveState: true,
        replace: true,
    });
}

function filterHref(period) {
    return route('rqc.history', buildQuery({ period, date: null }));
}

function clearDateHref() {
    return route('rqc.history', buildQuery({ period: 'all', date: null }));
}

function applyDate(value) {
    if (!value) {
        visitHistory({ period: 'all', date: null });
        return;
    }

    visitHistory({ period: 'date', date: value });
}

watch(search, (next) => {
    if (searchTimer) {
        clearTimeout(searchTimer);
    }
    searchTimer = setTimeout(() => {
        const trimmed = String(next ?? '').trim();
        if (trimmed === String(props.filters?.q ?? '').trim()) {
            return;
        }
        visitHistory({ q: trimmed });
    }, 280);
});

function clearSearch() {
    search.value = '';
    if (searchTimer) {
        clearTimeout(searchTimer);
    }
    visitHistory({ q: '' });
}

function openFilterSheet() {
    draftModelId.value = activeModelId.value;
    filterSheetOpen.value = true;
}

function closeFilterSheet() {
    filterSheetOpen.value = false;
}

function resetDraftModel() {
    draftModelId.value = null;
}

function applyModelFilter() {
    filterSheetOpen.value = false;
    visitHistory({ model_id: draftModelId.value });
}

function clearModelFilter() {
    visitHistory({ model_id: null });
}

function handleEscape(event) {
    if (event.key === 'Escape' && filterSheetOpen.value) {
        closeFilterSheet();
    }
}

onMounted(() => {
    document.addEventListener('keydown', handleEscape);
});

onBeforeUnmount(() => {
    if (searchTimer) {
        clearTimeout(searchTimer);
    }
    document.removeEventListener('keydown', handleEscape);
});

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

const hasActiveFilter = computed(
    () =>
        activePeriod.value !== 'all' ||
        Boolean(props.filters?.q) ||
        Boolean(activeModelId.value),
);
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
                    <h1
                        class="truncate text-2xl font-extrabold tracking-tight text-slate-900"
                    >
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

            <!-- Filter periode / tanggal -->
            <div class="scrollbar-hide -mx-4 overflow-x-auto px-4 pb-1">
                <div class="flex w-max items-center gap-2">
                    <Link
                        v-for="period in periods"
                        :key="period.key"
                        :href="filterHref(period.key)"
                        preserve-scroll
                        preserve-state
                        replace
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
                            :href="clearDateHref()"
                            preserve-scroll
                            preserve-state
                            replace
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

                    <DatePicker
                        :model-value="filters.date ?? ''"
                        icon-only
                        clearable
                        aria-label="Pilih tanggal riwayat"
                        :class="
                            activePeriod === 'date'
                                ? 'h-9 w-10 shrink-0 rounded-full bg-[#e6eefb] text-[#1d4f8f] ring-1 ring-[#d6e3f6]'
                                : 'h-9 w-10 shrink-0 rounded-full bg-white text-slate-600 ring-1 ring-slate-200 active:bg-slate-50'
                        "
                        @change="applyDate"
                    />
                </div>
            </div>

            <!-- Pencarian & tombol Filter Model -->
            <div class="flex items-center gap-2.5">
                <div class="relative min-w-0 flex-1">
                    <span
                        class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-slate-400"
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
                                d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z"
                            />
                        </svg>
                    </span>
                    <input
                        v-model="search"
                        type="search"
                        placeholder="Cari model, PO, cell..."
                        class="h-11 w-full rounded-2xl border-0 bg-white pl-10 pr-9 text-sm text-slate-800 shadow-sm ring-1 ring-slate-200/80 placeholder:text-slate-400 focus:ring-2 focus:ring-blue-600"
                    />
                    <button
                        v-if="search"
                        type="button"
                        class="absolute inset-y-0 right-2.5 flex items-center text-slate-400 active:text-slate-700"
                        aria-label="Hapus pencarian"
                        @click="clearSearch"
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
                </div>

                <button
                    type="button"
                    class="relative flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl shadow-sm ring-1 transition"
                    :class="
                        activeModelId
                            ? 'bg-blue-50 text-blue-700 ring-blue-200'
                            : 'bg-white text-slate-700 ring-slate-200/80 active:bg-slate-50'
                    "
                    aria-label="Filter model"
                    @click="openFilterSheet"
                >
                    <svg
                        class="h-5 w-5"
                        fill="none"
                        viewBox="0 0 24 24"
                        stroke-width="2"
                        stroke="currentColor"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            d="M3.75 6.75h16.5M6.75 12h10.5m-7.5 5.25h4.5"
                        />
                    </svg>
                    <span
                        v-if="activeModelId"
                        class="absolute right-2 top-2 h-2 w-2 rounded-full bg-blue-600 ring-2 ring-white"
                    />
                </button>
            </div>

            <!-- Chip filter model aktif -->
            <div v-if="activeModelName" class="flex items-center gap-2">
                <span
                    class="inline-flex items-center gap-1.5 rounded-full bg-blue-50 py-1 pl-3 pr-1.5 text-xs font-semibold text-blue-700 ring-1 ring-blue-200/80"
                >
                    Model: {{ activeModelName }}
                    <button
                        type="button"
                        class="flex h-4 w-4 items-center justify-center rounded-full bg-blue-200/70 text-blue-800"
                        aria-label="Hapus filter model"
                        @click="clearModelFilter"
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
                    </button>
                </span>
            </div>

            <!-- Empty state -->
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
                        hasActiveFilter
                            ? 'Tidak ada sesi yang cocok.'
                            : 'Belum ada riwayat.'
                    }}
                </p>
                <p class="mt-1 text-sm text-slate-500">
                    {{
                        hasActiveFilter
                            ? 'Coba ubah kata kunci pencarian, periode, atau filter model.'
                            : 'Sesi yang Anda input akan muncul di sini.'
                    }}
                </p>
            </div>

            <!-- Daftar riwayat bentuk baris ringkas -->
            <div
                v-else
                class="overflow-hidden rounded-3xl bg-white shadow-sm ring-1 ring-slate-200/60"
            >
                <ul class="divide-y divide-slate-100">
                    <li v-for="session in sessions.data" :key="session.id">
                        <Link
                            :href="route('rqc.history.show', session.id)"
                            class="flex items-center gap-3 px-4 py-3.5 transition active:bg-slate-50"
                        >
                            <span
                                class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full"
                                :class="
                                    session.total_defect > 0
                                        ? 'bg-red-50 text-red-600'
                                        : 'bg-emerald-50 text-emerald-600'
                                "
                            >
                                <svg
                                    v-if="session.total_defect > 0"
                                    class="h-5 w-5"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke-width="2"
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
                                    class="h-5 w-5"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke-width="2.2"
                                    stroke="currentColor"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        d="M4.5 12.75l6 6 9-13.5"
                                    />
                                </svg>
                            </span>

                            <div class="min-w-0 flex-1">
                                <p
                                    class="truncate text-[15px] font-bold leading-snug text-slate-900"
                                >
                                    {{ session.model }}
                                </p>
                                <p class="mt-0.5 truncate text-xs text-slate-500">
                                    {{ formatDate(session.inspected_date) }} ·
                                    {{
                                        session.checking_time === 'MORNING'
                                            ? 'Morning'
                                            : 'Afternoon'
                                    }}
                                    · {{ session.cell }}
                                </p>
                                <p
                                    class="mt-0.5 truncate text-[11px] text-slate-400"
                                >
                                    PO {{ session.po_number }}
                                    <span v-if="session.areas?.length">
                                        · {{ session.areas.join(', ') }}
                                    </span>
                                </p>
                            </div>

                            <div class="shrink-0 text-right">
                                <p
                                    class="text-sm font-bold tabular-nums"
                                    :class="passRateClass(session.pass_rate)"
                                >
                                    {{ formatPercent(session.pass_rate) }}
                                </p>
                                <p
                                    class="mt-0.5 text-[11px] font-medium"
                                    :class="
                                        session.total_defect > 0
                                            ? 'text-red-500'
                                            : 'text-slate-400'
                                    "
                                >
                                    {{ session.total_defect }} defect
                                </p>
                            </div>
                        </Link>
                    </li>
                </ul>
            </div>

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

        <!-- Bottom sheet Filter Model -->
        <Teleport to="body">
            <Transition
                enter-active-class="transition duration-200 ease-out"
                enter-from-class="opacity-0"
                enter-to-class="opacity-100"
                leave-active-class="transition duration-150 ease-in"
                leave-from-class="opacity-100"
                leave-to-class="opacity-0"
            >
                <div
                    v-if="filterSheetOpen"
                    class="fixed inset-0 z-50 bg-slate-900/45 backdrop-blur-[1px]"
                    @click="closeFilterSheet"
                />
            </Transition>

            <Transition
                enter-active-class="transition duration-250 ease-out"
                enter-from-class="translate-y-full"
                enter-to-class="translate-y-0"
                leave-active-class="transition duration-200 ease-in"
                leave-from-class="translate-y-0"
                leave-to-class="translate-y-full"
            >
                <div
                    v-if="filterSheetOpen"
                    class="fixed inset-x-0 bottom-0 z-50 mx-auto w-full max-w-3xl rounded-t-3xl bg-white shadow-2xl pb-[max(1.25rem,env(safe-area-inset-bottom))]"
                    role="dialog"
                    aria-modal="true"
                    aria-label="Filter Model"
                >
                    <div class="flex justify-center pt-3">
                        <span class="h-1 w-10 rounded-full bg-slate-300" />
                    </div>

                    <div
                        class="flex items-center justify-between px-5 pb-3 pt-4"
                    >
                        <h2 class="text-lg font-extrabold text-slate-900">
                            Filter Model
                        </h2>
                        <button
                            type="button"
                            class="text-sm font-semibold text-blue-700 underline decoration-blue-300 underline-offset-4 active:text-blue-800"
                            @click="resetDraftModel"
                        >
                            Reset
                        </button>
                    </div>

                    <div class="px-5">
                        <p class="text-xs font-semibold text-slate-400">
                            Pilih model
                        </p>
                    </div>

                    <div
                        class="mt-2 max-h-[50dvh] divide-y divide-slate-100 overflow-y-auto px-5"
                    >
                        <button
                            type="button"
                            class="flex w-full items-center justify-between gap-3 py-3.5 text-left active:bg-slate-50"
                            @click="draftModelId = null"
                        >
                            <span
                                class="text-[15px]"
                                :class="
                                    draftModelId === null
                                        ? 'font-bold text-slate-900'
                                        : 'font-medium text-slate-700'
                                "
                            >
                                Semua Model
                            </span>
                            <span
                                class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full border-2 transition"
                                :class="
                                    draftModelId === null
                                        ? 'border-blue-700'
                                        : 'border-slate-300'
                                "
                            >
                                <span
                                    v-if="draftModelId === null"
                                    class="h-2.5 w-2.5 rounded-full bg-blue-700"
                                />
                            </span>
                        </button>

                        <button
                            v-for="model in models"
                            :key="model.id"
                            type="button"
                            class="flex w-full items-center justify-between gap-3 py-3.5 text-left active:bg-slate-50"
                            @click="draftModelId = Number(model.id)"
                        >
                            <span
                                class="min-w-0 truncate text-[15px]"
                                :class="
                                    draftModelId === Number(model.id)
                                        ? 'font-bold text-slate-900'
                                        : 'font-medium text-slate-700'
                                "
                            >
                                {{ model.name }}
                            </span>
                            <span
                                class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full border-2 transition"
                                :class="
                                    draftModelId === Number(model.id)
                                        ? 'border-blue-700'
                                        : 'border-slate-300'
                                "
                            >
                                <span
                                    v-if="draftModelId === Number(model.id)"
                                    class="h-2.5 w-2.5 rounded-full bg-blue-700"
                                />
                            </span>
                        </button>
                    </div>

                    <div class="border-t border-slate-100 px-5 pt-4">
                        <button
                            type="button"
                            class="flex h-12 w-full items-center justify-center rounded-2xl bg-blue-700 text-sm font-bold text-white shadow-sm hover:bg-blue-800 active:bg-blue-800"
                            @click="applyModelFilter"
                        >
                            Terapkan Filter
                        </button>
                    </div>
                </div>
            </Transition>
        </Teleport>
    </RovingLayout>
</template>
