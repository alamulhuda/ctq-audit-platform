<script setup>
import RovingLayout from '@/Layouts/RovingLayout.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    models: { type: Array, default: () => [] },
    todayCount: { type: Number, default: 0 },
});

const page = usePage();
const user = computed(() => page.props.auth.user);
const success = computed(() => page.props.flash?.success);
</script>

<template>
    <Head title="Input RQC" />

    <RovingLayout>
        <div class="space-y-4">
            <div
                v-if="success"
                class="rounded-xl bg-green-50 px-4 py-3 text-sm font-medium text-green-800"
            >
                {{ success }}
            </div>

            <section class="rounded-2xl bg-white p-4 shadow-sm">
                <p class="text-sm text-gray-500">Halo, {{ user.name }}</p>
                <h1 class="mt-1 text-xl font-semibold text-gray-900">
                    Pilih model yang dicek
                </h1>
                <p class="mt-1 text-sm text-gray-600">
                    {{
                        todayCount > 0
                            ? `Anda sudah menginput ${todayCount} sesi hari ini.`
                            : 'Belum ada sesi yang diinput hari ini.'
                    }}
                </p>
            </section>

            <div v-if="models.length === 0" class="rounded-2xl bg-white p-6 text-center">
                <p class="font-medium text-gray-800">
                    Belum ada model dengan setup CTQ aktif.
                </p>
                <p class="mt-1 text-sm text-gray-500">
                    Hubungi admin untuk melengkapi setup model, area, dan defect.
                </p>
            </div>

            <ul v-else class="space-y-3">
                <li v-for="model in models" :key="model.id">
                    <Link
                        :href="route('rqc.input.create', model.id)"
                        class="flex items-center justify-between gap-3 rounded-2xl bg-white p-4 shadow-sm transition active:scale-[0.99] hover:shadow"
                    >
                        <div class="min-w-0">
                            <p class="truncate text-base font-semibold text-gray-900">
                                {{ model.name }}
                            </p>
                            <p class="mt-1 text-xs text-gray-500">
                                {{ model.processes_count }} proses ·
                                {{ model.purchase_orders_count }} PO
                            </p>
                        </div>
                        <span class="text-xl text-gray-300">›</span>
                    </Link>
                </li>
            </ul>
        </div>
    </RovingLayout>
</template>
