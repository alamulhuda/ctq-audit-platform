<script setup>
import RovingLayout from '@/Layouts/RovingLayout.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    session: { type: Object, required: true },
});

const page = usePage();
const success = computed(() => page.props.flash?.success);

const detailRows = computed(() =>
    [
        { label: 'Proses', value: props.session.items.length },
        { label: 'Defect', value: props.session.total_defect },
        { label: 'Pass rate', value: formatPercent(props.session.pass_rate), highlight: true },
    ],
);

function formatPercent(value) {
    return `${(Number(value) * 100).toFixed(1)}%`;
}
</script>

<template>
    <Head :title="`Detail Sesi — ${session.model}`" />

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
                <Link
                    :href="route('rqc.history')"
                    class="inline-flex items-center gap-1.5 rounded-full bg-white px-3 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-slate-200 active:bg-slate-50"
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
                            d="M15.75 19.5L8.25 12l7.5-7.5"
                        />
                    </svg>
                    Riwayat
                </Link>

                <Link
                    :href="route('rqc.history.edit', session.id)"
                    class="inline-flex items-center gap-1.5 rounded-full bg-[#e6eefb] px-3 py-2 text-sm font-semibold text-[#1d4f8f] active:bg-[#d8e6fa]"
                >
                    <svg
                        class="h-4 w-4"
                        fill="none"
                        viewBox="0 0 24 24"
                        stroke-width="1.8"
                        stroke="currentColor"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931zm0 0L19.5 7.125"
                        />
                    </svg>
                    Edit
                </Link>
            </div>

            <section
                class="rounded-3xl bg-white p-4 shadow-sm ring-1 ring-slate-200/60"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h1 class="truncate text-xl font-extrabold tracking-tight text-slate-900">
                            {{ session.model }}
                        </h1>
                        <p class="mt-1 flex flex-wrap items-center gap-1.5 text-sm text-slate-600">
                            <span class="font-medium">PO {{ session.po_number }}</span>
                            <span class="text-slate-300">•</span>
                            <span>
                                Line {{ session.cell }} ({{
                                    session.areas?.map((area) => area.name).join(', ') || '—'
                                }})
                            </span>
                        </p>
                    </div>
                    <span
                        class="inline-flex shrink-0 items-center gap-1 rounded-full px-2.5 py-1 text-xs font-semibold"
                        :class="
                            session.defect_rate > 0
                                ? 'bg-red-50 text-red-600'
                                : 'bg-emerald-50 text-emerald-700'
                        "
                    >
                        {{ formatPercent(session.defect_rate) }}
                    </span>
                </div>

                <p class="mt-2 text-sm font-medium text-slate-700">
                    {{ session.inspected_date }}
                    <span class="text-slate-300">·</span>
                    {{ session.checking_time === 'MORNING' ? 'Morning' : 'Afternoon' }}
                    <span v-if="session.article" class="text-slate-500">
                        <span class="text-slate-300">·</span>
                        {{ session.article }}
                    </span>
                </p>

                <dl class="mt-3 grid grid-cols-3 rounded-xl bg-slate-100/80 py-2.5 text-center">
                    <div v-for="row in detailRows" :key="row.label">
                        <dt class="text-xs font-medium text-slate-500">{{ row.label }}</dt>
                        <dd
                            class="text-base font-bold"
                            :class="
                                row.highlight
                                    ? Number(session.pass_rate) >= 1
                                        ? 'text-emerald-600'
                                        : 'text-slate-900'
                                    : row.label === 'Defect' && session.total_defect > 0
                                      ? 'text-red-600'
                                      : 'text-slate-900'
                            "
                        >
                            {{ row.value }}
                        </dd>
                    </div>
                </dl>

                <div
                    v-if="session.note"
                    class="mt-3 rounded-xl bg-slate-50 px-3 py-2.5 text-sm text-slate-600"
                >
                    <span class="font-semibold text-slate-700">Catatan: </span>
                    {{ session.note }}
                </div>
            </section>

            <div>
                <h2 class="mb-2 px-0.5 text-lg font-bold text-slate-900">
                    Rincian proses
                </h2>

                <ul class="space-y-3">
                    <li
                        v-for="item in session.items"
                        :key="item.id"
                        class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200/60"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <p class="text-base font-bold text-slate-900">
                                        {{ item.process }}
                                    </p>
                                    <span
                                        v-if="item.is_usp"
                                        class="shrink-0 rounded-full bg-red-100 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-red-700"
                                    >
                                        USP
                                    </span>
                                </div>
                                <p class="mt-0.5 text-xs text-slate-500">
                                    {{ item.area_name }}
                                    <span class="text-slate-300">·</span>
                                    {{ item.ctq_type ?? 'Tanpa tipe CTQ' }}
                                    <span class="text-slate-300">·</span>
                                    qty check {{ item.qty_check }}
                                </p>
                            </div>
                            <span
                                class="shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold"
                                :class="
                                    item.qty_defect > 0
                                        ? 'bg-red-50 text-red-600'
                                        : 'bg-emerald-50 text-emerald-700'
                                "
                            >
                                {{ item.qty_defect }} defect
                            </span>
                        </div>

                        <div
                            v-if="item.defects.length"
                            class="mt-3 space-y-2"
                        >
                            <div
                                v-for="defect in item.defects"
                                :key="defect.id"
                                class="rounded-xl bg-slate-50 px-3 py-2.5 ring-1 ring-slate-100"
                            >
                                <div
                                    class="flex items-center justify-between gap-3 text-sm"
                                >
                                    <span
                                        class="min-w-0 truncate font-semibold text-slate-700"
                                    >
                                        {{ defect.name }}
                                    </span>
                                    <span
                                        class="shrink-0 font-semibold text-slate-900"
                                    >
                                        {{ defect.qty }}
                                    </span>
                                </div>

                                <dl
                                    v-if="
                                        defect.action_plan ||
                                        defect.stop_line_duration ||
                                        defect.root_cause ||
                                        defect.corrective
                                    "
                                    class="mt-2 grid grid-cols-2 gap-x-3 gap-y-2 border-t border-slate-200/70 pt-2 text-sm"
                                >
                                    <div
                                        v-if="defect.action_plan"
                                        class="col-span-2"
                                    >
                                        <dt class="text-xs text-slate-500">
                                            Action plan
                                        </dt>
                                        <dd
                                            class="font-medium text-slate-800"
                                        >
                                            {{ defect.action_plan }}
                                        </dd>
                                    </div>
                                    <div v-if="defect.stop_line_duration">
                                        <dt class="text-xs text-slate-500">
                                            Stop line
                                        </dt>
                                        <dd
                                            class="font-medium text-slate-800"
                                        >
                                            {{ defect.stop_line_duration }}
                                        </dd>
                                    </div>
                                    <div v-if="defect.root_cause">
                                        <dt class="text-xs text-slate-500">
                                            Root cause
                                        </dt>
                                        <dd
                                            class="font-medium text-slate-800"
                                        >
                                            {{ defect.root_cause }}
                                        </dd>
                                    </div>
                                    <div
                                        v-if="defect.corrective"
                                        class="col-span-2"
                                    >
                                        <dt class="text-xs text-slate-500">
                                            Corrective
                                        </dt>
                                        <dd
                                            class="font-medium text-slate-800"
                                        >
                                            {{ defect.corrective }}
                                        </dd>
                                    </div>
                                </dl>

                                <div
                                    v-if="
                                        defect.photo ||
                                        defect.photo_action_plan
                                    "
                                    class="mt-2 space-y-2"
                                >
                                    <figure v-if="defect.photo">
                                        <figcaption
                                            class="mb-1 text-[10px] font-semibold uppercase tracking-wide text-slate-500"
                                        >
                                            Foto defect
                                        </figcaption>
                                        <img
                                            :src="defect.photo"
                                            :alt="`Foto defect ${defect.name}`"
                                            class="max-h-64 w-full rounded-xl object-cover ring-1 ring-slate-200"
                                        />
                                    </figure>
                                    <figure
                                        v-if="defect.photo_action_plan"
                                    >
                                        <figcaption
                                            class="mb-1 text-[10px] font-semibold uppercase tracking-wide text-slate-500"
                                        >
                                            Dokumentasi action plan
                                        </figcaption>
                                        <img
                                            :src="defect.photo_action_plan"
                                            :alt="`Dokumentasi action plan ${defect.name}`"
                                            class="max-h-64 w-full rounded-xl object-cover ring-1 ring-slate-200"
                                        />
                                    </figure>
                                </div>
                            </div>
                        </div>
                    </li>
                </ul>
            </div>

            <Link
                :href="route('rqc.history')"
                class="flex h-12 items-center justify-center rounded-xl bg-white text-sm font-semibold text-slate-700 ring-1 ring-slate-200 active:bg-slate-50"
            >
                Kembali ke riwayat
            </Link>
        </div>
    </RovingLayout>
</template>
