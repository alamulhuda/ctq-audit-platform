<script setup>
import RovingLayout from '@/Layouts/RovingLayout.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    sessions: { type: Object, required: true },
});

const page = usePage();
const success = computed(() => page.props.flash?.success);

function formatPercent(value) {
    return `${(Number(value) * 100).toFixed(1)}%`;
}
</script>

<template>
    <Head title="Riwayat RQC" />

    <RovingLayout>
        <div class="space-y-4">
            <div
                v-if="success"
                class="rounded-xl bg-green-50 px-4 py-3 text-sm font-medium text-green-800"
            >
                {{ success }}
            </div>

            <div class="flex items-center justify-between">
                <h1 class="text-xl font-semibold text-gray-900">Riwayat input</h1>
                <Link
                    :href="route('rqc.index')"
                    class="inline-flex items-center gap-1.5 rounded-xl bg-brand-600 px-3.5 py-2 text-sm font-semibold text-white shadow-sm active:bg-brand-800"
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
                            d="M12 4.5v15m7.5-7.5h-15"
                        />
                    </svg>
                    Input baru
                </Link>
            </div>

            <div
                v-if="sessions.data.length === 0"
                class="rounded-2xl bg-white p-6 text-center shadow-sm"
            >
                <p class="font-medium text-gray-800">Belum ada riwayat.</p>
                <p class="mt-1 text-sm text-gray-500">
                    Sesi yang Anda input akan muncul di sini.
                </p>
            </div>

            <ul v-else class="space-y-3">
                <li
                    v-for="session in sessions.data"
                    :key="session.id"
                    class="rounded-2xl bg-white p-4 shadow-sm"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="truncate text-base font-semibold text-gray-900">
                                {{ session.model }}
                            </p>
                            <p class="mt-0.5 text-xs text-gray-500">
                                {{ session.inspected_date }} ·
                                {{ session.checking_time === 'MORNING' ? 'Pagi' : 'Sore' }} ·
                                {{ session.cell }} · {{ session.area }}
                            </p>
                            <p class="mt-1 text-xs text-gray-500">
                                PO {{ session.po_number }}
                                <span v-if="session.article">· {{ session.article }}</span>
                            </p>
                        </div>
                        <span
                            class="shrink-0 rounded-full px-2 py-1 text-xs font-medium"
                            :class="
                                session.defect_rate >= 0.2
                                    ? 'bg-red-50 text-red-700'
                                    : 'bg-green-50 text-green-700'
                            "
                        >
                            {{ formatPercent(session.defect_rate) }}
                        </span>
                    </div>

                    <dl class="mt-3 grid grid-cols-3 gap-2 border-t border-gray-100 pt-3 text-center">
                        <div>
                            <dt class="text-xs text-gray-500">Proses</dt>
                            <dd class="text-sm font-semibold text-gray-900">
                                {{ session.processes_count }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-gray-500">Defect</dt>
                            <dd class="text-sm font-semibold text-gray-900">
                                {{ session.total_defect }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-gray-500">Pass rate</dt>
                            <dd class="text-sm font-semibold text-gray-900">
                                {{ formatPercent(session.pass_rate) }}
                            </dd>
                        </div>
                    </dl>
                </li>
            </ul>

            <div v-if="sessions.links.length > 3" class="flex flex-wrap gap-2">
                <component
                    :is="link.url ? Link : 'span'"
                    v-for="link in sessions.links"
                    :key="link.label"
                    :href="link.url"
                    class="rounded-lg px-3 py-2 text-sm"
                    :class="
                        link.active
                            ? 'bg-brand-700 font-semibold text-white'
                            : link.url
                              ? 'bg-white text-gray-700 shadow-sm'
                              : 'cursor-default bg-gray-100 text-gray-400'
                    "
                >
                    <span v-html="link.label" />
                </component>
            </div>
        </div>
    </RovingLayout>
</template>
