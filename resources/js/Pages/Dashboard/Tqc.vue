<script setup>
import DashboardFilters from '@/Components/Dashboard/DashboardFilters.vue';
import ModelImage from '@/Components/Dashboard/ModelImage.vue';
import PassRateDonut from '@/Components/Dashboard/PassRateDonut.vue';
import { formatNumber, formatPercent, queryFromFilters } from '@/Support/dashboard';
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    filters: { type: Object, required: true },
    filterOptions: { type: Object, required: true },
    selection: { type: Object, required: true },
    model: { type: Object, default: null },
    tqc: { type: Object, required: true },
    dailySeries: { type: Array, required: true },
    settings: { type: Object, required: true },
});

const href = (name) => route(name, queryFromFilters(props.filters));

const daysWithData = computed(
    () => props.dailySeries.filter((row) => row.sample > 0).length,
);
</script>

<template>
    <Head title="TQC EOL" />

    <div class="flex h-screen w-screen flex-col overflow-hidden bg-white px-2 py-1.5">
        <div class="flex flex-none flex-wrap items-center justify-between gap-2">
            <div class="flex min-w-0 flex-wrap items-center gap-1.5">
                <span class="rounded-md bg-[#c0392b] px-3 py-1.5 text-xs font-black uppercase tracking-wide text-white shadow-sm">
                    TQC EOL
                </span>
                <span class="rounded-md bg-[#2f7ed8] px-3 py-1.5 text-xs font-black uppercase tracking-wide text-white shadow-sm">
                    {{ selection.cell_name ?? 'Semua cell' }}
                </span>
                <span v-if="model" class="ml-1 flex min-w-0 items-center gap-1.5">
                    <ModelImage
                        :image-url="model.image_url"
                        :name="model.name"
                        image-class="h-9 w-12 object-contain"
                    />
                    <span class="truncate text-xs font-bold uppercase tracking-wide text-slate-700">
                        {{ model.name }}
                    </span>
                </span>
            </div>

            <div class="flex flex-wrap items-center gap-1.5">
                <DashboardFilters
                    route-name="dashboard.tqc"
                    :filters="filters"
                    :options="filterOptions"
                />
                <Link
                    :href="route('home')"
                    class="rounded-md bg-[#2f7ed8] px-4 py-1.5 text-xs font-black uppercase tracking-wide text-white shadow transition hover:bg-[#256bb8]"
                >
                    Home
                </Link>
            </div>
        </div>

        <nav class="mt-1.5 flex flex-none flex-wrap gap-1.5">
            <Link
                :href="href('dashboard')"
                class="rounded-md bg-[#d94a4a] px-3 py-1.5 text-[11px] font-black uppercase tracking-wide text-white shadow-sm"
            >
                CTQ
            </Link>
            <Link
                :href="href('dashboard.rqc')"
                class="rounded-md bg-[#2f7ed8] px-3 py-1.5 text-[11px] font-black uppercase tracking-wide text-white shadow-sm"
            >
                RQC Inline
            </Link>
        </nav>

        <div class="mt-1.5 grid min-h-0 flex-1 grid-cols-12 gap-2">
            <section class="col-span-12 flex h-full min-h-0 flex-col overflow-hidden rounded-lg border border-slate-300 bg-white p-2 shadow-sm lg:col-span-4">
                <h2 class="flex-none text-center text-sm font-black uppercase tracking-wide text-slate-800">
                    TQC Pass Rate
                </h2>
                <PassRateDonut
                    :value="tqc.pass_rate"
                    tone="red"
                    label="Penyebut dari kalender produksi"
                    diameter="clamp(110px, 24vh, 240px)"
                />
            </section>

            <section class="col-span-12 flex h-full min-h-0 flex-col overflow-hidden rounded-lg border border-slate-300 bg-white p-4 shadow-sm lg:col-span-8">
                <h2 class="text-lg font-black uppercase tracking-wide text-slate-800">
                    TQC EOL segera hadir
                </h2>
                <p class="mt-1 text-sm text-slate-600">
                    Detail TQC EOL (defect per kategori, defect teratas, dan tren) akan
                    dibangun pada iterasi berikutnya. Ringkasan TQC sudah dihitung dari
                    data impor dan kalender produksi.
                </p>

                <dl class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <div class="rounded-md bg-slate-50 p-3">
                        <dt class="text-[10px] font-bold uppercase tracking-wide text-slate-500">Defect</dt>
                        <dd class="text-xl font-black text-slate-800">{{ formatNumber(tqc.defect) }}</dd>
                    </div>
                    <div class="rounded-md bg-slate-50 p-3">
                        <dt class="text-[10px] font-bold uppercase tracking-wide text-slate-500">Sampel</dt>
                        <dd class="text-xl font-black text-slate-800">{{ formatNumber(tqc.sample) }}</dd>
                    </div>
                    <div class="rounded-md bg-slate-50 p-3">
                        <dt class="text-[10px] font-bold uppercase tracking-wide text-slate-500">Defect rate</dt>
                        <dd class="text-xl font-black text-red-700">{{ formatPercent(tqc.defect_rate, 2) }}</dd>
                    </div>
                    <div class="rounded-md bg-slate-50 p-3">
                        <dt class="text-[10px] font-bold uppercase tracking-wide text-slate-500">Hari ada data</dt>
                        <dd class="text-xl font-black text-slate-800">{{ daysWithData }}</dd>
                    </div>
                </dl>

                <p class="mt-4 rounded-md border border-dashed border-slate-300 bg-slate-50 px-3 py-2 text-xs text-slate-500">
                    Penyebut TQC = target/jam × jam kerja per tanggal dari kalender
                    produksi, bukan kolom qty check file impor.
                </p>
            </section>
        </div>
    </div>
</template>
