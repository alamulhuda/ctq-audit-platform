<script setup>
import '@/Support/echarts';
import { formatPercent } from '@/Support/dashboard';
import VChart from 'vue-echarts';
import { computed } from 'vue';

const props = defineProps({
    items: { type: Array, required: true },
    dailyLimit: { type: Number, default: 0.2 },
    weeklyLimit: { type: Number, default: 0.05 },
    fill: { type: Boolean, default: false },
});

const rows = computed(() => props.items.filter((item) => item.sample > 0).slice(0, 10));

const option = computed(() => {
    const data = rows.value.map((row) => Number(((row.defect_rate ?? 0) * 100).toFixed(3)));
    const weeklyPercent = Number((props.weeklyLimit * 100).toFixed(1));
    const dailyPercent = Number((props.dailyLimit * 100).toFixed(1));
    const max = Math.max(dailyPercent + 2.5, ...data, 5);

    return {
        grid: {
            left: 8,
            right: 48,
            top: 22,
            bottom: 22,
            outerBoundsMode: 'same',
            outerBoundsContain: 'axisLabel',
        },
        tooltip: {
            trigger: 'axis',
            axisPointer: { type: 'shadow' },
            formatter: (params) => {
                const row = [...rows.value].reverse()[params?.[0]?.dataIndex];

                if (!row) {
                    return '';
                }

                return [
                    `<strong>${row.name}</strong>`,
                    `Defect rate: ${formatPercent(row.defect_rate, 2)}`,
                    `Defect / sampel: ${row.defect} / ${row.sample}`,
                ].join('<br/>');
            },
        },
        xAxis: {
            type: 'value',
            min: 0,
            max: Math.ceil(max * 2) / 2,
            axisLabel: {
                color: '#64748b',
                fontSize: 11,
                formatter: '{value}%',
            },
            splitLine: { lineStyle: { color: '#eef2f7' } },
        },
        yAxis: {
            type: 'category',
            data: [...rows.value].reverse().map((row) => row.name),
            axisTick: { show: false },
            axisLine: { lineStyle: { color: '#e2e8f0' } },
            axisLabel: {
                color: '#334155',
                fontSize: 11,
                width: 170,
                overflow: 'truncate',
            },
        },
        series: [
            {
                type: 'bar',
                barMaxWidth: 20,
                data: [...data].reverse(),
                itemStyle: { color: '#b91c1c', borderRadius: [0, 3, 3, 0] },
                label: {
                    show: true,
                    position: 'right',
                    color: '#334155',
                    fontSize: 11,
                    formatter: (params) =>
                        `${Number(params.value).toFixed(2)}%`,
                },
                markLine: {
                    silent: true,
                    symbol: 'none',
                    data: [
                        {
                            xAxis: weeklyPercent,
                            lineStyle: { color: '#16a34a', type: 'dashed', width: 1.5 },
                            label: {
                                color: '#15803d',
                                fontSize: 11,
                                fontWeight: 700,
                                formatter: `WEEKLY LIMIT ${weeklyPercent}%`,
                                position: 'insideEndTop',
                                rotate: 90,
                            },
                        },
                        {
                            xAxis: dailyPercent,
                            lineStyle: { color: '#0ea5e9', type: 'dashed', width: 1.5 },
                            label: {
                                color: '#0369a1',
                                fontSize: 11,
                                fontWeight: 700,
                                formatter: `DAILY LIMIT ${dailyPercent}%`,
                                position: 'insideEndTop',
                                rotate: 90,
                            },
                        },
                    ],
                },
            },
        ],
    };
});
</script>

<template>
    <div
        v-if="rows.length > 0"
        :class="fill ? 'h-full min-h-[120px] w-full' : ''"
        :style="fill ? undefined : { height: `${Math.max(200, rows.length * 34)}px` }"
    >
        <VChart :option="option" autoresize class="h-full w-full" />
    </div>
    <div v-else class="flex h-full min-h-[120px] items-center justify-center text-sm text-slate-400">
        Belum ada proses aktif pada area ini.
    </div>
</template>
