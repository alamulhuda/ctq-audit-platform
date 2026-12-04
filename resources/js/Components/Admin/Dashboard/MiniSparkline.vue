<script setup>
import { computed } from 'vue';

const props = defineProps({
    data: { type: Array, default: () => [] },
    color: { type: String, default: '#0057b8' },
});

const points = computed(() => {
    const vals = props.data.map((v) => Number(v ?? 0));
    if (vals.length < 2) return '';
    const max = Math.max(...vals, 1);
    const min = Math.min(...vals, 0);
    const span = max - min || 1;
    const width = 96;
    const height = 28;
    const pad = 2;

    return vals
        .map((v, i) => {
            const x = (i / (vals.length - 1)) * width;
            const y = height - pad - ((v - min) / span) * (height - pad * 2);
            return `${x.toFixed(1)},${y.toFixed(1)}`;
        })
        .join(' ');
});
</script>

<template>
    <svg v-if="points" viewBox="0 0 96 28" class="h-7 w-24 shrink-0 overflow-visible" aria-hidden="true">
        <polyline
            fill="none"
            :stroke="color"
            stroke-width="1.8"
            stroke-linecap="round"
            stroke-linejoin="round"
            :points="points"
        />
    </svg>
</template>
