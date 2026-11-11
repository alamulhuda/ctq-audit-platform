<script setup>
import UserAvatar from '@/Components/UserAvatar.vue';
import RovingLayout from '@/Layouts/RovingLayout.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    models: { type: Array, default: () => [] },
    hasAssignments: { type: Boolean, default: true },
    todayCount: { type: Number, default: 0 },
});

const page = usePage();
const user = computed(() => page.props.auth.user);
const success = computed(() => page.props.flash?.success);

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
</script>

<template>
    <Head title="Input RQC" />

    <RovingLayout>
        <div class="space-y-5">
            <div
                v-if="success"
                class="flex items-start gap-2 rounded-xl bg-green-50 px-4 py-3 text-sm font-medium text-green-800"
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
                class="relative overflow-hidden rounded-2xl bg-white p-4 shadow-sm ring-1 ring-gray-200/60"
            >
                <div
                    class="pointer-events-none absolute -right-10 -top-14 h-36 w-36 rounded-full bg-gradient-to-br from-brand-100/80 to-brand-50/20"
                />

                <div class="relative flex items-center gap-3">
                    <UserAvatar :name="user.name" size="lg" />

                    <div class="min-w-0 flex-1">
                        <p class="text-xs font-medium text-gray-500">
                            {{ greeting }},
                        </p>
                        <h1 class="truncate text-lg font-semibold text-gray-900">
                            {{ user.name }}
                        </h1>
                        <p class="mt-1 flex items-center gap-1 text-xs text-gray-500">
                            <svg
                                class="h-3.5 w-3.5"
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
                        class="shrink-0 rounded-2xl bg-brand-50 px-3 py-2 text-center ring-1 ring-inset ring-brand-100"
                    >
                        <p class="text-xl font-semibold leading-none text-brand-800">
                            {{ todayCount }}
                        </p>
                        <p
                            class="mt-1 text-[10px] font-medium uppercase tracking-wide text-brand-700"
                        >
                            sesi hari ini
                        </p>
                    </div>
                </div>
            </section>

            <section>
                <div class="mb-2 flex items-end justify-between px-1">
                    <div>
                        <h2 class="text-sm font-semibold text-gray-900">
                            Pilih model
                        </h2>
                        <p class="text-xs text-gray-500">
                            Model dengan setup CTQ aktif.
                        </p>
                    </div>
                    <span
                        v-if="models.length"
                        class="rounded-full bg-white px-2.5 py-1 text-xs font-medium text-gray-600 shadow-sm"
                    >
                        {{ models.length }} model
                    </span>
                </div>

                <div
                    v-if="models.length === 0"
                    class="rounded-2xl border border-dashed border-gray-300 bg-white/60 p-8 text-center"
                >
                    <span
                        class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-gray-100"
                    >
                        <svg
                            class="h-6 w-6 text-gray-400"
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
                    <p class="mt-3 font-medium text-gray-800">
                        {{
                            hasAssignments
                                ? 'Belum ada model dengan setup CTQ aktif.'
                                : 'Belum ada model yang ditugaskan untuk Anda.'
                        }}
                    </p>
                    <p class="mt-1 text-sm text-gray-500">
                        {{
                            hasAssignments
                                ? 'Hubungi admin untuk melengkapi setup model, area, dan defect.'
                                : 'Hubungi admin agar model tugas Anda diatur.'
                        }}
                    </p>
                </div>

                <ul v-else class="space-y-2.5">
                    <li v-for="model in models" :key="model.id">
                        <Link
                            :href="route('rqc.input.create', model.id)"
                            class="group flex items-center gap-3 rounded-2xl bg-white p-3.5 shadow-sm ring-1 ring-gray-200/60 transition hover:ring-brand-300 active:bg-gray-50"
                        >
                            <span
                                class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-700 ring-1 ring-inset ring-brand-100"
                            >
                                <svg
                                    class="h-5 w-5"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke-width="1.6"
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
                                <p class="truncate text-base font-semibold text-gray-900">
                                    {{ model.name }}
                                </p>
                                <p
                                    class="mt-0.5 flex items-center gap-1 text-xs text-gray-500"
                                >
                                    <span>{{ model.processes_count }} proses</span>
                                    <span class="text-gray-300">·</span>
                                    <span>{{ model.purchase_orders_count }} PO</span>
                                </p>
                            </div>

                            <span
                                class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-gray-300 transition group-hover:bg-brand-50 group-hover:text-brand-600"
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
        </div>
    </RovingLayout>
</template>
