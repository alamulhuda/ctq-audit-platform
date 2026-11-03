<script setup>
import { computed } from 'vue';

const props = defineProps({
    name: { type: String, default: '' },
    size: { type: String, default: 'md' },
});

const initials = computed(() => {
    const words = String(props.name).trim().split(/\s+/).filter(Boolean);

    if (words.length === 0) {
        return '?';
    }

    return words
        .slice(0, 2)
        .map((word) => word[0].toUpperCase())
        .join('');
});

const sizeClass = computed(
    () =>
        ({
            sm: 'h-8 w-8 text-xs',
            md: 'h-10 w-10 text-sm',
            lg: 'h-12 w-12 text-base',
        })[props.size] ?? 'h-10 w-10 text-sm',
);
</script>

<template>
    <span
        class="inline-flex shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-brand-100 to-brand-200 font-semibold tracking-wide text-brand-800 ring-1 ring-inset ring-brand-300/50"
        :class="sizeClass"
        aria-hidden="true"
    >
        {{ initials }}
    </span>
</template>
