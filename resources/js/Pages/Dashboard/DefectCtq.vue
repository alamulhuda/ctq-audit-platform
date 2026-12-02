<script setup>
import DashboardFilters from '@/Components/Dashboard/DashboardFilters.vue';
import HorizontalBars from '@/Components/Dashboard/HorizontalBars.vue';
import { formatNumber, formatPercent, queryFromFilters } from '@/Support/dashboard';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    filters: { type: Object, required: true },
    filterOptions: { type: Object, required: true },
    selection: { type: Object, required: true },
    model: { type: Object, default: null },
    uspGroups: { type: Array, required: true },
    selectedGroup: { type: Object, default: null },
    rqc: { type: Object, required: true },
    rqcProcesses: { type: Array, required: true },
    rqcDefects: { type: Array, required: true },
    tqc: { type: Object, required: true },
    tqcDefects: { type: Array, required: true },
});

const processItems = computed(() =>
    props.rqcProcesses.map((process) => ({
        id: process.id,
        name: process.name,
        value: process.defect_rate,
        defect: process.defect,
        sample: process.sample,
    })),
);

const defectItems = computed(() =>
    props.rqcDefects.map((defect) => ({
        id: defect.id,
        name: defect.name,
        value: defect.qty,
    })),
);

const tqcDefectItems = computed(() =>
    props.tqcDefects.map((defect) => ({
        name: defect.name,
        value: defect.rate,
        defect: defect.qty,
        sample: props.tqc.sample,
    })),
);

const hasProcesses = computed(() => props.rqcProcesses.length > 0);
const hasTqcMapping = computed(() => props.tqc.mapped === true);

function selectGroup(id) {
    if (id === props.selectedGroup?.id) {
        return;
    }

    router.get(
        route('dashboard.defect-ctq'),
        queryFromFilters(props.filters, { usp_group: id }),
        { preserveScroll: true, preserveState: true, replace: true },
    );
}
</script>

<template>
    <Head :title="`Defect CTQ ${model ? model.name : ''}`" />

    <div class="flex h-screen w-screen flex-col overflow-y-auto bg-white px-2 py-1.5 lg:overflow-hidden">
        <header class="flex-none rounded-md bg-[#2f7ed8] px-4 py-2 text-center">
            <h1 class="truncate text-lg font-black uppercase tracking-wide text-white sm:text-xl lg:text-2xl">
                Summary USP CTQ Defect
            </h1>
            <p class="truncate text-[10px] font-semibold uppercase tracking-wide text-white/80">
                {{ model ? model.name : 'Belum ada model' }}
                <span v-if="selection.cell_name"> · {{ selection.cell_name }}</span>
            </p>
        </header>

        <div class="mt-2 flex flex-none flex-wrap items-center justify-between gap-2">
            <div class="flex flex-wrap items-center gap-1.5">
                <DashboardFilters
                    route-name="dashboard.defect-ctq"
                    :filters="filters"
                    :options="filterOptions"
                />
            </div>

            <div class="flex flex-wrap items-center gap-1.5">
                <button
                    v-for="group in uspGroups"
                    :key="group.id"
                    type="button"
                    class="rounded-md px-4 py-1.5 text-xs font-black uppercase tracking-wide shadow-sm transition sm:text-sm"
                    :class="
                        selectedGroup?.id === group.id
                            ? 'bg-[#2f7ed8] text-white'
                            : 'bg-slate-300 text-slate-700 hover:bg-slate-400 hover:text-white'
                    "
                    :aria-pressed="selectedGroup?.id === group.id"
                    @click="selectGroup(group.id)"
                >
                    {{ group.name }}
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
                <p class="mt-1 text-sm text-slate-500">Pilih model lain atau lengkapi setup di panel admin.</p>
                <Link
                    :href="route('home')"
                    class="mt-3 inline-flex rounded-md bg-brand-600 px-4 py-2 text-sm font-bold text-white"
                >
                    Kembali ke daftar model
                </Link>
            </div>
        </div>

        <div
            v-else-if="uspGroups.length === 0"
            class="mt-2 flex flex-1 items-center justify-center"
        >
            <div class="rounded-xl bg-white p-8 text-center shadow-sm">
                <p class="text-lg font-bold text-slate-800">Belum ada grup USP untuk model ini.</p>
                <p class="mt-1 text-sm text-slate-500">
                    Atur grup USP, proses, dan defect TQC di panel admin pada
                    <span class="font-semibold">Model → {{ model.name }} → USP</span>.
                </p>
            </div>
        </div>

        <div
            v-else
            class="mt-2 grid min-h-0 flex-1 grid-cols-12 gap-2"
        >
            <section class="col-span-12 flex h-full min-h-0 flex-col overflow-hidden rounded-lg border border-slate-300 bg-white shadow-sm lg:col-span-6">
                <div class="flex-none bg-[#f2a33c] px-3 py-1 text-center text-lg font-black uppercase tracking-wide text-white sm:text-xl">
                    RQC
                </div>

                <div class="grid flex-none grid-cols-2 gap-2 p-2">
                    <div class="rounded-md border border-slate-300 bg-white px-3 py-1.5 shadow-sm">
                        <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">Pass Rate</p>
                        <p class="text-xl font-black text-green-600 sm:text-2xl">
                            {{ formatPercent(rqc.pass_rate, 2) }}
                        </p>
                    </div>
                    <div class="rounded-md border border-slate-300 bg-white px-3 py-1.5 shadow-sm">
                        <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">Defect Rate</p>
                        <p class="text-xl font-black text-[#c0392b] sm:text-2xl">
                            {{ formatPercent(rqc.defect_rate, 2) }}
                        </p>
                    </div>
                    <div class="rounded-md border border-slate-300 bg-white px-3 py-1.5 shadow-sm">
                        <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">Qty Check</p>
                        <p class="text-xl font-black text-green-600 sm:text-2xl">
                            {{ formatNumber(rqc.sample) }}
                        </p>
                    </div>
                    <div class="rounded-md border border-slate-300 bg-white px-3 py-1.5 shadow-sm">
                        <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">Qty Defect</p>
                        <p class="text-xl font-black text-[#c0392b] sm:text-2xl">
                            {{ formatNumber(rqc.defect) }}
                        </p>
                    </div>
                </div>

                <div class="grid min-h-0 flex-1 grid-cols-1 gap-2 p-2 pt-0 sm:grid-cols-2">
                    <div class="flex min-h-0 flex-col rounded-md border border-slate-200 p-1.5">
                        <h2 class="flex-none text-center text-[11px] font-black uppercase tracking-wide text-slate-800">
                            Defect Rate by Process
                        </h2>
                        <div class="min-h-0 flex-1">
                            <HorizontalBars
                                v-if="hasProcesses"
                                :items="processItems"
                                color="#e69138"
                                mode="percent"
                                fill
                            />
                            <div v-else class="flex h-full items-center justify-center text-center text-[10px] text-slate-400">
                                Belum ada proses di grup ini.
                            </div>
                        </div>
                    </div>

                    <div class="flex min-h-0 flex-col rounded-md border border-slate-200 p-1.5">
                        <h2 class="flex-none text-center text-[11px] font-black uppercase tracking-wide text-slate-800">
                            Qty Defect
                        </h2>
                        <div class="min-h-0 flex-1">
                            <HorizontalBars
                                v-if="hasProcesses"
                                :items="defectItems"
                                color="#c0392b"
                                mode="count"
                                fill
                            />
                            <div v-else class="flex h-full items-center justify-center text-center text-[10px] text-slate-400">
                                Belum ada data defect.
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <section class="col-span-12 flex h-full min-h-0 flex-col overflow-hidden rounded-lg border border-slate-300 bg-white shadow-sm lg:col-span-6">
                <div class="flex-none bg-[#c0392b] px-3 py-1 text-center text-lg font-black uppercase tracking-wide text-white sm:text-xl">
                    TQC
                </div>

                <div class="grid flex-none grid-cols-2 gap-2 p-2">
                    <div class="rounded-md border border-slate-300 bg-white px-3 py-1.5 shadow-sm">
                        <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">Pass Rate</p>
                        <p class="text-xl font-black text-green-600 sm:text-2xl">
                            {{ formatPercent(tqc.pass_rate, 2) }}
                        </p>
                    </div>
                    <div class="rounded-md border border-slate-300 bg-white px-3 py-1.5 shadow-sm">
                        <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">Defect Rate</p>
                        <p class="text-xl font-black text-[#c0392b] sm:text-2xl">
                            {{ formatPercent(tqc.defect_rate, 2) }}
                        </p>
                    </div>
                    <div class="rounded-md border border-slate-300 bg-white px-3 py-1.5 shadow-sm">
                        <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">Qty Check</p>
                        <p class="text-xl font-black text-green-600 sm:text-2xl">
                            {{ formatNumber(tqc.sample) }}
                        </p>
                    </div>
                    <div class="rounded-md border border-slate-300 bg-white px-3 py-1.5 shadow-sm">
                        <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">Defect</p>
                        <p class="text-xl font-black text-[#c0392b] sm:text-2xl">
                            {{ formatNumber(tqc.defect) }}
                        </p>
                    </div>
                </div>

                <div class="flex min-h-0 flex-1 flex-col p-2 pt-0">
                    <div class="flex min-h-0 flex-1 flex-col rounded-md border border-slate-200 p-1.5">
                        <h2 class="flex-none text-center text-[11px] font-black uppercase tracking-wide text-slate-800">
                            TQC Defect Rate
                        </h2>
                        <div class="min-h-0 flex-1">
                            <HorizontalBars
                                v-if="hasTqcMapping && tqcDefectItems.length > 0"
                                :items="tqcDefectItems"
                                color="#2f7ed8"
                                mode="percent"
                                fill
                            />
                            <div v-else class="flex h-full items-center justify-center px-4 text-center text-[10px] text-slate-400">
                                <span v-if="!hasTqcMapping">
                                    Belum ada defect TQC yang dipetakan ke grup ini.
                                </span>
                                <span v-else>
                                    Belum ada data defect TQC pada rentang ini.
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </div>
</template>
