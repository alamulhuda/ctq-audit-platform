<script setup>
import '@/Support/echarts';
import { formatPercent } from '@/Support/dashboard';
import VChart from 'vue-echarts';
import { computed } from 'vue';

const props = defineProps({
    items: { type: Array, required: true },
    color: { type: String, default: '#b91c1c' },
    mode: { type: String, default: 'percent' },
    max: { type: Number, default: null },
    limit: { type: Number, default: null },
    fill: { type: Boolean, default: false },
});

const rows = computed(() =>
    props.items.map((item) => ({
        ...item,
        value: item.value === null || item.value === undefined ? 0 : item.value,
    })),
);

const option = computed(() => {
    const isCount = props.mode === 'count';
    const data = rows.value.map((row) => (isCount ? row.value : row.value * 100));

    return {
        grid: {
            left: 8,
            right: 54,
            top: 4,
            bottom: 20,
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

                return isCount
                    ? `<strong>${row.name}</strong><br/>Qty: ${row.value}`
                    : `<strong>${row.name}</strong><br/>Rate: ${formatPercent(row.value, 2)}<br/>Defect / sampel: ${row.defect ?? '—'} / ${row.sample ?? '—'}`;
            },
        },
        xAxis: {
            type: 'value',
            min: 0,
            max: props.max ?? undefined,
            minInterval: isCount ? 1 : undefined,
            axisLabel: {
                color: '#64748b',
                fontSize: 11,
                formatter: isCount ? '{value}' : '{value}%',
            },
            splitLine: { lineStyle: { color: '#eef2f7' } },
        },
        yAxis: {
            type: 'category',
            inverse: true,
            data: rows.value.map((row) => row.name),
            axisTick: { show: false },
            axisLine: { lineStyle: { color: '#e2e8f0' } },
            axisLabel: {
                color: '#334155',
                fontSize: 11,
                width: 150,
                overflow: 'truncate',
            },
        },
        series: [
            {
                type: 'bar',
                barMaxWidth: 18,
                data,
                itemStyle: { color: props.color, borderRadius: [0, 3, 3, 0] },
                label: {
                    show: true,
                    position: 'right',
                    color: '#334155',
                    fontSize: 11,
                    fontWeight: 700,
                    formatter: (params) => {
                        const row = rows.value[params.dataIndex];

                        if (!row) {
                            return '';
                        }

                        return isCount ? `${row.value}` : formatPercent(row.value, 2);
                    },
                },
            },
        ],
    };
});
</script>

<template>
    <div
        :class="fill ? 'h-full min-h-[80px] w-full' : ''"
        :style="fill ? undefined : { height: `${Math.max(150, items.length * 34)}px` }"
    >
        <VChart :option="option" autoresize class="h-full w-full" />
    </div>
</template>
