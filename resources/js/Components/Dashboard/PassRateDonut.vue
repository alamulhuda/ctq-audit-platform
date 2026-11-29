<script setup>
import { formatPercent } from '@/Support/dashboard';
import { computed } from 'vue';

const props = defineProps({
    value: { type: Number, default: null },
    tone: { type: String, default: 'green' },
    label: { type: String, default: '' },
    diameter: { type: String, default: 'clamp(110px, 20vh, 220px)' },
});

const percent = computed(() => {
    if (props.value === null || props.value === undefined) {
        return 0;
    }

    return Math.min(100, Math.max(0, Number(props.value) * 100));
});

const color = computed(() =>
    props.tone === 'orange' ? '#f59e0b' : props.tone === 'red' ? '#dc2626' : '#22c55e',
);

const ringStyle = computed(() => ({
    width: props.diameter,
    height: props.diameter,
    background: `conic-gradient(${color.value} ${percent.value}%, #e2e8f0 ${percent.value}% 100%)`,
}));
</script>

<template>
    <div class="flex min-h-0 flex-1 flex-col items-center justify-center">
        <div
            class="relative flex shrink-0 items-center justify-center rounded-full"
            :style="ringStyle"
        >
            <div
                class="flex h-[76%] w-[76%] items-center justify-center rounded-full bg-white"
            >
                <span
                    class="text-[clamp(1.25rem,3.2vh,3rem)] font-black tracking-tight"
                    :style="{ color }"
                >
                    {{ value === null ? '—' : formatPercent(value, 2) }}
                </span>
            </div>
        </div>
        <p
            v-if="label"
            class="mt-1 text-center text-[10px] font-semibold uppercase tracking-wide text-slate-500"
        >
            {{ label }}
        </p>
    </div>
</template>
