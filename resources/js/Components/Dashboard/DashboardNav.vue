<script setup>
import { Link } from '@inertiajs/vue3';
</script>

<template>
    <nav class="flex flex-wrap gap-2 text-sm font-medium">
        <Link
            :href="route('dashboard')"
            class="rounded-full px-3 py-1.5 transition"
            :class="
                route().current('dashboard')
                    ? 'bg-brand-600 text-white'
                    : 'bg-white text-gray-600 hover:bg-gray-100'
            "
        >
            Ringkasan
        </Link>
        <Link
            :href="route('dashboard.rqc')"
            class="rounded-full px-3 py-1.5 transition"
            :class="
                route().current('dashboard.rqc')
                    ? 'bg-brand-600 text-white'
                    : 'bg-white text-gray-600 hover:bg-gray-100'
            "
        >
            RQC
        </Link>
    </nav>
</template>
