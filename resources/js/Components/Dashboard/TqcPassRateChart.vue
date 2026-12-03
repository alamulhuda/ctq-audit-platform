<script setup>
import { chartTooltip } from '@/Support/echarts';
import { formatNumber, formatPercent } from '@/Support/dashboard';
import VChart from 'vue-echarts';
import { computed } from 'vue';

const props = defineProps({
    series: { type: Array, required: true },
    selectedDate: { type: String, default: null },
    // Lebar minimum per tanggal; chart bisa digeser horizontal kalau tidak muat.
    pointWidth: { type: Number, default: 32 },
});

const emit = defineEmits(['select-date']);

// Klik titik memfilter dashboard ke tanggal tersebut; klik tanggal yang sama
// melepas filter.
function onChartClick(params) {
    // Klik pada label tanggal juga memfilter, bukan hanya titiknya.
    const row =
        params?.componentType === 'xAxis'
            ? rows.value.find(
                  (item) =>
                      `${item.label} ${item.year}` ===
                      String(params.value).replace(/\s+/g, ' ').trim(),
              )
            : rows.value[params?.dataIndex];

    if (row?.start) {
        emit('select-date', String(row.start));
    }
}

// Hanya tanggal yang benar-benar berproduksi (ada sampel kalender).
const rows = computed(() =>
    props.series.filter((row) => Number(row.sample ?? 0) > 0),
);

const hasData = computed(() => rows.value.length > 0);

const chartWidth = computed(() => rows.value.length * props.pointWidth);

const isSelected = (row) => Boolean(props.selectedDate) && row.start === props.selectedDate;

const option = computed(() => {
    const data = rows.value;
    const values = data.map((row) => {
        const value =
            row.pass_rate === null ? null : Number((row.pass_rate * 100).toFixed(2));

        return isSelected(row)
            ? { value, symbolSize: 11, itemStyle: { color: '#1e3a8a', borderColor: '#fff', borderWidth: 2 } }
            : value;
    });

    return {
        grid: {
            left: 46,
            right: 20,
            top: 28,
            bottom: data.length > 15 ? 56 : 34,
            outerBoundsMode: 'same',
            outerBoundsContain: 'axisLabel',
        },
        tooltip: {
            ...chartTooltip(),
            trigger: 'axis',
            axisPointer: { type: 'line', lineStyle: { type: 'dashed' } },
            formatter: (params) => {
                const row = data[params?.[0]?.dataIndex];

                if (!row) {
                    return '';
                }

                return [
                    `<strong>${row.label} ${row.year}</strong>`,
                    `Pass rate: ${formatPercent(row.pass_rate, 2)}`,
                    `Defect / qty checking: ${formatNumber(row.defect)} / ${formatNumber(row.sample)}`,
                    isSelected(row) ? '<em>Klik lagi untuk melepas filter tanggal</em>' : '<em>Klik untuk filter tanggal ini</em>',
                ].join('<br/>');
            },
        },
        xAxis: {
            type: 'category',
            triggerEvent: true,
            data: data.map((row) => `${row.label}\n${row.year}`),
            axisTick: { show: false },
            axisLine: { lineStyle: { color: '#cbd5e1' } },
            axisLabel: {
                color: '#475569',
                fontSize: 11,
                interval: 'auto',
                rotate: data.length > 15 ? 45 : 0,
            },
        },
        yAxis: {
            type: 'value',
            name: 'PASS RATE',
            nameTextStyle: { color: '#475569', fontSize: 10 },
            min: 0,
            max: 100,
            interval: 20,
            axisLabel: {
                color: '#475569',
                fontSize: 11,
                formatter: '{value}%',
            },
            splitLine: { lineStyle: { color: '#eef2f7' } },
        },
        series: [
            {
                name: 'PASS RATE',
                type: 'line',
                data: values,
                connectNulls: false,
                symbol: 'circle',
                symbolSize: 5,
                lineStyle: { width: 1.5, color: '#2563eb' },
                itemStyle: { color: '#2563eb' },
                label: {
                    show: true,
                    position: 'top',
                    distance: 6,
                    color: '#1d4ed8',
                    fontSize: 11,
                    fontWeight: 600,
                    formatter: (params) =>
                        params.value === null
                            ? ''
                            : `${Number(params.value).toFixed(2)}%`,
                },
            },
        ],
    };
});
</script>

<template>
    <div class="flex h-full min-h-0 w-full flex-col">
        <div v-if="hasData" class="min-h-0 flex-1 overflow-x-auto overflow-y-hidden">
            <div
                class="h-full cursor-pointer"
                :style="{ minWidth: `max(100%, ${chartWidth}px)` }"
            >
                <VChart :option="option" autoresize class="h-full w-full" @click="onChartClick" />
            </div>
        </div>
        <div
            v-else
            class="flex min-h-0 flex-1 items-center justify-center text-sm text-slate-400"
        >
            Belum ada data TQC pada rentang ini.
        </div>
    </div>
</template>
