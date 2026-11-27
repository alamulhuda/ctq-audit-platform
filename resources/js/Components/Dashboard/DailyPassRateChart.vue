<script setup>
import '@/Support/echarts';
import { formatPercent } from '@/Support/dashboard';
import VChart from 'vue-echarts';
import { computed } from 'vue';

const props = defineProps({
    series: { type: Array, required: true },
    threshold: { type: Number, default: 0.2 },
});

// Hanya tanggal yang punya sampel RQC atau TQC yang ditampilkan. Tanggal
// tanpa produksi tidak boleh menjadi titik 0% karena mengubah tren.
const visibleRows = computed(() =>
    props.series.filter((row) => Number(row.combined_sample ?? 0) > 0),
);

const hasData = computed(() => visibleRows.value.length > 0);

const option = computed(() => {
    const rows = visibleRows.value;
    const labels = rows.map((row) => `${row.label}\n${row.year}`);
    const passRate = rows.map((row) =>
        row.combined_pass_rate === null
            ? null
            : Number((row.combined_pass_rate * 100).toFixed(3)),
    );
    const rqcRate = rows.map((row) =>
        row.rqc_rate === null ? null : Number((row.rqc_rate * 100).toFixed(3)),
    );
    const tqcRate = rows.map((row) =>
        row.tqc_rate === null ? null : Number((row.tqc_rate * 100).toFixed(3)),
    );
    const thresholdPercent = Number((props.threshold * 100).toFixed(1));
    const defectMax = Math.max(
        thresholdPercent * 1.4,
        ...rqcRate.filter((value) => value !== null),
        ...tqcRate.filter((value) => value !== null),
        5,
    );
    const rightMax = Math.ceil(defectMax / 10) * 10;

    return {
        grid: {
            left: 46,
            right: 52,
            top: 30,
            bottom: rows.length > 15 ? 58 : 34,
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
                    `Pass rate: ${formatPercent(row.combined_pass_rate, 2)}`,
                    `Defect RQC: ${formatPercent(row.rqc_rate, 2)}`,
                    `Defect TQC: ${formatPercent(row.tqc_rate, 2)}`,
                    `Defect / sampel: ${row.combined_defect} / ${row.combined_sample}`,
                ].join('<br/>');
            },
        },
        xAxis: {
            type: 'category',
            data: labels,
            axisTick: { show: false },
            axisLine: { lineStyle: { color: '#cbd5e1' } },
            axisLabel: {
                color: '#475569',
                fontSize: 11,
                interval: 'auto',
                rotate: rows.length > 15 ? 45 : 0,
            },
        },
        yAxis: [
            {
                type: 'value',
                name: 'PASS RATE',
                nameTextStyle: { color: '#475569', fontSize: 11, align: 'left' },
                min: 0,
                max: 100,
                axisLabel: {
                    color: '#475569',
                    fontSize: 11,
                    formatter: '{value}%',
                },
                splitLine: { lineStyle: { color: '#eef2f7' } },
            },
            {
                type: 'value',
                name: 'AVG DEFECT R..',
                nameTextStyle: { color: '#475569', fontSize: 11, align: 'right' },
                min: 0,
                max: rightMax,
                axisLabel: {
                    color: '#475569',
                    fontSize: 11,
                    formatter: '{value}%',
                },
                splitLine: { show: false },
            },
        ],
        series: [
            {
                name: 'PASS RATE',
                type: 'line',
                yAxisIndex: 0,
                data: passRate,
                connectNulls: false,
                symbol: 'circle',
                symbolSize: 4,
                lineStyle: { width: 2, color: '#2563eb' },
                itemStyle: { color: '#2563eb' },
                label: {
                    show: rows.length <= 20,
                    position: 'top',
                    color: '#1d4ed8',
                    fontSize: 11,
                    formatter: (params) =>
                        params.value === null
                            ? ''
                            : `${Number(params.value).toFixed(2)}%`,
                },
            },
            {
                name: 'DEFECT RATE RQC',
                type: 'bar',
                yAxisIndex: 1,
                data: rqcRate,
                barMaxWidth: 10,
                itemStyle: {
                    color: '#f59e0b',
                    borderRadius: [3, 3, 0, 0],
                },
                label: {
                    show: rows.length <= 20,
                    position: 'top',
                    color: '#b45309',
                    fontSize: 11,
                    formatter: (params) =>
                        params.value === null
                            ? ''
                            : `${Number(params.value).toFixed(2)}%`,
                },
            },
            {
                name: 'DEFECT RATE TQC',
                type: 'bar',
                yAxisIndex: 1,
                data: tqcRate,
                barMaxWidth: 10,
                itemStyle: {
                    color: '#b91c1c',
                    borderRadius: [3, 3, 0, 0],
                },
                label: {
                    show: rows.length <= 20,
                    position: 'top',
                    color: '#991b1b',
                    fontSize: 11,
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
                        formatter: `DAILY DEFECT LIMIT >${thresholdPercent}%`,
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
        <div class="mb-1 flex flex-none flex-wrap items-center gap-4 text-[11px] font-semibold text-slate-600">
            <span class="inline-flex items-center gap-1.5">
                <span class="h-0.5 w-5 bg-[#2563eb]" /> PASS RATE
            </span>
            <span class="inline-flex items-center gap-1.5">
                <span class="h-2.5 w-3 rounded-sm bg-[#f59e0b]" /> DEFECT RATE RQC
            </span>
            <span class="inline-flex items-center gap-1.5">
                <span class="h-2.5 w-3 rounded-sm bg-[#b91c1c]" /> DEFECT RATE TQC
            </span>
        </div>

        <div v-if="hasData" class="min-h-0 flex-1">
            <VChart :option="option" autoresize class="h-full w-full" />
        </div>
        <div v-else class="flex min-h-0 flex-1 items-center justify-center text-sm text-slate-400">
            Belum ada data RQC/TQC pada rentang ini.
        </div>
    </div>
</template>
