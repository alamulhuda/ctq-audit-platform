<script setup>
import VChart from 'vue-echarts';
import '@/Support/echarts';
import { computed } from 'vue';
import { formatPercent } from '@/Support/dashboard';

const props = defineProps({
    title: { type: String, required: true },
    value: { type: Number, default: null },
    subtitle: { type: String, default: '' },
    threshold: { type: Number, default: null },
    tone: { type: String, default: 'rqc' },
});

const hasValue = computed(() => props.value !== null && props.value !== undefined);

const color = computed(() => {
    if (!hasValue.value) {
        return '#9ca3af';
    }

    if (props.threshold !== null && props.value < 1 - props.threshold) {
        return '#dc2626';
    }

    return '#0057b8';
});

const option = computed(() => ({
    series: [
        {
            type: 'gauge',
            startAngle: 210,
            endAngle: -30,
            min: 0,
            max: 100,
            radius: '100%',
            center: ['50%', '62%'],
            progress: {
                show: true,
                width: 14,
                itemStyle: { color: color.value },
            },
            axisLine: {
                lineStyle: {
                    width: 14,
                    color: [[1, '#e5e7eb']],
                },
            },
            pointer: { show: false },
            axisTick: { show: false },
            splitLine: { show: false },
            axisLabel: { show: false },
            anchor: { show: false },
            detail: {
                valueAnimation: true,
                offsetCenter: [0, '0%'],
                fontSize: 28,
                fontWeight: 700,
                color: '#111827',
                formatter: (value) => `${Number(value).toFixed(1)}%`,
            },
            data: [
                {
                    value: hasValue.value
                        ? Number((props.value * 100).toFixed(1))
                        : 0,
                },
            ],
        },
    ],
}));
</script>

<template>
    <section class="rounded-2xl bg-white p-4 shadow-sm">
        <div class="flex items-start justify-between gap-2">
            <div>
                <h3 class="text-sm font-semibold text-gray-900">{{ title }}</h3>
                <p v-if="subtitle" class="mt-0.5 text-xs text-gray-500">
                    {{ subtitle }}
                </p>
            </div>
            <span
                v-if="hasValue"
                class="shrink-0 rounded-full bg-brand-50 px-2 py-0.5 text-xs font-medium text-brand-800"
            >
                {{ formatPercent(value) }}
            </span>
        </div>

        <div class="mt-1 h-36">
            <VChart
                v-if="hasValue"
                :option="option"
                autoresize
                class="h-full w-full"
            />
            <div
                v-else
                class="flex h-full items-center justify-center text-sm text-gray-400"
            >
                Belum ada data
            </div>
        </div>

        <p v-if="threshold !== null" class="mt-1 text-center text-xs text-gray-500">
            Batas defect {{ formatPercent(threshold, 0) }}
        </p>
        <slot />
    </section>
</template>
