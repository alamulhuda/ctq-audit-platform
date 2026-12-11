<script setup>
import { chartTooltip } from '@/Support/echarts';
import { formatPercent } from '@/Support/dashboard';
import VChart from 'vue-echarts';
import { computed } from 'vue';

const props = defineProps({
    series: { type: Array, required: true },
    threshold: { type: Number, default: 0.2 },
    selectedDate: { type: String, default: null },
    // Saat fokus proses/defect RQC aktif, TQC tidak punya dimensi yang sama
    // sehingga grafik memakai nilai RQC saja dan tanggal tanpa RQC disembunyikan.
    focusMode: { type: Boolean, default: false },
    // Lebar minimum per tanggal; chart bisa digeser horizontal kalau tidak muat.
    pointWidth: { type: Number, default: 32 },
});

const emit = defineEmits(['select-date']);

// Klik titik/batang memfilter dashboard ke tanggal tersebut; klik tanggal
// yang sama melepas filter.
function onChartClick(params) {
    // Klik pada label tanggal juga memfilter, bukan hanya titik/batang.
    const row =
        params?.componentType === 'xAxis'
            ? visibleRows.value.find(
                  (item) =>
                      `${item.label} ${item.year}` ===
                      String(params.value).replace(/\s+/g, ' ').trim(),
              )
            : visibleRows.value[params?.dataIndex];

    if (row?.start) {
        emit('select-date', String(row.start));
    }
}

// Hanya tanggal yang punya sampel RQC atau TQC yang ditampilkan. Tanggal
// tanpa produksi tidak boleh menjadi titik 0% karena mengubah tren.
// Saat fokus proses/defect, tanggal harus punya sampel RQC (proses itu).
const visibleRows = computed(() =>
    props.series.filter((row) =>
        props.focusMode
            ? Number(row.sample ?? 0) > 0
            : Number(row.combined_sample ?? 0) > 0,
    ),
);

const hasData = computed(() => visibleRows.value.length > 0);

const effectivePointWidth = computed(() => Math.max(Number(props.pointWidth) || 76, 40));

const chartWidth = computed(
    () => visibleRows.value.length * effectivePointWidth.value,
);

const isSelected = (row) => Boolean(props.selectedDate) && row.start === props.selectedDate;

const option = computed(() => {
    const rows = visibleRows.value;
    const labels = rows.map((row) => `${row.label}\n${row.year}`);
    const passRate = rows.map((row) => {
        const rate = props.focusMode ? row.pass_rate : row.combined_pass_rate;
        const value = rate === null ? null : Number((rate * 100).toFixed(3));

        return isSelected(row)
            ? { value, symbolSize: 11, itemStyle: { color: '#1e3a8a', borderColor: '#fff', borderWidth: 2 } }
            : value;
    });
    const rqcRate = rows.map((row) => {
        const value =
            row.rqc_rate === null ? null : Number((row.rqc_rate * 100).toFixed(3));

        return isSelected(row)
            ? { value, itemStyle: { color: '#b45309', borderColor: '#1e3a8a', borderWidth: 2 } }
            : value;
    });
    const tqcRate = rows.map((row) => {
        const value =
            props.focusMode || row.tqc_rate === null
                ? null
                : Number((row.tqc_rate * 100).toFixed(3));

        return isSelected(row)
            ? { value, itemStyle: { color: '#7f1d1d', borderColor: '#1e3a8a', borderWidth: 2 } }
            : value;
    });
    const thresholdPercent = Number((props.threshold * 100).toFixed(1));
    const rateValue = (item) => (item && typeof item === 'object' ? item.value : item);
    const defectMax = Math.max(
        thresholdPercent * 1.4,
        ...rqcRate.map(rateValue).filter((value) => value !== null),
        ...tqcRate.map(rateValue).filter((value) => value !== null),
        5,
    );
    const rightMax = Math.ceil(defectMax / 10) * 10;

    return {
        grid: {
            left: 50,
            right: 52,
            top: 40,
            bottom: 52,
        },
        tooltip: {
            ...chartTooltip(),
            trigger: 'axis',
            axisPointer: { type: 'line', lineStyle: { type: 'dashed' } },
            formatter: (params) => {
                const row = rows[params?.[0]?.dataIndex];

                if (!row) {
                    return '';
                }

                const lines = [
                    `<strong>${row.label} ${row.year}</strong>`,
                    `Pass rate: ${formatPercent(props.focusMode ? row.pass_rate : row.combined_pass_rate, 2)}`,
                    `Defect RQC: ${formatPercent(row.rqc_rate, 2)}`,
                ];

                if (!props.focusMode) {
                    lines.push(`Defect TQC: ${formatPercent(row.tqc_rate, 2)}`);
                }

                lines.push(
                    `Defect / sampel: ${props.focusMode ? `${row.defect} / ${row.sample}` : `${row.combined_defect} / ${row.combined_sample}`}`,
                    isSelected(row) ? '<em>Klik lagi untuk melepas filter tanggal</em>' : '<em>Klik untuk filter tanggal ini</em>',
                );

                return lines.join('<br/>');
            },
        },
        xAxis: {
            type: 'category',
            triggerEvent: true,
            data: labels,
            axisTick: { show: false },
            axisLine: { lineStyle: { color: '#cbd5e1' } },
            axisLabel: {
                color: '#475569',
                fontSize: 10.5,
                lineHeight: 13,
                margin: 8,
                interval: 0,
                rotate: 0,
            },
        },
        yAxis: [
            {
                type: 'value',
                name: 'PASS RATE',
                nameGap: 18,
                nameTextStyle: { color: '#475569', fontSize: 11, fontWeight: 600, align: 'left' },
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
                name: 'DEFECT RATE',
                nameGap: 18,
                nameTextStyle: { color: '#475569', fontSize: 11, fontWeight: 600, align: 'right' },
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
                symbolSize: 5,
                lineStyle: { width: 2, color: '#2563eb' },
                itemStyle: { color: '#2563eb' },
                label: {
                    show: true,
                    position: 'top',
                    distance: 6,
                    color: '#1d4ed8',
                    fontSize: 10,
                    fontWeight: 600,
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
                barMaxWidth: 12,
                barGap: '45%',
                itemStyle: {
                    color: '#f59e0b',
                    borderRadius: [3, 3, 0, 0],
                },
                label: {
                    show: true,
                    position: 'top',
                    distance: 4,
                    color: '#b45309',
                    fontSize: 9.5,
                    fontWeight: 600,
                    formatter: (params) =>
                        params.value === null || Number(params.value) <= 0
                            ? ''
                            : `${Number(params.value).toFixed(2)}%`,
                },
            },
            {
                name: 'DEFECT RATE TQC',
                type: 'bar',
                yAxisIndex: 1,
                data: tqcRate,
                barMaxWidth: 12,
                barGap: '45%',
                itemStyle: {
                    color: '#b91c1c',
                    borderRadius: [3, 3, 0, 0],
                },
                label: {
                    show: true,
                    position: 'top',
                    distance: 4,
                    color: '#991b1b',
                    fontSize: 9.5,
                    fontWeight: 600,
                    formatter: (params) =>
                        params.value === null || Number(params.value) <= 0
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
    <div class="flex h-full min-h-0 flex-col">
        <div class="mb-1 flex flex-none flex-wrap items-center gap-4 text-[11px] font-semibold text-slate-600">
            <span class="inline-flex items-center gap-1.5">
                <span class="h-0.5 w-5 bg-[#2563eb]" /> PASS RATE
            </span>
            <span class="inline-flex items-center gap-1.5">
                <span class="h-2.5 w-3 rounded-sm bg-[#f59e0b]" /> DEFECT RATE RQC
            </span>
            <span v-if="!focusMode" class="inline-flex items-center gap-1.5">
                <span class="h-2.5 w-3 rounded-sm bg-[#b91c1c]" /> DEFECT RATE TQC
            </span>
        </div>

        <div v-if="hasData" class="min-h-0 flex-1 overflow-x-auto overflow-y-hidden">
            <div
                class="h-full cursor-pointer"
                :style="{ minWidth: `max(100%, ${chartWidth}px)` }"
            >
                <VChart :option="option" autoresize class="h-full w-full" @click="onChartClick" />
            </div>
        </div>
        <div v-else class="flex min-h-0 flex-1 items-center justify-center text-sm text-slate-400">
            Belum ada data RQC/TQC pada rentang ini.
        </div>
    </div>
</template>
