<script setup>
defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: '' },
    empty: { type: Boolean, default: false },
    emptyText: { type: String, default: 'Belum ada data pada rentang ini.' },
});
</script>

<template>
    <section class="rounded-2xl bg-white p-4 shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <div>
                <h3 class="text-sm font-semibold text-gray-900">{{ title }}</h3>
                <p v-if="subtitle" class="mt-0.5 text-xs text-gray-500">
                    {{ subtitle }}
                </p>
            </div>
            <slot name="actions" />
        </div>

        <div v-if="empty" class="py-10 text-center text-sm text-gray-400">
            {{ emptyText }}
        </div>
        <div v-else class="mt-3">
            <slot />
        </div>
    </section>
</template>
