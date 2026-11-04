<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import AreaRateBars from '@/Components/Dashboard/AreaRateBars.vue';
import ChartCard from '@/Components/Dashboard/ChartCard.vue';
import DashboardNav from '@/Components/Dashboard/DashboardNav.vue';
import DefectBars from '@/Components/Dashboard/DefectBars.vue';
import FilterBar from '@/Components/Dashboard/FilterBar.vue';
import GaugeCard from '@/Components/Dashboard/GaugeCard.vue';
import LineTrendChart from '@/Components/Dashboard/LineTrendChart.vue';
import {
    formatNumber,
    formatPercent,
    periodLabel,
    queryFromFilters,
} from '@/Support/dashboard';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    filters: { type: Object, required: true },
    filterOptions: { type: Object, required: true },
    summary: { type: Object, required: true },
    series: { type: Array, required: true },
    areas: { type: Array, required: true },
    topDefects: { type: Array, required: true },
    settings: { type: Object, required: true },
    tqc: { type: Object, required: true },
    focus: { type: Object, required: true },
});

const periodText = computed(
    () =>
        `${periodLabel(props.filters.resolved_period)} · ${props.filters.date_from} s/d ${props.filters.date_to}`,
);

const stats = computed(() => [
    { label: 'Sesi RQC', value: formatNumber(props.summary.sessions) },
    {
        label: 'Sampel',
        value: formatNumber(props.summary.sample),
        hint: `${props.summary.sample_size} per sesi`,
    },
    { label: 'Defect', value: formatNumber(props.summary.defect) },
    { label: 'Area terisi', value: formatNumber(props.summary.areas) },
]);

const widgets = computed(() => props.settings.summary_widgets ?? []);

function hasWidget(key) {
    return widgets.value.includes(key);
}

function orderOf(key) {
    const index = widgets.value.indexOf(key);

    return index === -1 ? 99 : index;
}

function spanClass(key) {
    if (key !== 'area_chart' && key !== 'top_defects') {
        return 'lg:col-span-2';
    }

    return hasWidget('area_chart') && hasWidget('top_defects')
        ? 'lg:col-span-1'
        : 'lg:col-span-2';
}

function navigate(overrides) {
    router.get(
        route('dashboard'),
        queryFromFilters(props.filters, overrides),
        { preserveScroll: true, preserveState: true, replace: true },
    );
}

function selectArea(area) {
    navigate({
        area_id: props.filters.area_id === area.id ? null : area.id,
    });
}

function selectDefect(defect) {
    navigate({
        defect_id: props.filters.defect_id === defect.id ? null : defect.id,
    });
}
</script>

<template>
    <Head title="Dashboard RQC" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-xl font-semibold leading-tight text-gray-800">
                        Dashboard CTQ Audit
                    </h2>
                    <p class="mt-1 text-sm text-gray-500">{{ periodText }}</p>
                </div>
                <DashboardNav />
            </div>
        </template>

        <div class="py-6">
            <div class="mx-auto max-w-7xl space-y-4 px-4 sm:px-6 lg:px-8">
                <FilterBar
                    route-name="dashboard"
                    :filters="filters"
                    :options="filterOptions"
                    :focus="focus"
                />

                <div
                    v-if="widgets.length === 0"
                    class="rounded-2xl bg-white p-8 text-center text-sm text-gray-500 shadow-sm"
                >
                    Semua widget Ringkasan disembunyikan. Atur di
                    <span class="font-medium text-gray-700"
                        >Admin → Pengaturan Dashboard</span
                    >.
                </div>

                <div v-else class="grid gap-4 lg:grid-cols-2">
                    <div
                        v-if="hasWidget('gauges')"
                        :class="spanClass('gauges')"
                        :style="{ order: orderOf('gauges') }"
                    >
                        <div class="grid gap-4 md:grid-cols-3">
                            <GaugeCard
                                title="Pass rate RQC"
                                subtitle="Defect dijumlahkan dulu, baru dibagi sampel."
                                :value="summary.pass_rate"
                                :threshold="summary.threshold"
                            />
                            <GaugeCard
                                title="Pass rate master"
                                subtitle="Butuh RQC dan TQC. TQC tersedia setelah F4."
                                :value="null"
                                :tone="'master'"
                            />
                            <GaugeCard
                                title="Pass rate TQC"
                                subtitle="Impor TQC belum tersedia."
                                :value="null"
                                :tone="'tqc'"
                            />
                        </div>
                    </div>

                    <div
                        v-if="hasWidget('stats')"
                        :class="spanClass('stats')"
                        :style="{ order: orderOf('stats') }"
                    >
                        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                            <div
                                v-for="stat in stats"
                                :key="stat.label"
                                class="rounded-2xl bg-white p-4 shadow-sm"
                            >
                                <p class="text-xs font-medium text-gray-500">
                                    {{ stat.label }}
                                </p>
                                <p
                                    class="mt-1 text-2xl font-semibold text-gray-900"
                                >
                                    {{ stat.value }}
                                </p>
                                <p
                                    v-if="stat.hint"
                                    class="text-xs text-gray-400"
                                >
                                    {{ stat.hint }}
                                </p>
                            </div>
                        </div>
                    </div>

                    <div
                        v-if="hasWidget('trend')"
                        :class="spanClass('trend')"
                        :style="{ order: orderOf('trend') }"
                    >
                        <ChartCard
                            title="Tren defect rate RQC"
                            :subtitle="`${periodText} · garis merah = batas ${formatPercent(summary.threshold, 0)}`"
                        >
                            <template #actions>
                                <Link
                                    :href="
                                        route(
                                            'dashboard.rqc',
                                            queryFromFilters(filters),
                                        )
                                    "
                                    class="text-xs font-medium text-brand-700 hover:text-brand-900"
                                >
                                    Detail RQC →
                                </Link>
                            </template>
                            <LineTrendChart
                                :series="series"
                                :threshold="summary.threshold"
                            />
                        </ChartCard>
                    </div>

                    <div
                        v-if="hasWidget('area_chart')"
                        :class="spanClass('area_chart')"
                        :style="{ order: orderOf('area_chart') }"
                    >
                        <ChartCard
                            title="Defect rate per area"
                            subtitle="Klik batang untuk memfilter area."
                            :empty="areas.length === 0"
                        >
                            <AreaRateBars
                                :items="areas"
                                :threshold="summary.threshold"
                                @select="selectArea"
                            />
                        </ChartCard>
                    </div>

                    <div
                        v-if="hasWidget('top_defects')"
                        :class="spanClass('top_defects')"
                        :style="{ order: orderOf('top_defects') }"
                    >
                        <ChartCard
                            title="Top defect"
                            subtitle="Klik batang untuk memfokuskan defect."
                            :empty="topDefects.length === 0"
                            empty-text="Belum ada defect pada rentang ini."
                        >
                            <DefectBars
                                :items="topDefects"
                                @select="selectDefect"
                            />
                        </ChartCard>
                    </div>

                    <div
                        v-if="hasWidget('tqc_notice')"
                        :class="spanClass('tqc_notice')"
                        :style="{ order: orderOf('tqc_notice') }"
                        class="rounded-2xl border border-dashed border-gray-300 bg-gray-50 p-4 text-sm text-gray-600"
                    >
                        <p class="font-medium text-gray-800">
                            Angka TQC dan gabungan belum aktif.
                        </p>
                        <p class="mt-1">
                            F3 baru menghitung sisi RQC. Setelah impor TQC
                            (F4), gauge TQC dan pass rate master 50:50 akan
                            diisi di sini.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
