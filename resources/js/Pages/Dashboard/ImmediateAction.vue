<script setup>
import DashboardFilters from '@/Components/Dashboard/DashboardFilters.vue';
import ModelImage from '@/Components/Dashboard/ModelImage.vue';
import {
    checkingTimeLabel,
    formatNumber,
    formatPercent,
    queryFromFilters,
} from '@/Support/dashboard';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    filters: { type: Object, required: true },
    filterOptions: { type: Object, required: true },
    selection: { type: Object, required: true },
    model: { type: Object, default: null },
    areas: { type: Array, required: true },
    selectedAreaId: { type: Number, default: null },
    selectedArea: { type: Object, default: null },
    processFocus: { type: Object, default: null },
    rows: { type: Array, required: true },
    findingsLimit: { type: Number, default: 500 },
});

const defects = computed(() => props.filterOptions.defects ?? []);

const areaLabel = computed(() => props.selectedArea?.name ?? 'Semua area');

const backHref = computed(() =>
    route(
        'dashboard.rqc',
        queryFromFilters(props.filters, { defect_id: null }),
    ),
);

const defectCount = computed(() => props.rows.length);

const preview = ref(null);

function openPreview(url, alt) {
    preview.value = { url, alt };
}

function closePreview() {
    preview.value = null;
}

function onKeydown(event) {
    if (event.key === 'Escape' && preview.value) {
        closePreview();
    }
}

watch(preview, (value) => {
    document.body.style.overflow = value ? 'hidden' : '';
});

onMounted(() => document.addEventListener('keydown', onKeydown));
onBeforeUnmount(() => {
    document.removeEventListener('keydown', onKeydown);
    document.body.style.overflow = '';
});

function applyDefect(event) {
    router.get(
        route('dashboard.rqc.immediate-action'),
        queryFromFilters(props.filters, {
            defect_id: event.target.value || null,
        }),
        { preserveScroll: true, preserveState: true, replace: true },
    );
}

function formatDate(value) {
    if (!value) {
        return '—';
    }

    return new Intl.DateTimeFormat('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    }).format(new Date(`${value}T00:00:00`));
}
</script>

<template>
    <Head title="Immediate Action RQC Finding" />

    <div class="min-h-screen w-full bg-slate-100 px-2 py-1.5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex min-w-0 flex-wrap items-center gap-1.5">
                <span class="rounded-md bg-[#2f7ed8] px-3 py-1.5 text-sm font-black uppercase tracking-wide text-white shadow-sm">
                    Immediate Action
                </span>
                <span class="rounded-md bg-[#f2a33c] px-3 py-1.5 text-xs font-black uppercase tracking-wide text-white shadow-sm">
                    {{ areaLabel }}
                </span>
                <span v-if="processFocus" class="rounded-md bg-[#3fae4a] px-3 py-1.5 text-xs font-black uppercase tracking-wide text-white shadow-sm">
                    {{ processFocus.name }}
                </span>
                <span v-if="model" class="ml-1 flex min-w-0 items-center gap-1.5">
                    <ModelImage
                        :image-url="model.image_url"
                        :name="model.name"
                        image-class="h-8 w-11 object-contain"
                    />
                    <span class="truncate text-xs font-bold uppercase tracking-wide text-slate-700">
                        {{ model.name }}
                    </span>
                </span>
            </div>

            <div class="flex flex-wrap items-center gap-1.5">
                <Link
                    :href="backHref"
                    class="rounded-md bg-[#f2a33c] px-4 py-1.5 text-sm font-black uppercase tracking-wide text-white shadow transition hover:bg-[#e5942b]"
                >
                    Back
                </Link>
                <Link
                    :href="route('dashboard', queryFromFilters(filters))"
                    class="rounded-md bg-[#2f7ed8] px-4 py-1.5 text-sm font-black uppercase tracking-wide text-white shadow transition hover:bg-[#256bb8]"
                >
                    Home
                </Link>
            </div>
        </div>

        <div class="mt-2 rounded-lg bg-[#2f7ed8] px-4 py-3 text-center shadow-sm">
            <h1 class="text-base font-black uppercase tracking-wide text-white sm:text-xl">
                Immediate Action RQC Finding
                <span v-if="processFocus"> {{ processFocus.name }}</span>
            </h1>
            <p class="mt-0.5 text-[11px] font-semibold text-white/80">
                {{ selection.range_label }}
                <span v-if="selection.cell_name"> · {{ selection.cell_name }}</span>
                · {{ defectCount }} temuan<span v-if="defectCount >= findingsLimit"> (maks. {{ findingsLimit }})</span>
            </p>
        </div>

        <div class="mt-2 flex flex-wrap items-center gap-2">
            <DashboardFilters
                route-name="dashboard.rqc.immediate-action"
                :filters="filters"
                :options="filterOptions"
                :show-checking-time="true"
            />

            <select
                :value="filters.defect_id ?? ''"
                class="min-w-[200px] rounded-md border border-slate-300 bg-white px-2 py-1 text-sm font-semibold text-slate-700 shadow-sm"
                @change="applyDefect"
            >
                <option value="">DEFECT NAME</option>
                <option v-for="defect in defects" :key="defect.id" :value="defect.id">
                    {{ defect.name }}
                </option>
            </select>
        </div>

        <div class="mt-2 overflow-x-auto rounded-lg border border-slate-200 bg-white shadow-sm">
            <table class="w-full min-w-[1120px] border-collapse text-left text-xs">
                <thead class="bg-slate-100 text-[11px] font-black uppercase tracking-wide text-slate-600">
                    <tr>
                        <th class="px-3 py-2">No</th>
                        <th class="px-3 py-2">Date</th>
                        <th class="px-3 py-2">Checking Time</th>
                        <th class="px-3 py-2">Defect Name</th>
                        <th class="px-3 py-2">Link Photo Defect</th>
                        <th class="px-3 py-2">Process</th>
                        <th class="px-3 py-2 text-right">Qty Checking</th>
                        <th class="px-3 py-2 text-right">Qty Defect/Pcs</th>
                        <th class="px-3 py-2 text-right">Defect Rate</th>
                        <th class="px-3 py-2">Action Plan</th>
                        <th class="px-3 py-2">Link Photo Action Plan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="(row, index) in rows" :key="row.id" class="align-top">
                        <td class="px-3 py-2 font-semibold text-slate-500">
                            {{ index + 1 }}.
                        </td>
                        <td class="whitespace-nowrap px-3 py-2 font-semibold text-slate-700">
                            {{ formatDate(row.inspected_date) }}
                        </td>
                        <td class="whitespace-nowrap px-3 py-2 text-slate-700">
                            {{ checkingTimeLabel(row.checking_time) }}
                        </td>
                        <td class="px-3 py-2 font-bold uppercase text-slate-800">
                            {{ row.defect }}
                        </td>
                        <td class="px-3 py-2">
                            <button
                                v-if="row.photo_url"
                                type="button"
                                class="inline-block cursor-zoom-in rounded border border-slate-200 transition hover:border-[#2f7ed8] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#2f7ed8]"
                                :aria-label="`Perbesar foto defect ${row.defect}`"
                                @click="openPreview(row.photo_url, `Foto defect ${row.defect}`)"
                            >
                                <img
                                    :src="row.photo_url"
                                    alt="Foto defect"
                                    loading="lazy"
                                    class="h-24 w-24 rounded bg-slate-50 object-contain"
                                />
                            </button>
                            <span v-else class="text-slate-400">—</span>
                        </td>
                        <td class="px-3 py-2 uppercase text-slate-700">
                            {{ row.process }}
                        </td>
                        <td class="px-3 py-2 text-right tabular-nums text-slate-700">
                            {{ formatNumber(row.qty_check) }}
                        </td>
                        <td class="px-3 py-2 text-right font-bold tabular-nums text-red-700">
                            {{ formatNumber(row.qty_defect) }}
                        </td>
                        <td class="px-3 py-2 text-right tabular-nums text-slate-700">
                            {{ formatPercent(row.defect_rate, 2) }}
                        </td>
                        <td class="max-w-[22rem] px-3 py-2 text-slate-700">
                            {{ row.action_plan || '—' }}
                        </td>
                        <td class="px-3 py-2">
                            <button
                                v-if="row.photo_action_plan_url"
                                type="button"
                                class="inline-block cursor-zoom-in rounded border border-slate-200 transition hover:border-[#2f7ed8] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#2f7ed8]"
                                :aria-label="`Perbesar foto action plan ${row.defect}`"
                                @click="openPreview(row.photo_action_plan_url, `Foto action plan ${row.defect}`)"
                            >
                                <img
                                    :src="row.photo_action_plan_url"
                                    alt="Foto action plan"
                                    loading="lazy"
                                    class="h-24 w-24 rounded bg-slate-50 object-contain"
                                />
                            </button>
                            <span v-else class="text-slate-400">—</span>
                        </td>
                    </tr>
                </tbody>
            </table>

            <div
                v-if="rows.length === 0"
                class="px-4 py-12 text-center text-sm text-slate-500"
            >
                Belum ada temuan defect pada filter ini.
            </div>
        </div>

        <Teleport to="body">
            <div
                v-if="preview"
                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/85 p-4 sm:p-10"
                role="dialog"
                aria-modal="true"
                :aria-label="preview.alt"
                @click.self="closePreview"
            >
                <button
                    type="button"
                    class="absolute right-4 top-4 rounded-full bg-white/90 p-2 text-slate-700 shadow-lg transition hover:bg-white"
                    aria-label="Tutup"
                    @click="closePreview"
                >
                    <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path
                            fill-rule="evenodd"
                            d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z"
                            clip-rule="evenodd"
                        />
                    </svg>
                </button>

                <figure class="max-h-full max-w-6xl">
                    <img
                        :src="preview.url"
                        :alt="preview.alt"
                        class="max-h-[85vh] max-w-full rounded-lg bg-white object-contain shadow-2xl"
                    />
                    <figcaption class="mt-2 text-center text-xs font-semibold text-white/80">
                        {{ preview.alt }}
                    </figcaption>
                </figure>
            </div>
        </Teleport>
    </div>
</template>
