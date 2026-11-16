<script setup>
import RovingLayout from '@/Layouts/RovingLayout.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    models: { type: Array, default: () => [] },
    hasAssignments: { type: Boolean, default: true },
    todayCount: { type: Number, default: 0 },
    sampleSize: { type: Number, default: 20 },
});

const page = usePage();
const user = computed(() => page.props.auth.user);
const success = computed(() => page.props.flash?.success);
const search = ref('');

const initials = computed(() => {
    const words = String(user.value?.name ?? '')
        .trim()
        .split(/\s+/)
        .filter(Boolean);

    if (words.length === 0) {
        return '?';
    }

    return words
        .slice(0, 2)
        .map((word) => word[0].toUpperCase())
        .join('');
});

const greeting = computed(() => {
    const hour = new Date().getHours();

    if (hour < 11) {
        return 'Selamat pagi';
    }

    if (hour < 15) {
        return 'Selamat siang';
    }

    if (hour < 19) {
        return 'Selamat sore';
    }

    return 'Selamat malam';
});

const todayLabel = computed(() =>
    new Date().toLocaleDateString('id-ID', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
    }),
);

const filteredModels = computed(() => {
    const term = search.value.trim().toLowerCase();

    if (!term) {
        return props.models;
    }

    return props.models.filter(
        (model) =>
            model.name.toLowerCase().includes(term) ||
            (model.po_numbers ?? []).some((po) =>
                String(po).toLowerCase().includes(term),
            ),
    );
});

function badgeLabel(model) {
    if (model.purchase_orders_count === 0) {
        return 'Belum ada PO';
    }

    if (model.purchase_orders_count > 1) {
        return `${model.purchase_orders_count} PO Berjalan`;
    }

    return 'Siap Audit';
}

function badgeClass(model) {
    if (model.purchase_orders_count === 0) {
        return 'bg-amber-100 text-amber-700';
    }

    if (model.purchase_orders_count > 1) {
        return 'bg-slate-100 text-slate-500';
    }

    return 'bg-emerald-100 text-emerald-700';
}
</script>

<template>
    <Head title="Input RQC" />

    <RovingLayout>
        <div class="space-y-4">
            <div
                v-if="success"
                class="flex items-start gap-2 rounded-2xl bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 ring-1 ring-emerald-100"
            >
                <svg
                    class="mt-0.5 h-4 w-4 shrink-0"
                    fill="none"
                    viewBox="0 0 24 24"
                    stroke-width="2"
                    stroke="currentColor"
                >
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        d="M4.5 12.75l6 6 9-13.5"
                    />
                </svg>
                {{ success }}
            </div>

            <section
                class="flex items-center gap-3 rounded-3xl bg-white p-4 shadow-sm ring-1 ring-slate-200/60"
            >
                <span
                    class="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl bg-[#e6eefb] text-base font-bold tracking-wide text-[#1d4f8f]"
                    aria-hidden="true"
                >
                    {{ initials }}
                </span>

                <div class="min-w-0 flex-1">
                    <p class="text-xs font-medium text-slate-500">
                        {{ greeting }},
                    </p>
                    <h1 class="truncate text-lg font-bold leading-tight text-slate-900">
                        {{ user.name }}
                    </h1>
                    <p class="mt-1.5 flex items-center gap-1.5 text-xs font-medium text-slate-500">
                        <span class="h-2 w-2 rounded-full bg-emerald-500" />
                        <svg
                            class="h-3.5 w-3.5 text-slate-400"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke-width="1.7"
                            stroke="currentColor"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5"
                            />
                        </svg>
                        <span class="capitalize">{{ todayLabel }}</span>
                    </p>
                </div>

                <div
                    class="shrink-0 rounded-2xl bg-[#e9f5ec] px-3.5 py-2 text-center"
                >
                    <p class="text-2xl font-bold leading-none text-[#16324f]">
                        {{ todayCount }}
                    </p>
                    <p
                        class="mt-1 text-[9px] font-bold uppercase tracking-wide text-slate-500"
                    >
                        Sesi Hari Ini
                    </p>
                </div>
            </section>

            <div class="relative">
                <span
                    class="pointer-events-none absolute inset-y-0 left-0 flex w-11 items-center justify-center text-slate-400"
                >
                    <svg
                        class="h-5 w-5"
                        fill="none"
                        viewBox="0 0 24 24"
                        stroke-width="1.8"
                        stroke="currentColor"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z"
                        />
                    </svg>
                </span>
                <input
                    v-model="search"
                    type="search"
                    placeholder="Cari model atau PO..."
                    class="h-12 w-full rounded-xl border-slate-200 bg-white pl-11 pr-4 text-sm text-slate-800 placeholder:text-slate-400 focus:border-brand-500 focus:ring-brand-500"
                />
            </div>

            <section>
                <div class="mb-3 flex items-end justify-between gap-3 px-0.5">
                    <div>
                        <h2 class="text-lg font-bold text-slate-900">
                            Antrean model
                        </h2>
                        <p class="text-xs text-slate-500">
                            Pilih model yang siap diaudit
                        </p>
                    </div>
                    <span
                        v-if="models.length"
                        class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-white px-2.5 py-1 text-[11px] font-medium text-slate-600 ring-1 ring-slate-200"
                    >
                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-500" />
                        {{ models.length }} model aktif
                    </span>
                </div>

                <div
                    v-if="models.length === 0"
                    class="rounded-3xl border border-dashed border-slate-300 bg-white/70 p-8 text-center"
                >
                    <span
                        class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-slate-100"
                    >
                        <svg
                            class="h-6 w-6 text-slate-400"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke-width="1.5"
                            stroke="currentColor"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5m8.25 3v6.75m0 0l-3-3m3 3l3-3M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z"
                            />
                        </svg>
                    </span>
                    <p class="mt-3 font-semibold text-slate-800">
                        {{
                            hasAssignments
                                ? 'Belum ada model dengan setup CTQ aktif.'
                                : 'Belum ada model yang ditugaskan untuk Anda.'
                        }}
                    </p>
                    <p class="mt-1 text-sm text-slate-500">
                        {{
                            hasAssignments
                                ? 'Hubungi admin untuk melengkapi setup model, area, dan defect.'
                                : 'Hubungi admin agar model tugas Anda diatur.'
                        }}
                    </p>
                </div>

                <div
                    v-else-if="filteredModels.length === 0"
                    class="rounded-3xl border border-dashed border-slate-300 bg-white/70 p-8 text-center"
                >
                    <p class="font-semibold text-slate-800">
                        Model tidak ditemukan.
                    </p>
                    <p class="mt-1 text-sm text-slate-500">
                        Coba kata kunci lain atau nomor PO yang berbeda.
                    </p>
                    <button
                        type="button"
                        class="mt-3 text-sm font-semibold text-brand-700"
                        @click="search = ''"
                    >
                        Hapus pencarian
                    </button>
                </div>

                <ul v-else class="space-y-2.5">
                    <li v-for="model in filteredModels" :key="model.id">
                        <Link
                            :href="route('rqc.input.create', model.id)"
                            class="group flex items-center gap-3 rounded-2xl bg-white p-3.5 shadow-sm ring-1 ring-slate-200/60 transition hover:ring-brand-300 active:bg-slate-50"
                        >
                            <span
                                class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-[#e6eefb] text-[#1d4f8f]"
                            >
                                <svg
                                    class="h-6 w-6"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke-width="1.5"
                                    stroke="currentColor"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        d="M21 7.5l-9-5.25L3 7.5m18 0l-9 5.25m9-5.25v9l-9 5.25M3 7.5l9 5.25M3 7.5v9l9 5.25m0-9v9"
                                    />
                                </svg>
                            </span>

                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                    <p
                                        class="truncate text-[16px] font-bold leading-tight text-slate-900"
                                    >
                                        {{ model.name }}
                                    </p>
                                    <span
                                        class="shrink-0 rounded-full px-2 py-0.5 text-[10px] font-semibold"
                                        :class="badgeClass(model)"
                                    >
                                        {{ badgeLabel(model) }}
                                    </span>
                                </div>
                                <p
                                    class="mt-1 flex items-center gap-1.5 text-xs text-slate-500"
                                >
                                    <svg
                                        class="h-3.5 w-3.5 text-slate-400"
                                        fill="none"
                                        viewBox="0 0 24 24"
                                        stroke-width="1.7"
                                        stroke="currentColor"
                                    >
                                        <path
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            d="M10.5 6h9.75M10.5 6a1.5 1.5 0 11-3 0m3 0a1.5 1.5 0 10-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-9.75 0h9.75"
                                        />
                                    </svg>
                                    <span>{{ model.processes_count }} proses</span>
                                    <span class="text-slate-300">·</span>
                                    <span># {{ model.purchase_orders_count }} PO</span>
                                </p>
                            </div>

                            <span
                                class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-slate-300 transition group-hover:bg-brand-50 group-hover:text-brand-600"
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
                                        d="M8.25 4.5l7.5 7.5-7.5 7.5"
                                    />
                                </svg>
                            </span>
                        </Link>
                    </li>
                </ul>
            </section>

            <section
                class="flex items-start gap-3 rounded-2xl bg-[#eef1f6] p-4"
            >
                <span
                    class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#dde6f3] text-[#1d4f8f]"
                >
                    <svg
                        class="h-5 w-5"
                        fill="none"
                        viewBox="0 0 24 24"
                        stroke-width="1.7"
                        stroke="currentColor"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z"
                        />
                    </svg>
                </span>
                <div class="min-w-0">
                    <p class="text-sm font-bold text-slate-800">Prosedur CTQ Aktif</p>
                    <p class="mt-0.5 text-sm leading-relaxed text-slate-600">
                        Pemeriksaan wajib dilakukan acak minimal
                        {{ sampleSize }} pasang per batch.
                    </p>
                </div>
            </section>
        </div>
    </RovingLayout>
</template>
