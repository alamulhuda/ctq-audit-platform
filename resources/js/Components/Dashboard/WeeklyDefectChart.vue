<script setup>
import '@/Support/echarts';
import { formatPercent } from '@/Support/dashboard';
import VChart from 'vue-echarts';
import { computed } from 'vue';

const props = defineProps({
    series: { type: Array, required: true },
    threshold: { type: Number, default: 0.05 },
});

const hasData = computed(() => props.series.some((row) => row.combined_sample > 0));

const option = computed(() => {
    const rows = props.series;
    const values = rows.map((row) =>
        row.combined_defect_rate === null
            ? null
            : Number((row.combined_defect_rate * 100).toFixed(2)),
    );
    const thresholdPercent = Number((props.threshold * 100).toFixed(1));
    const max = Math.max(
        thresholdPercent * 1.25,
        ...values.filter((value) => value !== null),
        1,
    );

    return {
        grid: {
            left: 42,
            right: 18,
            top: 30,
            bottom: 44,
            outerBoundsMode: 'same',
            outerBoundsContain: 'axisLabel',
        },
        tooltip: {
            trigger: 'axis',
            axisPointer: { type: 'shadow' },
            formatter: (params) => {
                const row = rows[params?.[0]?.dataIndex];

                if (!row) {
                    return '';
                }

                return [
                    `<strong>${row.label} ${row.year}</strong>`,
                    `Defect rate: ${formatPercent(row.combined_defect_rate, 2)}`,
                    `RQC: ${formatPercent(row.rqc_rate, 2)} · TQC: ${formatPercent(row.tqc_rate, 2)}`,
                    `Defect / sampel: ${row.combined_defect} / ${row.combined_sample}`,
                ].join('<br/>');
            },
        },
        xAxis: {
            type: 'category',
            data: rows.map((row) => `${row.label}\n${row.year}`),
            axisTick: { show: false },
            axisLine: { lineStyle: { color: '#cbd5e1' } },
            axisLabel: { color: '#475569', fontSize: 10 },
        },
        yAxis: {
            type: 'value',
            min: 0,
            max: Math.ceil(max * 1.15 * 10) / 10,
            axisLabel: {
                color: '#475569',
                fontSize: 11,
                formatter: '{value}%',
            },
            splitLine: { lineStyle: { color: '#eef2f7' } },
        },
        series: [
            {
                type: 'bar',
                barMaxWidth: 46,
                data: values,
                itemStyle: {
                    color: '#b91c1c',
                    borderRadius: [3, 3, 0, 0],
                },
                label: {
                    show: true,
                    position: 'top',
                    color: '#7f1d1d',
                    fontSize: 11,
                    fontWeight: 700,
                    formatter: (params) =>
                        params.value === null
                            ? ''
                            : `${Number(params.value).toFixed(2)}%`,
                },
                markLine: {
                    silent: true,
                    symbol: 'none',
                    lineStyle: { color: '#dc2626', type: 'dashed', width: 1.5 },
                    label: {
                        color: '#dc2626',
                        fontSize: 11,
                        fontWeight: 700,
                        formatter: `WEEKLY DEFECT LIMIT >${thresholdPercent}%`,
                        position: 'insideEndTop',
                    },
                    data: [{ yAxis: thresholdPercent }],
                },
            },
        ],
    };
});
</script>

<template>
    <div class="flex h-full min-h-0 flex-col">
        <div class="mb-1 flex flex-none items-center gap-2 text-[11px] font-semibold text-slate-600">
            <span class="h-2.5 w-3 rounded-sm bg-[#b91c1c]" /> WEEKLY DEFECT RATE
        </div>
        <div v-if="hasData" class="min-h-0 flex-1">
            <VChart :option="option" autoresize class="h-full w-full" />
        </div>
        <div v-else class="flex min-h-0 flex-1 items-center justify-center text-sm text-slate-400">
            Belum ada data mingguan.
        </div>
    </div>
</template>
