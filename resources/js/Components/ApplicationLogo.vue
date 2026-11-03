<script setup>
defineProps({
    markClass: {
        type: String,
        default: 'bg-brand-600',
    },
});
</script>

<template>
    <span class="inline-flex items-center gap-2 leading-none">
        <span
            class="rounded-md px-1.5 py-1 text-xs font-bold tracking-wide text-white"
            :class="markClass"
        >
            CTQ
        </span>
        <span
            class="text-sm font-semibold uppercase tracking-[0.2em] text-gray-600"
        >
            Audit
        </span>
    </span>
</template>
