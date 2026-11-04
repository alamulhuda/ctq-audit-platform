<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import AreaRateBars from '@/Components/Dashboard/AreaRateBars.vue';
import ChartCard from '@/Components/Dashboard/ChartCard.vue';
import DashboardNav from '@/Components/Dashboard/DashboardNav.vue';
import DefectBars from '@/Components/Dashboard/DefectBars.vue';
import FilterBar from '@/Components/Dashboard/FilterBar.vue';
import {
    checkingTimeLabel,
    formatNumber,
    formatPercent,
    periodLabel,
    queryFromFilters,
} from '@/Support/dashboard';
import { Head, router } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    filters: { type: Object, required: true },
    filterOptions: { type: Object, required: true },
    summary: { type: Object, required: true },
    model: { type: Object, default: null },
    processAreas: { type: Array, required: true },
    topDefects: { type: Array, required: true },
    findings: { type: Array, required: true },
    settings: { type: Object, required: true },
    focus: { type: Object, required: true },
});

const periodText = computed(
    () =>
        `${periodLabel(props.filters.resolved_period)} · ${props.filters.date_from} s/d ${props.filters.date_to}`,
);

const stats = computed(() => [
    {
        label: 'Pass rate',
        value: formatPercent(props.summary.pass_rate),
        hint: `Batas defect ${formatPercent(props.summary.threshold, 0)}`,
    },
    {
        label: 'Defect / sampel',
        value: `${formatNumber(props.summary.defect)} / ${formatNumber(props.summary.sample)}`,
    },
    { label: 'Sesi', value: formatNumber(props.summary.sessions) },
    {
        label: 'Area terisi',
        value: formatNumber(props.summary.areas),
    },
]);

const widgets = computed(() => props.settings.rqc_widgets ?? []);

function hasWidget(key) {
    return widgets.value.includes(key);
}

function orderOf(key) {
    const index = widgets.value.indexOf(key);

    return index === -1 ? 99 : index;
}

function spanClass(key) {
    if (key !== 'top_defects' && key !== 'area_chart') {
        return 'lg:col-span-2';
    }

    return hasWidget('top_defects') && hasWidget('area_chart')
        ? 'lg:col-span-1'
        : 'lg:col-span-2';
}

function navigate(overrides) {
    router.get(
        route('dashboard.rqc'),
        queryFromFilters(props.filters, overrides),
        { preserveScroll: true, preserveState: true, replace: true },
    );
}

function selectArea(area) {
    navigate({
        area_id: props.filters.area_id === area.id ? null : area.id,
    });
}

function selectProcess(process) {
    navigate({
        process_id:
            Number(props.filters.process_id) === process.id
                ? null
                : process.id,
    });
}

function selectDefect(defect) {
    navigate({
        defect_id:
            Number(props.filters.defect_id) === defect.id ? null : defect.id,
    });
}

function isProcessSelected(process) {
    return Number(props.filters.process_id) === process.id;
}

function overThreshold(rate) {
    return rate !== null && rate !== undefined && rate > props.summary.threshold;
}
</script>

<template>
    <Head title="Dashboard RQC" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-xl font-semibold leading-tight text-gray-800">
                        RQC per area dan proses
                    </h2>
                    <p class="mt-1 text-sm text-gray-500">
                        {{ model ? model.name : 'Belum ada model' }} ·
                        {{ periodText }}
                    </p>
                </div>
                <DashboardNav />
            </div>
        </template>

        <div class="py-6">
            <div class="mx-auto max-w-7xl space-y-4 px-4 sm:px-6 lg:px-8">
                <FilterBar
                    route-name="dashboard.rqc"
                    :filters="filters"
                    :options="filterOptions"
                    :focus="focus"
                />

                <div
                    v-if="widgets.length === 0"
                    class="rounded-2xl bg-white p-8 text-center text-sm text-gray-500 shadow-sm"
                >
                    Semua widget RQC disembunyikan. Atur di
                    <span class="font-medium text-gray-700"
                        >Admin → Pengaturan Dashboard</span
                    >.
                </div>

                <div v-else class="grid gap-4 lg:grid-cols-2">
                    <div
                        v-if="hasWidget('summary_stats')"
                        :class="spanClass('summary_stats')"
                        :style="{ order: orderOf('summary_stats') }"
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
                        v-if="hasWidget('area_panels')"
                        :class="spanClass('area_panels')"
                        :style="{ order: orderOf('area_panels') }"
                    >
                        <div
                            v-if="!model"
                            class="rounded-2xl bg-white p-8 text-center shadow-sm"
                        >
                            <p class="font-medium text-gray-800">
                                Belum ada model dengan setup CTQ aktif.
                            </p>
                            <p class="mt-1 text-sm text-gray-500">
                                Lengkapi Setup CTQ di panel admin, lalu muat
                                ulang halaman ini.
                            </p>
                        </div>

                        <div
                            v-else-if="processAreas.length === 0"
                            class="rounded-2xl bg-white p-8 text-center shadow-sm"
                        >
                            <p class="font-medium text-gray-800">
                                Model ini belum punya proses aktif.
                            </p>
                        </div>

                        <div v-else class="space-y-4">
                            <section
                                v-for="area in processAreas"
                                :key="area.id"
                                class="rounded-2xl bg-white shadow-sm"
                            >
                                <div
                                    class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 p-4"
                                >
                                    <button
                                        type="button"
                                        class="text-left"
                                        @click="selectArea(area)"
                                    >
                                        <h3
                                            class="text-sm font-semibold text-gray-900 hover:text-brand-700"
                                        >
                                            {{ area.name }}
                                        </h3>
                                        <p class="mt-0.5 text-xs text-gray-500">
                                            {{ area.sessions }} sesi ·
                                            {{ area.defect }} defect /
                                            {{ area.sample }} sampel
                                        </p>
                                    </button>
                                    <span
                                        class="rounded-full px-2.5 py-1 text-xs font-semibold"
                                        :class="
                                            overThreshold(area.defect_rate)
                                                ? 'bg-red-50 text-red-700'
                                                : area.defect_rate === null
                                                  ? 'bg-gray-100 text-gray-500'
                                                  : 'bg-green-50 text-green-700'
                                        "
                                    >
                                        {{ formatPercent(area.defect_rate) }}
                                        defect rate
                                    </span>
                                </div>

                                <div class="divide-y divide-gray-100">
                                    <button
                                        v-for="process in area.processes"
                                        :key="process.id"
                                        type="button"
                                        class="flex w-full flex-wrap items-center gap-3 px-4 py-3 text-left transition hover:bg-gray-50"
                                        :class="
                                            isProcessSelected(process)
                                                ? 'bg-brand-50'
                                                : ''
                                        "
                                        @click="selectProcess(process)"
                                    >
                                        <div class="min-w-0 flex-1">
                                            <p
                                                class="truncate text-sm font-medium text-gray-900"
                                            >
                                                {{ process.name }}
                                            </p>
                                            <p
                                                class="mt-0.5 text-xs text-gray-500"
                                            >
                                                {{
                                                    process.ctq_type ??
                                                    'Tanpa tipe CTQ'
                                                }}
                                                · {{ process.sessions }} sesi ·
                                                {{ process.defect }} /
                                                {{ process.qty_check }} sampel
                                            </p>
                                        </div>
                                        <span
                                            class="shrink-0 text-sm font-semibold"
                                            :class="
                                                overThreshold(
                                                    process.defect_rate,
                                                )
                                                    ? 'text-red-700'
                                                    : 'text-gray-800'
                                            "
                                        >
                                            {{
                                                formatPercent(
                                                    process.defect_rate,
                                                )
                                            }}
                                        </span>
                                    </button>
                                </div>
                            </section>
                        </div>
                    </div>

                    <div
                        v-if="hasWidget('top_defects')"
                        :class="spanClass('top_defects')"
                        :style="{ order: orderOf('top_defects') }"
                    >
                        <ChartCard
                            title="Top defect"
                            subtitle="Klik batang untuk memfokuskan defect pada temuan."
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
                        v-if="hasWidget('area_chart')"
                        :class="spanClass('area_chart')"
                        :style="{ order: orderOf('area_chart') }"
                    >
                        <ChartCard
                            title="Defect rate per area"
                            subtitle="Klik batang untuk memfilter area."
                            :empty="processAreas.length === 0"
                        >
                            <AreaRateBars
                                :items="processAreas"
                                :threshold="summary.threshold"
                                @select="selectArea"
                            />
                        </ChartCard>
                    </div>

                    <div
                        v-if="hasWidget('findings')"
                        :class="spanClass('findings')"
                        :style="{ order: orderOf('findings') }"
                    >
                        <section class="rounded-2xl bg-white shadow-sm">
                            <div class="border-b border-gray-100 p-4">
                                <h3 class="text-sm font-semibold text-gray-900">
                                    Temuan terbaru
                                </h3>
                                <p class="mt-0.5 text-xs text-gray-500">
                                    Root cause, action plan, dan durasi stop
                                    line dari sesi dengan defect.
                                </p>
                            </div>

                            <div
                                v-if="findings.length === 0"
                                class="p-8 text-center text-sm text-gray-400"
                            >
                                Belum ada temuan defect pada rentang ini.
                            </div>

                            <ul v-else class="divide-y divide-gray-100">
                                <li
                                    v-for="finding in findings"
                                    :key="finding.id"
                                    class="p-4"
                                >
                                    <div
                                        class="flex flex-wrap items-start justify-between gap-2"
                                    >
                                        <div class="min-w-0">
                                            <p
                                                class="text-sm font-semibold text-gray-900"
                                            >
                                                {{ finding.process }}
                                            </p>
                                            <p
                                                class="mt-0.5 text-xs text-gray-500"
                                            >
                                                {{ finding.inspected_date }} ·
                                                {{
                                                    checkingTimeLabel(
                                                        finding.checking_time,
                                                    )
                                                }}
                                                · {{ finding.cell }} ·
                                                {{ finding.area }}
                                                <span v-if="finding.po_number">
                                                    · PO {{ finding.po_number }}
                                                </span>
                                            </p>
                                        </div>
                                        <span
                                            class="shrink-0 rounded-full bg-red-50 px-2.5 py-1 text-xs font-semibold text-red-700"
                                        >
                                            {{ finding.qty_defect }} /
                                            {{ finding.qty_check }} defect
                                        </span>
                                    </div>

                                    <div class="mt-2 flex flex-wrap gap-1.5">
                                        <span
                                            v-for="defect in finding.defects"
                                            :key="defect.id"
                                            class="rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-800"
                                        >
                                            {{ defect.name }} ({{ defect.qty }})
                                        </span>
                                    </div>

                                    <dl
                                        class="mt-3 grid gap-2 text-xs text-gray-600 sm:grid-cols-2"
                                    >
                                        <div v-if="finding.root_cause">
                                            <dt
                                                class="font-medium text-gray-700"
                                            >
                                                Root cause
                                            </dt>
                                            <dd>{{ finding.root_cause }}</dd>
                                        </div>
                                        <div v-if="finding.action_plan">
                                            <dt
                                                class="font-medium text-gray-700"
                                            >
                                                Action plan
                                            </dt>
                                            <dd>{{ finding.action_plan }}</dd>
                                        </div>
                                        <div v-if="finding.stop_line_duration">
                                            <dt
                                                class="font-medium text-gray-700"
                                            >
                                                Stop line
                                            </dt>
                                            <dd>
                                                {{ finding.stop_line_duration }}
                                            </dd>
                                        </div>
                                        <div v-if="finding.corrective">
                                            <dt
                                                class="font-medium text-gray-700"
                                            >
                                                Corrective
                                            </dt>
                                            <dd>{{ finding.corrective }}</dd>
                                        </div>
                                    </dl>

                                    <div
                                        v-if="
                                            finding.photo_url ||
                                            finding.photo_action_plan_url
                                        "
                                        class="mt-2 flex flex-wrap gap-3 text-xs font-medium text-brand-700"
                                    >
                                        <a
                                            v-if="finding.photo_url"
                                            :href="finding.photo_url"
                                            target="_blank"
                                            rel="noopener"
                                            class="hover:text-brand-900"
                                        >
                                            Foto defect
                                        </a>
                                        <a
                                            v-if="finding.photo_action_plan_url"
                                            :href="finding.photo_action_plan_url"
                                            target="_blank"
                                            rel="noopener"
                                            class="hover:text-brand-900"
                                        >
                                            Foto action plan
                                        </a>
                                    </div>
                                </li>
                            </ul>
                        </section>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
