<script setup>
import DashboardFilters from '@/Components/Dashboard/DashboardFilters.vue';
import ModelImage from '@/Components/Dashboard/ModelImage.vue';
import PassRateDonut from '@/Components/Dashboard/PassRateDonut.vue';
import TqcDefectChart from '@/Components/Dashboard/TqcDefectChart.vue';
import TqcPassRateChart from '@/Components/Dashboard/TqcPassRateChart.vue';
import { formatDateShort, formatNumber, formatPercent, queryFromFilters } from '@/Support/dashboard';
import { useDateDrilldown } from '@/Support/useDateDrilldown';
import { Head, Link } from '@inertiajs/vue3';

const props = defineProps({
    filters: { type: Object, required: true },
    filterOptions: { type: Object, required: true },
    selection: { type: Object, required: true },
    model: { type: Object, default: null },
    tqc: { type: Object, required: true },
    dailySeries: { type: Array, required: true },
    defects: { type: Array, required: true },
    chartRange: { type: Object, default: null },
    settings: { type: Object, required: true },
});

// Klik grafik daily pass rate memfilter TQC EOL ke tanggal itu.
const { activeDate, filterByDate } = useDateDrilldown(props, 'dashboard.tqc');
</script>

<template>
    <Head title="TQC EOL" />

    <div class="flex h-screen w-screen flex-col overflow-y-auto bg-white px-2 py-1.5 lg:overflow-hidden">
        <div class="flex flex-none flex-wrap items-start justify-between gap-2">
            <div class="flex min-w-0 items-center gap-2">
                <div class="flex flex-col gap-1">
                    <span class="rounded-md bg-[#d94a4a] px-4 py-1.5 text-base font-black uppercase tracking-wide text-white shadow-sm">
                        TQC End of Line
                    </span>
                    <span class="w-fit rounded-md bg-[#2f7ed8] px-4 py-1 text-xs font-black uppercase tracking-wide text-white shadow-sm">
                        {{ selection.cell_name ?? 'Semua cell' }}
                    </span>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-1.5">
                <DashboardFilters
                    route-name="dashboard.tqc"
                    :filters="filters"
                    :options="filterOptions"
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
                    class="rounded-md bg-[#2f7ed8] px-4 py-1.5 text-sm font-black uppercase tracking-wide text-white shadow transition hover:bg-[#256bb8]"
                >
                    Home
                </Link>
            </div>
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
            v-else
            class="mt-1.5 grid flex-1 grid-cols-12 gap-2 lg:min-h-0 lg:grid-rows-[minmax(0,0.42fr)_auto_minmax(0,0.54fr)]"
        >
            <section class="col-span-12 flex h-full min-h-0 flex-col overflow-hidden rounded-lg border border-slate-300 bg-white p-1 shadow-sm lg:col-span-3">
                <h2 class="flex-none text-center text-xs font-black uppercase tracking-wide text-slate-800 sm:text-sm">
                    Pass Rate
                </h2>
                <PassRateDonut
                    :value="tqc.pass_rate"
                    diameter="clamp(110px, 20vh, 210px)"
                />
                <p class="flex-none text-center text-[10px] text-slate-500">
                    {{ formatNumber(tqc.defect) }} defect /
                    {{ formatNumber(tqc.sample) }} sampel
                </p>
            </section>

            <section class="col-span-12 flex h-full min-h-0 flex-col overflow-hidden rounded-lg border border-slate-300 bg-white p-2 shadow-sm max-lg:min-h-[38vh] lg:col-span-9">
                <div class="flex flex-none items-center gap-2 text-[10px] font-semibold text-slate-600">
                    <span class="h-0.5 w-5 bg-[#2563eb]" /> PASS RATE
                    <span class="ml-auto text-[10px] font-medium normal-case text-slate-400">
                        Klik titik untuk filter tanggal
                    </span>
                </div>
                <div class="min-h-0 flex-1">
                    <TqcPassRateChart
                        :series="dailySeries"
                        :selected-date="activeDate"
                        @select-date="filterByDate"
                    />
                </div>
            </section>

            <section class="col-span-12 flex flex-none flex-wrap items-center justify-center gap-x-4 gap-y-1 rounded-lg border border-slate-300 bg-white px-3 py-2 shadow-sm">
                <p class="text-lg font-black uppercase tracking-wide text-[#5aa35a] sm:text-xl">
                    TQC Defect Rate CTQ
                </p>
                <p class="text-2xl font-black tracking-tight text-[#d94a4a] sm:text-3xl">
                    {{ formatPercent(tqc.defect_rate, 2) }}
                </p>
            </section>

            <section class="col-span-12 flex h-full min-h-0 flex-col overflow-hidden rounded-lg border border-slate-300 bg-white p-2 shadow-sm max-lg:min-h-[52vh] lg:col-span-9">
                <div class="min-h-0 flex-1">
                    <TqcDefectChart
                        :defects="defects"
                        :threshold="settings.daily_threshold"
                    />
                </div>
            </section>

            <div class="col-span-12 grid min-h-0 grid-rows-2 gap-2 lg:col-span-3">
                <section class="flex h-full min-h-0 flex-col items-center justify-center gap-1 rounded-lg border border-slate-300 bg-white px-4 py-2 shadow-sm">
                    <div class="flex items-center gap-2">
                        <svg
                            class="h-6 w-6 text-[#2f7ed8]"
                            viewBox="0 0 20 20"
                            fill="currentColor"
                            aria-hidden="true"
                        >
                            <path
                                fill-rule="evenodd"
                                d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.857-9.809a.75.75 0 00-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 10-1.06 1.061l2.5 2.5a.75.75 0 001.137-.089l4-5.5z"
                                clip-rule="evenodd"
                            />
                        </svg>
                        <p class="text-base font-black uppercase tracking-wide text-slate-600 sm:text-lg">
                            Qty Checking
                        </p>
                    </div>
                    <p class="text-[clamp(2.5rem,6.5vh,3.75rem)] font-black leading-none text-[#2f7ed8]">
                        {{ formatNumber(tqc.sample) }}
                    </p>
                </section>

                <section class="flex h-full min-h-0 flex-col items-center justify-center gap-1 rounded-lg border border-slate-300 bg-white px-4 py-2 shadow-sm">
                    <div class="flex items-center gap-2">
                        <svg
                            class="h-6 w-6 text-[#d94a4a]"
                            viewBox="0 0 20 20"
                            fill="currentColor"
                            aria-hidden="true"
                        >
                            <path
                                fill-rule="evenodd"
                                d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495zM10 5a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0v-3.5A.75.75 0 0110 5zm0 9a1 1 0 100-2 1 1 0 000 2z"
                                clip-rule="evenodd"
                            />
                        </svg>
                        <p class="text-base font-black uppercase tracking-wide text-slate-600 sm:text-lg">
                            Qty Defect
                        </p>
                    </div>
                    <p class="text-[clamp(2.5rem,6.5vh,3.75rem)] font-black leading-none text-[#d94a4a]">
                        {{ formatNumber(tqc.defect) }}
                    </p>
                </section>
            </div>
        </div>
    </div>
</template>
