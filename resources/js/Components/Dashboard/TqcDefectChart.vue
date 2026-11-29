<script setup>
import '@/Support/echarts';
import { formatNumber, formatPercent } from '@/Support/dashboard';
import VChart from 'vue-echarts';
import { computed } from 'vue';

const props = defineProps({
    defects: { type: Array, default: () => [] },
    threshold: { type: Number, default: 0.2 },
});

const rows = computed(() => props.defects ?? []);

const hasData = computed(() => rows.value.length > 0);

function shortName(name) {
    const text = String(name ?? '');

    return text.length > 18 ? `${text.slice(0, 17).trimEnd()}…` : text;
}

const option = computed(() => {
    const data = rows.value;
    const values = data.map((row) =>
        row.rate === null ? null : Number((row.rate * 100).toFixed(3)),
    );
    const thresholdPercent = Number((props.threshold * 100).toFixed(1));
    const highest = Math.max(...values.filter((value) => value !== null), 0);
    // Skala mengikuti ambang (mis. 20%) selama defect harian masih di bawahnya,
    // jadi garis DEFECT LIMIT duduk di batas atas seperti referensi.
    const max = Math.ceil(Math.max(thresholdPercent, highest) / 5) * 5;
    const rotate = data.length > 8 ? 45 : 0;

    return {
        grid: {
            left: 46,
            right: 18,
            top: 30,
            bottom: rotate ? 92 : 44,
            outerBoundsMode: 'same',
            outerBoundsContain: 'axisLabel',
        },
        tooltip: {
            trigger: 'axis',
            axisPointer: { type: 'shadow' },
            formatter: (params) => {
                const row = data[params?.[0]?.dataIndex];

                if (!row) {
                    return '';
                }

                return [
                    `<strong>${row.name}</strong>`,
                    `Defect rate: ${formatPercent(row.rate, 2)}`,
                    `Qty defect: ${formatNumber(row.qty)}`,
                ].join('<br/>');
            },
        },
        xAxis: {
            type: 'category',
            data: data.map((row) => shortName(row.name)),
            axisTick: { show: true, alignWithLabel: true, lineStyle: { color: '#dadce0' } },
            axisLine: { lineStyle: { color: '#dadce0' } },
            axisLabel: {
                color: '#5f6368',
                fontSize: 10,
                interval: 0,
                rotate,
                align: rotate ? 'right' : 'center',
                verticalAlign: rotate ? 'middle' : 'top',
            },
        },
        yAxis: {
            type: 'value',
            min: 0,
            max,
            interval: 5,
            axisLabel: {
                color: '#5f6368',
                fontSize: 10,
                formatter: '{value}%',
            },
            splitLine: { lineStyle: { color: '#eef2f7' } },
        },
        series: [
            {
                type: 'bar',
                data: values,
                barMaxWidth: 22,
                itemStyle: {
                    color: '#c0392b',
                    borderRadius: [2, 2, 0, 0],
                },
                label: {
                    show: true,
                    position: 'top',
                    color: '#c0392b',
                    fontSize: 9,
                    fontWeight: 600,
                    formatter: (params) =>
                        params.value === null
                            ? ''
                            : `${Number(params.value).toFixed(2).replace('.', ',')}%`,
                },
                labelLayout: {
                    moveOverlap: 'shiftY',
                    hideOverlap: false,
                },
                markLine: {
                    silent: true,
                    symbol: 'none',
                    lineStyle: { color: '#26c6da', type: 'dashed', width: 1.2 },
                    label: {
                        color: '#00838f',
                        backgroundColor: '#b2ebf2',
                        padding: [3, 6],
                        borderRadius: 2,
                        fontSize: 10,
                        fontWeight: 700,
                        formatter: `DEFECT LIMIT > ${thresholdPercent}%`,
                        position: 'insideStartTop',
                    },
                    data: [{ yAxis: thresholdPercent }],
                },
            },
        ],
    };
});
</script>

<template>
    <div class="flex h-full min-h-0 w-full flex-col">
        <div
            v-if="hasData"
            class="flex-none pt-0.5 text-center text-[13px] font-bold uppercase tracking-wide text-slate-800"
        >
            Defect CTQ
        </div>
        <div v-if="hasData" class="min-h-0 flex-1">
            <VChart :option="option" autoresize class="h-full w-full" />
        </div>
        <div
            v-else
            class="flex min-h-0 flex-1 items-center justify-center text-sm text-slate-400"
        >
            Belum ada defect TQC pada rentang ini.
        </div>
    </div>
</template>
