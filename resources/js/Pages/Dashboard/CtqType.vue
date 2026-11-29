<script setup>
import DashboardFilters from '@/Components/Dashboard/DashboardFilters.vue';
import { formatNumber, formatPercent, queryFromFilters } from '@/Support/dashboard';
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    filters: { type: Object, required: true },
    filterOptions: { type: Object, required: true },
    selection: { type: Object, required: true },
    model: { type: Object, default: null },
    ctqType: { type: Object, default: null },
});

/**
 * Tautan ke RQC Inline untuk satu proses. Filter aktif ikut dibawa supaya
 * rentang tanggal dan cell sama dengan rate yang tampil di halaman ini.
 */
const processHref = (area, process) =>
    route(
        'dashboard.rqc',
        queryFromFilters(props.filters, {
            area_id: area.id,
            process_id: process.id,
            defect_id: null,
        }),
    );

/**
 * Kembali ke dashboard dengan rentang tanggal direset ke "Semua tanggal"
 * supaya data yang tampil tidak lagi terpotong filter rentang terakhir.
 */
const backHref = computed(() =>
    route('dashboard', {
        ...queryFromFilters(props.filters, {
            date_from: null,
            date_to: null,
        }),
        range: 'all',
    }),
);
</script>

<template>
    <Head :title="ctqType ? `CTQ ${ctqType.name}` : 'CTQ Type'" />

    <div class="flex h-screen w-screen flex-col overflow-hidden bg-white px-2 py-1.5">
        <div class="grid flex-none grid-cols-[1fr_auto_1fr] items-center gap-2">
            <div class="flex justify-start">
                <Link
                    :href="backHref"
                    class="rounded-md bg-[#f2a33c] px-4 py-2 text-sm font-black uppercase tracking-wide text-white shadow transition hover:bg-[#e5942b]"
                >
                    Back
                </Link>
            </div>
            <div></div>
        </div>

        <div class="mt-1.5 flex flex-none flex-wrap items-center justify-between gap-2">
            <DashboardFilters
                :route-name="ctqType ? 'dashboard.ctq' : 'dashboard'"
                :route-params="ctqType ? { ctqType: ctqType.id } : {}"
                :filters="filters"
                :options="filterOptions"
            />

            <div
                v-if="ctqType"
                class="flex flex-wrap items-center gap-1.5 text-[11px] font-bold"
            >
                <span class="rounded-md bg-slate-100 px-2 py-1 text-slate-600">
                    Sampel {{ formatNumber(ctqType.sample) }}
                </span>
                <span class="rounded-md bg-slate-100 px-2 py-1 text-slate-600">
                    Defect {{ formatNumber(ctqType.defect) }}
                </span>
                <span class="rounded-md bg-[#2f9e44] px-2 py-1 text-white">
                    Pass {{ formatPercent(ctqType.pass_rate, 2) }}
                </span>
                <span class="rounded-md bg-[#ef4136] px-2 py-1 text-white">
                    Defect {{ formatPercent(ctqType.defect_rate, 2) }}
                </span>
            </div>
        </div>

        <div
            v-if="!model || !ctqType"
            class="mt-2 flex flex-1 items-center justify-center"
        >
            <div class="rounded-xl bg-white p-8 text-center shadow-sm">
                <p class="text-lg font-bold text-slate-800">
                    Belum ada tipe CTQ untuk model ini.
                </p>
                <p class="mt-1 text-sm text-slate-500">
                    Pilih model lain atau lengkapi setup CTQ di panel admin.
                </p>
                <Link
                    :href="route('home')"
                    class="mt-3 inline-flex rounded-md bg-brand-600 px-4 py-2 text-sm font-bold text-white"
                >
                    Kembali ke daftar model
                </Link>
            </div>
        </div>

        <div v-else class="mt-2 min-h-0 flex-1 overflow-auto">
            <div class="rounded-md bg-[#3fae4a] px-4 py-2">
                <h2
                    class="text-center text-xl font-black uppercase leading-tight tracking-wide text-white sm:text-2xl"
                >
                    {{ ctqType.name }}
                </h2>
            </div>

            <p
                v-if="!ctqType.areas.length"
                class="mt-3 rounded-lg border border-dashed border-slate-300 px-4 py-8 text-center text-sm text-slate-500"
            >
                Belum ada proses aktif untuk CTQ Type ini.
            </p>

            <div v-else class="mt-3 flex flex-wrap items-start justify-center gap-4">
                <section
                    v-for="area in ctqType.areas"
                    :key="area.id"
                    class="w-full sm:w-max"
                >
                    <div class="rounded-md bg-[#ef4136] px-2 py-1.5">
                        <h3
                            class="text-center text-sm font-black uppercase leading-tight tracking-wide text-white sm:text-base"
                        >
                            {{ area.name }}
                        </h3>
                    </div>

                    <div class="process-grid mt-2">
                        <Link
                            v-for="process in area.processes"
                            :key="process.id"
                            :href="processHref(area, process)"
                            class="min-w-0 rounded-lg border border-slate-200 bg-white p-2 shadow-sm transition hover:-translate-y-0.5 hover:border-[#2f7ed8] hover:shadow-md focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#2f7ed8]"
                            :title="`Buka RQC Inline · ${formatNumber(process.sample)} sampel · ${formatNumber(process.defect)} defect`"
                        >
                            <p
                                class="flex min-h-[2.25rem] items-center justify-center px-1 text-center text-[11px] font-black uppercase leading-tight text-[#ef4136]"
                            >
                                {{ process.name }}
                            </p>

                            <div class="mt-1.5 rounded-md bg-[#2f9e44] px-2 py-1.5">
                                <p
                                    class="text-[9px] font-bold uppercase tracking-wide text-white/90"
                                >
                                    Pass Rate
                                </p>
                                <p
                                    class="text-center text-2xl font-black leading-tight tabular-nums text-white"
                                >
                                    {{ formatPercent(process.pass_rate, 2) }}
                                </p>
                            </div>

                            <div class="mt-1.5 rounded-md bg-[#ef4136] px-2 py-1.5">
                                <p
                                    class="text-[9px] font-bold uppercase tracking-wide text-white/90"
                                >
                                    Defect Rate
                                </p>
                                <p
                                    class="text-center text-2xl font-black leading-tight tabular-nums text-white"
                                >
                                    {{ formatPercent(process.defect_rate, 2) }}
                                </p>
                            </div>
                        </Link>
                    </div>
                </section>
            </div>
        </div>
    </div>
</template>

<style scoped>
.process-grid {
    display: grid;
    gap: 0.5rem;
    grid-auto-flow: row;
}

@media (min-width: 640px) {
    .process-grid {
        grid-auto-flow: column;
        grid-auto-columns: 14rem;
    }
}
</style>
