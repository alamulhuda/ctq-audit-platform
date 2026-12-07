<script setup>
import AreaBreakdownPanel from '@/Components/Dashboard/AreaBreakdownPanel.vue';
import CtqTypePanel from '@/Components/Dashboard/CtqTypePanel.vue';
import DailyPassRateChart from '@/Components/Dashboard/DailyPassRateChart.vue';
import DashboardFilters from '@/Components/Dashboard/DashboardFilters.vue';
import ModelImage from '@/Components/Dashboard/ModelImage.vue';
import PassRateDonut from '@/Components/Dashboard/PassRateDonut.vue';
import WeeklyDefectChart from '@/Components/Dashboard/WeeklyDefectChart.vue';
import { formatDateShort, formatPercent, queryFromFilters } from '@/Support/dashboard';
import { useDateDrilldown, useRangeDrilldown } from '@/Support/useDateDrilldown';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    filters: { type: Object, required: true },
    filterOptions: { type: Object, required: true },
    selection: { type: Object, required: true },
    model: { type: Object, default: null },
    rqc: { type: Object, default: null },
    tqc: { type: Object, required: true },
    totalPassRate: { type: Number, default: null },
    dailySeries: { type: Array, required: true },
    weeklySeries: { type: Array, required: true },
    rqcAreas: { type: Array, required: true },
    tqcAreas: { type: Array, required: true },
    focus: { type: Object, default: null },
    settings: { type: Object, required: true },
});

const widgets = computed(() => props.settings.summary_widgets ?? []);

// Klik grafik daily pass rate memfilter dashboard ke tanggal itu.
const { activeDate, filterByDate } = useDateDrilldown(props, 'dashboard');

// Klik batang mingguan memfilter dashboard ke Senin–Jumat minggu itu.
const { filterByRange } = useRangeDrilldown(props, 'dashboard');

const activeWeek = computed(
    () =>
        props.weeklySeries.find(
            (row) =>
                row.start === props.filters.date_from &&
                row.end === props.filters.date_to,
        ) ?? null,
);

// Fokus proses/defect RQC: grafik harian & mingguan memakai nilai RQC saja
// supaya tanggal/minggu yang tampil memang dari proses/defect tersebut.
const focusMode = computed(
    () => Boolean(props.filters.process_id || props.filters.defect_id),
);

// Klik batang proses pada panel RQC memfilter dashboard ke proses itu.
function toggleProcess(id) {
    router.get(
        route('dashboard'),
        queryFromFilters(props.filters, {
            process_id: props.filters.process_id === id ? null : id,
        }),
        { preserveScroll: true, preserveState: true, replace: true },
    );
}

function filterByWeek({ start, end }) {
    filterByRange(start, end);
}

function hasWidget(key) {
    return widgets.value.includes(key);
}

const visible = computed(() => ({
    total: hasWidget('master_pass_rate'),
    daily: hasWidget('daily_pass_rate'),
    weekly: hasWidget('weekly_defect_rate'),
    rqc: hasWidget('rqc_area_panel'),
    tqc: hasWidget('tqc_area_panel'),
}));

const ctqTypes = computed(() => props.filterOptions.ctq_types ?? []);
const showPhoto = computed(() => hasWidget('model_photo'));
const ctqVisible = computed(
    () => ctqTypes.value.length > 0 && hasWidget('ctq_types'),
);
const leftPanelVisible = computed(
    () => Boolean(props.model) && (showPhoto.value || ctqVisible.value),
);

const rowOneKeys = computed(() =>
    [
        leftPanelVisible.value ? 'ctq' : null,
        visible.value.total ? 'total' : null,
        visible.value.daily ? 'daily' : null,
    ].filter(Boolean),
);

function rowOneSpan(key) {
    if (!rowOneKeys.value.includes(key)) {
        return 'hidden';
    }

    if (rowOneKeys.value.length === 1) {
        return 'col-span-12';
    }

    if (rowOneKeys.value.length === 2) {
        if (key === 'daily') {
            return leftPanelVisible.value ? 'col-span-12 lg:col-span-10' : 'col-span-12 lg:col-span-9';
        }

        if (key === 'total') {
            return leftPanelVisible.value ? 'col-span-12 lg:col-span-10' : 'col-span-12 lg:col-span-9';
        }

        return 'col-span-12 lg:col-span-2';
    }

    return key === 'daily'
        ? 'col-span-12 lg:col-span-8'
        : key === 'total'
          ? 'col-span-12 lg:col-span-2'
          : 'col-span-12 lg:col-span-2';
}

const rowTwoCount = computed(
    () => [visible.value.weekly, visible.value.rqc, visible.value.tqc].filter(Boolean).length,
);

function rowTwoSpan(key) {
    if (rowTwoCount.value <= 1) {
        return 'col-span-12';
    }

    const manyRqcAreas = rqcPanels.value.length >= 3;

    if (rowTwoCount.value === 2) {
        if (key === 'tqc') {
            return 'col-span-12 lg:col-span-4';
        }
        if (visible.value.tqc) {
            return 'col-span-12 lg:col-span-8';
        }
        return key === 'rqc'
            ? 'col-span-12 lg:col-span-7'
            : 'col-span-12 lg:col-span-5';
    }

    if (key === 'tqc') {
        return 'col-span-12 lg:col-span-3';
    }
    if (key === 'rqc') {
        return manyRqcAreas ? 'col-span-12 lg:col-span-6' : 'col-span-12 lg:col-span-5';
    }

    return manyRqcAreas ? 'col-span-12 lg:col-span-3' : 'col-span-12 lg:col-span-4';
}

function href(name, overrides = {}, hash = '') {
    const url = route(name, queryFromFilters(props.filters, overrides));

    return hash ? `${url}#${hash}` : url;
}

const rqcPanels = computed(() =>
    props.rqcAreas.map((area) => ({
        id: area.id,
        name: area.name,
        items: (area.top_processes ?? [])
            .filter((process) => process.sample > 0)
            .map((process) => ({
                id: process.id,
                name: process.name,
                value: process.defect_rate,
                defect: process.defect,
                sample: process.sample,
            })),
    })),
);

const tqcPanels = computed(() =>
    props.tqcAreas.map((area) => {
        const items = (area.top_defects ?? []).map((defect) => ({
            name: defect.name,
            value: defect.rate,
            defect: defect.qty,
            sample: area.sample,
        }));

        if (area.other && area.other.qty > 0) {
            items.push({
                name: `Lainnya (${area.other.count})`,
                value: area.other.rate,
                defect: area.other.qty,
                sample: area.sample,
            });
        }

        return {
            id: area.name,
            name: area.name,
            items,
        };
    }),
);

const navButtonClass = {
    defect: 'bg-[#f2a33c] hover:bg-[#e5942b] text-white',
    ctq: 'bg-[#d94a4a] hover:bg-[#c53e3e] text-white',
    rqc: 'bg-[#2f7ed8] hover:bg-[#256bb8] text-white',
    tqc: 'bg-[#2f7ed8] hover:bg-[#256bb8] text-white',
};
</script>

<template>
    <Head :title="model ? `CTQ Audit ${model.name}` : 'Dashboard CTQ Audit'" />

    <div class="flex h-screen w-screen flex-col overflow-hidden bg-white px-2 py-1.5">
        <div class="grid flex-none grid-cols-[1fr_auto_1fr] items-center gap-2">
            <div></div>
            <div class="min-w-0 text-center">
                <h1 class="truncate text-lg font-black uppercase tracking-wide text-slate-900 sm:text-xl lg:text-3xl">
                    Dashboard CTQ Audit {{ model ? model.name : '' }}
                </h1>
                <p class="truncate text-[10px] text-slate-500">
                    {{ selection.range_label }}
                    <span v-if="selection.cell_name"> · {{ selection.cell_name }}</span>
                </p>
            </div>
            <div class="flex justify-end">
                <Link
                    :href="route('home')"
                    class="rounded-md bg-[#f2a33c] px-4 py-2 text-sm font-black uppercase tracking-wide text-white shadow transition hover:bg-[#e5942b]"
                >
                    Back
                </Link>
            </div>
        </div>

        <div class="mt-1.5 flex flex-none flex-wrap items-center justify-between gap-2">
            <div class="flex flex-wrap items-center gap-1.5">
                <DashboardFilters
                    route-name="dashboard"
                    :filters="filters"
                    :options="filterOptions"
                />
                <button
                    v-if="activeDate"
                    type="button"
                    class="rounded-md bg-[#2f7ed8] px-3 py-1.5 text-[11px] font-black uppercase tracking-wide text-white shadow-sm transition hover:bg-[#256bb8]"
                    title="Lepas filter tanggal"
                    @click="filterByDate(activeDate)"
                >
                    Tanggal: {{ formatDateShort(activeDate) }} ×
                </button>
                <button
                    v-if="!activeDate && activeWeek"
                    type="button"
                    class="rounded-md bg-[#2f7ed8] px-3 py-1.5 text-[11px] font-black uppercase tracking-wide text-white shadow-sm transition hover:bg-[#256bb8]"
                    title="Lepas filter minggu"
                    @click="filterByWeek(activeWeek)"
                >
                    {{ activeWeek.label }} {{ activeWeek.month ?? activeWeek.year }} ×
                </button>
                <button
                    v-if="focus?.process"
                    type="button"
                    class="rounded-md bg-[#b91c1c] px-3 py-1.5 text-[11px] font-black uppercase tracking-wide text-white shadow-sm transition hover:bg-[#991b1b]"
                    title="Lepas filter proses"
                    @click="toggleProcess(focus.process.id)"
                >
                    Proses: {{ focus.process.name }} ×
                </button>
            </div>

            <nav class="flex flex-wrap gap-1.5">
                <Link
                    :href="href('dashboard.defect-ctq')"
                    class="rounded-md px-3 py-2 text-sm font-black uppercase tracking-wide shadow-sm transition"
                    :class="navButtonClass.defect"
                >
                    Defect CTQ
                </Link>
                <Link
                    :href="href('dashboard.rqc')"
                    class="rounded-md px-3 py-2 text-sm font-black uppercase tracking-wide shadow-sm transition"
                    :class="navButtonClass.rqc"
                >
                    RQC Inline
                </Link>
                <Link
                    :href="href('dashboard.tqc')"
                    class="rounded-md px-3 py-2 text-sm font-black uppercase tracking-wide shadow-sm transition"
                    :class="navButtonClass.tqc"
                >
                    TQC EOL
                </Link>
            </nav>
        </div>

        <div
            v-if="!model"
            class="mt-2 flex flex-1 items-center justify-center"
        >
            <div class="rounded-xl bg-white p-8 text-center shadow-sm">
                <p class="text-lg font-bold text-slate-800">Belum ada model dengan setup CTQ.</p>
                <p class="mt-1 text-sm text-slate-500">
                    Pilih model lain atau lengkapi setup di panel admin.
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
            v-else-if="rowOneKeys.length + rowTwoCount === 0"
            class="mt-2 flex flex-1 items-center justify-center rounded-xl bg-white text-sm text-slate-500 shadow-sm"
        >
            Semua widget dashboard disembunyikan.
        </div>

        <div
            v-else
            class="mt-1.5 grid min-h-0 flex-1 grid-cols-12 grid-rows-[minmax(0,0.42fr)_minmax(0,0.58fr)] gap-2"
        >
            <div
                v-if="leftPanelVisible"
                :class="rowOneSpan('ctq')"
                class="flex h-full min-h-0 flex-col gap-1"
            >
                <div
                    v-if="showPhoto"
                    :class="
                        ctqVisible
                            ? 'flex min-h-0 flex-[1.25] items-center justify-center'
                            : 'flex min-h-0 flex-1 items-center justify-center'
                    "
                >
                    <ModelImage
                        :image-url="model.image_url"
                        :name="model.name"
                        image-class="h-full w-full object-contain"
                    />
                </div>
                <div v-if="ctqVisible" class="min-h-0 flex-1">
                    <CtqTypePanel :types="ctqTypes" :filters="filters" />
                </div>
            </div>

            <section
                :class="rowOneSpan('total')"
                class="flex h-full min-h-0 flex-col overflow-hidden rounded-lg border border-slate-300 bg-white p-1 shadow-sm"
            >
                <div class="flex flex-none justify-end">
                    <span class="rounded-full bg-slate-100 px-1.5 py-0.5 text-[9px] font-bold text-slate-600">
                        Master 50:50
                    </span>
                </div>
                <p class="mt-0.5 flex-none text-center text-sm font-black uppercase tracking-wide text-slate-800 sm:text-base">
                    Total Pass Rate
                </p>
                <PassRateDonut
                    :value="totalPassRate"
                    diameter="clamp(110px, 21vh, 230px)"
                />
                <div class="mt-0.5 grid flex-none grid-cols-2 gap-1 text-center">
                    <div class="rounded-md bg-slate-50 px-1.5 py-1">
                        <p class="text-[9px] font-semibold uppercase text-slate-500">RQC</p>
                        <p class="text-xs font-black text-orange-600">
                            {{ formatPercent(rqc?.pass_rate, 2) }}
                        </p>
                    </div>
                    <div class="rounded-md bg-slate-50 px-1.5 py-1">
                        <p class="text-[9px] font-semibold uppercase text-slate-500">TQC</p>
                        <p class="text-xs font-black text-red-700">
                            {{ formatPercent(tqc?.pass_rate, 2) }}
                        </p>
                    </div>
                </div>
            </section>

            <section
                :class="rowOneSpan('daily')"
                class="flex h-full min-h-0 flex-col overflow-hidden rounded-lg border border-slate-300 bg-white p-2 shadow-sm"
            >
                <h2 class="flex-none text-center text-sm font-black uppercase tracking-wide text-slate-800 sm:text-base">
                    Daily Pass Rate CTQ
                </h2>
                <div class="min-h-0 flex-1">
                    <DailyPassRateChart
                        :series="dailySeries"
                        :threshold="settings.daily_threshold"
                        :selected-date="activeDate"
                        :focus-mode="focusMode"
                        :point-width="settings.chart_point_width"
                        @select-date="filterByDate"
                    />
                </div>
            </section>

            <section
                id="defect"
                v-if="visible.weekly"
                :class="rowTwoSpan('weekly')"
                class="flex h-full min-h-0 flex-col overflow-hidden rounded-lg border border-slate-300 bg-white p-2 shadow-sm"
            >
                <div class="flex flex-none flex-wrap items-center justify-between gap-1">
                    <h2 class="text-sm font-black uppercase tracking-wide text-slate-800 sm:text-base">
                        Defect Rate by Weekly
                    </h2>
                    <span class="rounded-md bg-[#f2a33c] px-1.5 py-0.5 text-[12px] font-black uppercase tracking-wide text-white">
                        CAP Defect Trend
                    </span>
                </div>
                <div class="min-h-0 flex-1">
                    <WeeklyDefectChart
                        :series="weeklySeries"
                        :threshold="settings.weekly_threshold"
                        :active-range="{ start: filters.date_from, end: filters.date_to }"
                        :focus-mode="focusMode"
                        :point-width="settings.chart_point_width"
                        @select-period="filterByWeek"
                    />
                </div>
            </section>

            <div
                v-if="visible.rqc"
                :class="rowTwoSpan('rqc')"
                class="h-full min-h-0"
            >
                <AreaBreakdownPanel
                    title="RQC"
                    tone="rqc"
                    :areas="rqcPanels"
                    :active-id="filters.process_id"
                    @select-item="toggleProcess"
                />
            </div>

            <div
                v-if="visible.tqc"
                :class="rowTwoSpan('tqc')"
                class="h-full min-h-0"
            >
                <AreaBreakdownPanel title="TQC" tone="tqc" :areas="tqcPanels" />
            </div>
        </div>
    </div>
</template>
