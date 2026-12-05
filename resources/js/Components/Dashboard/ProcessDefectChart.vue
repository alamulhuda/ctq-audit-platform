<script setup>
import { chartTooltip } from '@/Support/echarts';
import { formatPercent, truncateLabel } from '@/Support/dashboard';
import VChart from 'vue-echarts';
import { computed } from 'vue';

const props = defineProps({
    items: { type: Array, required: true },
    focusId: { type: Number, default: null },
    dailyLimit: { type: Number, default: 0.2 },
    weeklyLimit: { type: Number, default: 0.05 },
    fill: { type: Boolean, default: false },
});

const emit = defineEmits(['select-item']);

// Bar digambar terbalik (ordered), jadi indeks klik mengikuti urutan itu.
function onChartClick(params) {
    // Klik pada nama proses (axis label) juga memfilter.
    const row =
        params?.componentType === 'yAxis'
            ? rows.value.find((item) => truncateLabel(item.name) === params.value)
            : [...rows.value].reverse()[params?.dataIndex];

    if (row?.id !== undefined && row?.id !== null) {
        emit('select-item', row.id);
    }
}

// Proses yang difokuskan tetap tampil walau defect rate-nya di luar 10 besar.
const rows = computed(() => {
    const visible = props.items.filter((item) => item.sample > 0);
    const top = visible.slice(0, 10);
    const focused = props.focusId
        ? visible.find((item) => item.id === props.focusId)
        : null;

    return focused && !top.includes(focused) ? [...top, focused] : top;
});

const option = computed(() => {
    const ordered = [...rows.value].reverse();
    const values = ordered.map((row) =>
        Number(((row.defect_rate ?? 0) * 100).toFixed(3)),
    );
    const weeklyPercent = Number((props.weeklyLimit * 100).toFixed(1));
    const dailyPercent = Number((props.dailyLimit * 100).toFixed(1));
    const max = Math.max(dailyPercent + 2.5, ...values, 5);
    const axisMax = Math.ceil(max * 2) / 2;

    return {
        grid: {
            left: 8,
            right: 48,
            top: 22,
            bottom: 22,
            // Mode auto membiarkan ECharts melebarkan ruang label tanpa
            // memotong teksnya di tepi kartu.
            outerBoundsContain: 'axisLabel',
        },
        tooltip: {
            ...chartTooltip(),
            trigger: 'axis',
            axisPointer: { type: 'none' },
            formatter: (params) => {
                const row = [...rows.value].reverse()[params?.[0]?.dataIndex];

                if (!row) {
                    return '';
                }

                return [
                    `<strong>${row.name}</strong>`,
                    `Defect rate: ${formatPercent(row.defect_rate, 2)}`,
                    `Defect / sampel: ${row.defect} / ${row.sample}`,
                    `<em>${props.focusId === row.id ? 'Klik lagi untuk melepas filter proses' : 'Klik untuk filter proses ini'}</em>`,
                ].join('<br/>');
            },
        },
        xAxis: {
            type: 'value',
            min: 0,
            max: axisMax,
            // Sedikit tick supaya angka sumbu tidak bertumpuk di kartu sempit.
            splitNumber: 2,
            axisLabel: {
                color: '#64748b',
                fontSize: 11,
                hideOverlap: true,
                formatter: '{value}%',
            },
            splitLine: { lineStyle: { color: '#eef2f7' } },
        },
        yAxis: {
            type: 'category',
            triggerEvent: true,
            data: ordered.map((row) => truncateLabel(row.name)),
            axisTick: { show: false },
            axisLine: { lineStyle: { color: '#e2e8f0' } },
            axisLabel: {
                color: '#334155',
                fontSize: 11,
            },
        },
        series: [
            {
                // Area klik transparan selebar baris, supaya baris 0% tetap bisa diklik.
                type: 'bar',
                barWidth: '100%',
                data: ordered.map(() => axisMax),
                itemStyle: { color: 'rgba(0,0,0,0)' },
                emphasis: { disabled: true },
                tooltip: { show: false },
                cursor: 'pointer',
                z: 1,
            },
            {
                type: 'bar',
                barWidth: 16,
                barGap: '-100%',
                z: 2,
                data: ordered.map((row, index) =>
                    props.focusId === row.id
                        ? {
                              value: values[index],
                              itemStyle: {
                                  color: '#7f1d1d',
                                  borderColor: '#1e3a8a',
                                  borderWidth: 2,
                              },
                          }
                        : values[index],
                ),
                itemStyle: { color: '#b91c1c', borderRadius: [0, 4, 4, 0] },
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
        :class="[fill ? 'h-full min-h-[120px] w-full' : '', 'cursor-pointer']"
        :style="fill ? undefined : { height: `${Math.max(200, rows.length * 34)}px` }"
    >
        <VChart :option="option" autoresize class="h-full w-full" @click="onChartClick" />
    </div>
    <div v-else class="flex h-full min-h-[120px] items-center justify-center text-sm text-slate-400">
        Belum ada proses aktif pada area ini.
    </div>
</template>
