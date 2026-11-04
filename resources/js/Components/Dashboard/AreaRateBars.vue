<script setup>
import { formatPercent } from '@/Support/dashboard';
import '@/Support/echarts';
import VChart from 'vue-echarts';
import { computed } from 'vue';

const props = defineProps({
    items: { type: Array, required: true },
    threshold: { type: Number, required: true },
});

const emit = defineEmits(['select']);

const rows = computed(() =>
    [...props.items].sort(
        (a, b) => (b.defect_rate ?? -1) - (a.defect_rate ?? -1),
    ),
);

const option = computed(() => ({
    grid: {
        left: 8,
        right: 24,
        top: 8,
        bottom: 8,
        outerBoundsMode: 'same',
        outerBoundsContain: 'axisLabel',
    },
    tooltip: {
        trigger: 'axis',
        axisPointer: { type: 'shadow' },
        formatter: (params) => {
            const row = rows.value[params?.[0]?.dataIndex];

            if (!row) {
                return '';
            }

            return [
                `<strong>${row.name}</strong>`,
                `Defect rate: ${formatPercent(row.defect_rate)}`,
                `Defect / sampel: ${row.defect} / ${row.sample}`,
                `Sesi: ${row.sessions}`,
            ].join('<br/>');
        },
    },
    xAxis: {
        type: 'value',
        min: 0,
        max: (value) =>
            Math.max(
                Math.ceil(value.max * 1.15),
                Math.ceil(props.threshold * 100 * 1.25),
                5,
            ),
        axisLabel: {
            color: '#6b7280',
            fontSize: 10,
            formatter: '{value}%',
        },
        splitLine: { lineStyle: { color: '#f3f4f6' } },
    },
    yAxis: {
        type: 'category',
        data: rows.value.map((row) => row.name),
        axisTick: { show: false },
        axisLine: { lineStyle: { color: '#e5e7eb' } },
        axisLabel: { color: '#374151', fontSize: 11 },
    },
    series: [
        {
            type: 'bar',
            barMaxWidth: 22,
            data: rows.value.map((row) => ({
                value:
                    row.defect_rate === null
                        ? 0
                        : Number((row.defect_rate * 100).toFixed(2)),
                itemStyle: {
                    color: row.over_threshold ? '#dc2626' : '#0057b8',
                    borderRadius: [0, 4, 4, 0],
                },
            })),
            markLine: {
                silent: true,
                symbol: 'none',
                lineStyle: { color: '#dc2626', type: 'dashed', width: 1 },
                label: {
                    color: '#dc2626',
                    fontSize: 10,
                    formatter: `Batas ${formatPercent(props.threshold, 0)}`,
                    position: 'insideEndTop',
                },
                data: [{ xAxis: props.threshold * 100 }],
            },
        },
    ],
}));

function onClick(params) {
    const row = rows.value[params?.dataIndex];

    if (row) {
        emit('select', row);
    }
}
</script>

<template>
    <div :style="{ height: `${Math.max(180, rows.length * 38)}px` }">
        <VChart
            :option="option"
            autoresize
            class="h-full w-full cursor-pointer"
            @click="onClick"
        />
    </div>
</template>
