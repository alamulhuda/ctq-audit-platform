<script setup>
import DashboardFilters from '@/Components/Dashboard/DashboardFilters.vue';
import HorizontalBars from '@/Components/Dashboard/HorizontalBars.vue';
import ModelImage from '@/Components/Dashboard/ModelImage.vue';
import PassRateDonut from '@/Components/Dashboard/PassRateDonut.vue';
import PassRateLineChart from '@/Components/Dashboard/PassRateLineChart.vue';
import ProcessDefectChart from '@/Components/Dashboard/ProcessDefectChart.vue';
import QtyCheckingChart from '@/Components/Dashboard/QtyCheckingChart.vue';
import { formatDateShort, formatNumber, formatPercent, queryFromFilters } from '@/Support/dashboard';
import { useDateDrilldown } from '@/Support/useDateDrilldown';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    filters: { type: Object, required: true },
    filterOptions: { type: Object, required: true },
    selection: { type: Object, required: true },
    model: { type: Object, default: null },
    areas: { type: Array, required: true },
    selectedAreaId: { type: Number, default: null },
    selectedArea: { type: Object, default: null },
    processFocus: { type: Object, default: null },
    consistency: { type: Object, default: null },
    dailySeries: { type: Array, required: true },
    processRates: { type: Array, required: true },
    defectRates: { type: Array, required: true },
    qtyChecking: { type: Array, required: true },
    chartRange: { type: Object, default: null },
    settings: { type: Object, required: true },
});

const widgets = computed(() => props.settings.rqc_widgets ?? []);

// Klik grafik daily pass rate memfilter RQC Inline ke tanggal itu.
const { activeDate, filterByDate } = useDateDrilldown(props, 'dashboard.rqc');

// Defect yang difokuskan dari klik batang Detail Defect.
const defectFocus = computed(() => {
    if (!props.filters.defect_id) {
        return null;
    }

    return (
        (props.filterOptions.defects ?? []).find(
            (defect) => defect.id === props.filters.defect_id,
        ) ?? null
    );
});

function hasWidget(key) {
    return widgets.value.includes(key);
}

const immediateActionHref = computed(() =>
    route(
        'dashboard.rqc.immediate-action',
        queryFromFilters(props.filters, {
            area_id: props.selectedAreaId,
            process_id: props.processFocus?.id ?? null,
        }),
    ),
);

function clearProcess() {
    router.get(
        route('dashboard.rqc'),
        queryFromFilters(props.filters, { process_id: null }),
        { preserveScroll: true, preserveState: true, replace: true },
    );
}

// Klik batang proses memfilter RQC Inline ke proses itu; klik lagi melepasnya.
// Filter tanggal, defect, area, dan checking time yang aktif tetap dibawa.
function toggleProcess(id) {
    router.get(
        route('dashboard.rqc'),
        queryFromFilters(props.filters, {
            area_id: props.selectedAreaId,
            process_id: props.filters.process_id === id ? null : id,
        }),
        { preserveScroll: true, preserveState: true, replace: true },
    );
}

function selectArea(area) {
    router.get(
        route('dashboard.rqc'),
        queryFromFilters(props.filters, { area_id: area.id, process_id: null, defect_id: null }),
        { preserveScroll: true, preserveState: true, replace: true },
    );
}

const detailItems = computed(() =>
    props.defectRates.map((defect) => ({
        id: defect.id,
        name: defect.name,
        value: defect.qty,
        rate: defect.rate,
    })),
);

// Klik batang defect memfilter dashboard ke defect itu; klik lagi melepasnya.
function toggleDefect(id) {
    router.get(
        route('dashboard.rqc'),
        queryFromFilters(props.filters, {
            defect_id: props.filters.defect_id === id ? null : id,
        }),
        { preserveScroll: true, preserveState: true, replace: true },
    );
}

const areaLabel = computed(() => props.selectedArea?.name ?? 'Area');

const consistencySpan = computed(() =>
    hasWidget('consistency') ? 'col-span-12 lg:col-span-3' : 'hidden',
);
const passRateSpan = computed(() =>
    hasWidget('consistency') ? 'col-span-12 lg:col-span-9' : 'col-span-12',
);

const lowerCount = computed(
    () =>
        [
            hasWidget('process_chart'),
            hasWidget('detail_defect'),
            hasWidget('qty_checking'),
        ].filter(Boolean).length,
);

const gridRows = computed(() =>
    lowerCount.value === 0
        ? 'grid-rows-[minmax(0,0.46fr)_auto]'
        : 'grid-rows-[minmax(0,0.42fr)_auto_minmax(0,0.54fr)]',
);

function lowerSpan(key) {
    if (lowerCount.value <= 1) {
        return 'col-span-12';
    }

    if (lowerCount.value === 2) {
        return 'col-span-12 lg:col-span-6';
    }

    return key === 'process'
        ? 'col-span-12 lg:col-span-5'
        : key === 'detail'
          ? 'col-span-12 lg:col-span-4'
          : 'col-span-12 lg:col-span-3';
}
</script>

<template>
    <Head :title="`RQC Inline ${areaLabel}`" />

    <div class="flex h-screen w-screen flex-col overflow-hidden bg-white px-2 py-1.5">
        <div class="flex flex-none flex-wrap items-center justify-between gap-2">
            <div class="flex min-w-0 flex-wrap items-center gap-1.5">
                <span class="rounded-md bg-[#f2a33c] px-3 py-1.5 text-sm font-black uppercase tracking-wide text-white shadow-sm">
                    RQC Inline
                </span>
                <span class="rounded-md bg-[#2f7ed8] px-3 py-1.5 text-sm font-black uppercase tracking-wide text-white shadow-sm">
                    {{ selection.cell_name ?? 'Semua cell' }}
                </span>
            </div>

            <div class="flex flex-wrap items-center gap-1.5">
                <DashboardFilters
                    route-name="dashboard.rqc"
                    :filters="filters"
                    :options="filterOptions"
                    :show-checking-time="true"
                    :show-cell="true"
                />
                <span
                    v-if="chartRange?.clamped"
                    class="rounded-md bg-slate-100 px-2 py-1 text-[10px] font-black uppercase tracking-wide text-slate-600"
                    :title="`Grafik hanya memakai ${chartRange.label}`"
                >
                    Grafik: maks {{ chartRange.max_days }} hari
                </span>
                <button
                    v-if="activeDate"
                    type="button"
                    class="rounded-md bg-[#2f7ed8] px-3 py-1.5 text-[11px] font-black uppercase tracking-wide text-white shadow-sm transition hover:bg-[#256bb8]"
                    title="Lepas filter tanggal"
                    @click="filterByDate(activeDate)"
                >
                    Tanggal: {{ formatDateShort(activeDate) }} ×
                </button>
                <Link
                    :href="route('dashboard', queryFromFilters(filters))"
                    class="rounded-md bg-[#f2a33c] px-4 py-1.5 text-sm font-black uppercase tracking-wide text-white shadow transition hover:bg-[#e5942b]"
                >
                    Back
                </Link>
                <Link
                    :href="route('home')"
                    class="rounded-md bg-[#2f7ed8] px-4 py-1.5 text-sm font-black uppercase tracking-wide text-white shadow transition hover:bg-[#256bb8]"
                >
                    Home
                </Link>
            </div>
        </div>

        <div class="mt-1.5 flex flex-none flex-wrap gap-1.5">
            <button
                v-for="area in areas"
                :key="area.id"
                type="button"
                class="rounded-md px-4 py-1.5 text-xs font-black uppercase tracking-wide shadow-sm transition"
                :class="
                    area.id === selectedAreaId
                        ? 'bg-[#2f7ed8] text-white'
                        : 'bg-slate-300 text-slate-700 hover:bg-slate-400'
                "
                @click="selectArea(area)"
            >
                {{ area.name }}
            </button>

            <button
                v-if="processFocus"
                type="button"
                class="inline-flex items-center gap-1.5 rounded-md bg-[#f2a33c] px-3 py-1.5 text-xs font-black uppercase tracking-wide text-white shadow-sm transition hover:bg-[#e5942b]"
                @click="clearProcess"
            >
                Proses: {{ processFocus.name }}
                <svg
                    class="h-3.5 w-3.5"
                    viewBox="0 0 20 20"
                    fill="currentColor"
                    aria-hidden="true"
                >
                    <path
                        fill-rule="evenodd"
                        d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z"
                        clip-rule="evenodd"
                    />
                </svg>
            </button>

            <button
                v-if="defectFocus"
                type="button"
                class="inline-flex items-center gap-1.5 rounded-md bg-[#b91c1c] px-3 py-1.5 text-xs font-black uppercase tracking-wide text-white shadow-sm transition hover:bg-[#991b1b]"
                title="Lepas filter defect"
                @click="toggleDefect(defectFocus.id)"
            >
                Defect: {{ defectFocus.name }} ×
            </button>
        </div>

        <div
            v-if="!model || areas.length === 0"
            class="mt-2 flex flex-1 items-center justify-center"
        >
            <div class="rounded-xl bg-white p-8 text-center shadow-sm">
                <p class="text-lg font-bold text-slate-800">Belum ada area dengan setup CTQ.</p>
                <p class="mt-1 text-sm text-slate-500">
                    Model ini belum punya proses aktif. Lengkapi setup di panel admin.
                </p>
                <Link
                    :href="route('home')"
                    class="mt-3 inline-flex rounded-md bg-brand-600 px-4 py-2 text-sm font-bold text-white"
                >
                    Kembali ke daftar model
                </Link>
            </div>
        </div>

        <div
            v-else
            class="mt-1.5 grid min-h-0 flex-1 grid-cols-12 gap-2"
            :class="gridRows"
        >
            <section
                :class="consistencySpan"
                class="flex h-full min-h-0 flex-col overflow-hidden rounded-lg border border-slate-300 bg-white p-1 shadow-sm"
            >
                <h2 class="flex-none text-center text-xs font-black uppercase tracking-wide text-slate-800 sm:text-sm">
                    Consistency Audit
                </h2>
                <PassRateDonut
                    :value="consistency?.pass_rate ?? null"
                    diameter="clamp(110px, 20vh, 210px)"
                />
                <p class="flex-none text-center text-[10px] text-slate-500">
                    {{ formatNumber(consistency?.defect ?? 0) }} defect /
                    {{ formatNumber(consistency?.sample ?? 0) }} sampel
                </p>
            </section>

            <section
                :class="passRateSpan"
                class="flex h-full min-h-0 flex-col overflow-hidden rounded-lg border border-slate-300 bg-white p-2 shadow-sm"
            >
                <div class="flex flex-none items-center gap-2 text-[10px] font-semibold text-slate-600">
                    <span class="h-0.5 w-5 bg-[#2563eb]" /> PASS RATE
                </div>
                <div class="min-h-0 flex-1">
                    <PassRateLineChart
                        :series="dailySeries"
                        :selected-date="activeDate"
                        @select-date="filterByDate"
                    />
                </div>
            </section>

            <section class="col-span-12 flex flex-none items-center rounded-lg border border-slate-300 bg-[#e8ebef] px-3 py-1.5 shadow-sm">
                <div class="flex w-full flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap items-baseline gap-3">
                        <p class="text-base font-black uppercase tracking-wide text-[#5aa35a] sm:text-lg">
                            {{ areaLabel }} Defect Rate
                        </p>
                        <p class="text-2xl font-black tracking-tight text-[#f2a33c] sm:text-3xl">
                            {{ formatPercent(consistency?.defect_rate, 2) }}
                        </p>
                        <p class="text-xs font-semibold text-slate-500">
                            {{ formatNumber(consistency?.defect ?? 0) }} defect /
                            {{ formatNumber(consistency?.sample ?? 0) }} sampel
                        </p>
                    </div>

                    <Link
                        v-if="hasWidget('immediate_action')"
                        :href="immediateActionHref"
                        class="rounded-md bg-[#22c55e] px-4 py-1.5 text-xs font-black uppercase tracking-wide text-white shadow transition hover:bg-[#16a34a]"
                    >
                        Immediate Action
                    </Link>
                </div>
            </section>

            <section
                v-if="hasWidget('process_chart')"
                :class="lowerSpan('process')"
                class="flex h-full min-h-0 flex-col overflow-hidden rounded-lg border border-slate-300 bg-white p-2 shadow-sm"
            >
                <div class="flex flex-none items-center justify-center gap-2">
                    <h2 class="text-center text-xs font-black uppercase tracking-wide text-slate-800 sm:text-sm">
                        Percentage Defect {{ areaLabel }}
                    </h2>
                    <span class="text-[10px] font-medium normal-case text-slate-400">
                        Klik batang untuk filter proses
                    </span>
                </div>
                <div class="min-h-0 flex-1">
                    <ProcessDefectChart
                        :items="processRates"
                        :focus-id="processFocus?.id ?? null"
                        :daily-limit="settings.daily_threshold"
                        :weekly-limit="settings.weekly_threshold"
                        fill
                        @select-item="toggleProcess"
                    />
                </div>
            </section>

            <section
                v-if="hasWidget('detail_defect')"
                :class="lowerSpan('detail')"
                class="flex h-full min-h-0 flex-col overflow-hidden rounded-lg border border-slate-300 bg-white p-2 shadow-sm"
            >
                <h2 class="flex-none text-center text-xs font-black uppercase tracking-wide text-slate-800 sm:text-sm">
                    Detail Defect
                </h2>
                <div class="min-h-0 flex-1">
                    <HorizontalBars
                        v-if="detailItems.length > 0"
                        :items="detailItems"
                        color="#b91c1c"
                        mode="count"
                        :active-id="filters.defect_id"
                        fill
                        @select-item="toggleDefect"
                    />
                    <div
                        v-else
                        class="flex h-full items-center justify-center text-xs text-slate-400"
                    >
                        Belum ada defect.
                    </div>
                </div>
            </section>

            <section
                v-if="hasWidget('qty_checking')"
                :class="lowerSpan('qty')"
                class="flex h-full min-h-0 flex-col overflow-hidden rounded-lg border border-slate-300 bg-white p-2 shadow-sm"
            >
                <div class="min-h-0 flex-1">
                    <QtyCheckingChart :items="qtyChecking" />
                </div>
            </section>
        </div>
    </div>
</template>
