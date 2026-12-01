<script setup>
import { formatPercent } from '@/Support/dashboard';
import { chartTooltip } from '@/Support/echarts';
import VChart from 'vue-echarts';
import { computed } from 'vue';

const props = defineProps({
    series: { type: Array, required: true },
    threshold: { type: Number, required: true },
});

const hasData = computed(() => props.series.some((row) => row.sample > 0));

const data = computed(() =>
    props.series.map((row) => ({
        value:
            row.defect_rate === null
                ? null
                : Number((row.defect_rate * 100).toFixed(2)),
        defect: row.defect,
        sample: row.sample,
        sessions: row.sessions,
        label: row.label,
    })),
);

const option = computed(() => ({
    grid: {
        left: 8,
        right: 16,
        top: 24,
        bottom: 8,
        outerBoundsMode: 'same',
        outerBoundsContain: 'axisLabel',
    },
    tooltip: {
        ...chartTooltip(),
        trigger: 'axis',
        axisPointer: { type: 'line', lineStyle: { type: 'dashed' } },
        formatter: (params) => {
            const row = params?.[0]?.data;

            if (!row) {
                return '';
            }

            if (row.value === null) {
                return `${row.label}<br/>Belum ada sesi`;
            }

            return [
                `<strong>${row.label}</strong>`,
                `Defect rate: ${Number(row.value).toFixed(1)}%`,
                `Defect / sampel: ${row.defect} / ${row.sample}`,
                `Sesi: ${row.sessions}`,
            ].join('<br/>');
        },
    },
    xAxis: {
        type: 'category',
        data: props.series.map((row) => row.label),
        axisTick: { show: false },
        axisLine: { lineStyle: { color: '#e5e7eb' } },
        axisLabel: {
            color: '#6b7280',
            fontSize: 10,
            rotate: props.series.length > 12 ? 45 : 0,
        },
    },
    yAxis: {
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
    series: [
        {
            name: 'Defect rate RQC',
            type: 'line',
            data: data.value,
            connectNulls: false,
            symbol: 'circle',
            symbolSize: 6,
            lineStyle: { width: 2, color: '#0057b8' },
            itemStyle: { color: '#0057b8' },
            areaStyle: { color: 'rgba(0, 87, 184, 0.08)' },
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
                data: [{ yAxis: props.threshold * 100 }],
            },
        },
    ],
}));
</script>

<template>
    <div v-if="hasData" class="h-72">
        <VChart :option="option" autoresize class="h-full w-full" />
    </div>
    <div v-else class="py-10 text-center text-sm text-gray-400">
        Belum ada sesi RQC pada rentang ini.
    </div>
</template>
