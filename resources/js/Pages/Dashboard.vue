<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, usePage } from '@inertiajs/vue3';

const page = usePage();
</script>

<template>
    <Head title="Dashboard" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800">
                Dashboard CTQ Audit
            </h2>
        </template>

        <div class="py-12">
            <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
                <div class="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                    <div class="p-6 text-gray-900">
                        <p class="text-lg font-semibold">
                            Selamat datang, {{ page.props.auth.user.name }}
                        </p>
                        <p class="mt-1 text-sm text-gray-600">
                            Masuk sebagai
                            <span class="font-medium">
                                {{ page.props.auth.user.role }}
                            </span>
                            . Grafik RQC, TQC, dan gabungan akan tampil di
                            halaman ini.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
