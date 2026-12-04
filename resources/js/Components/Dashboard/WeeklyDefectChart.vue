<script setup>
import { chartTooltip } from '@/Support/echarts';
import { formatDateShort, formatPercent } from '@/Support/dashboard';
import VChart from 'vue-echarts';
import { computed } from 'vue';

const props = defineProps({
    series: { type: Array, required: true },
    threshold: { type: Number, default: 0.05 },
    activeRange: { type: Object, default: null },
    // Saat fokus proses/defect, hanya minggu dengan sampel RQC yang tampil
    // dan nilainya memakai defect rate RQC (TQC tidak punya dimensi proses).
    focusMode: { type: Boolean, default: false },
    // Lebar minimum per minggu; chart bisa digeser horizontal kalau tidak muat.
    pointWidth: { type: Number, default: 32 },
});

const emit = defineEmits(['select-period']);

const isSelected = (row) =>
    Boolean(props.activeRange) &&
    props.activeRange.start === row.start &&
    props.activeRange.end === row.end;

// Klik batang minggu memfilter dashboard ke rentang minggu itu.
function onChartClick(params) {
    // Klik pada label minggu juga memfilter, bukan hanya batangnya.
    const row =
        params?.componentType === 'xAxis'
            ? visibleRows.value.find(
                  (item) =>
                      `${item.label} ${item.month ?? item.year}` ===
                      String(params.value).replace(/\s+/g, ' ').trim(),
              )
            : visibleRows.value[params?.dataIndex];

    if (row?.start && row?.end) {
        emit('select-period', { start: String(row.start), end: String(row.end) });
    }
}

// Minggu tanpa sampel RQC/TQC tidak ditampilkan supaya sumbu X tidak penuh
// batang kosong. Minggu dengan sampel 0% (ada produksi, tanpa defect) tetap tampil.
const visibleRows = computed(() =>
    props.series.filter((row) =>
        props.focusMode
            ? Number(row.sample ?? 0) > 0
            : Number(row.combined_sample ?? 0) > 0,
    ),
);

const hasData = computed(() => visibleRows.value.length > 0);

const chartWidth = computed(
    () => visibleRows.value.length * Math.max(props.pointWidth, 56),
);

const option = computed(() => {
    const rows = visibleRows.value;
    const values = rows.map((row) => {
        const rate = props.focusMode ? row.rqc_rate : row.combined_defect_rate;

        return rate === null ? null : Number((rate * 100).toFixed(2));
    });
    const thresholdPercent = Number((props.threshold * 100).toFixed(1));
    const rotate = rows.length > 8 ? 45 : 0;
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
            bottom: rotate ? 64 : 44,
            outerBoundsMode: 'same',
            outerBoundsContain: 'axisLabel',
        },
        tooltip: {
            ...chartTooltip(),
            trigger: 'axis',
            axisPointer: { type: 'none' },
            formatter: (params) => {
                const row = rows[params?.[0]?.dataIndex];

                if (!row) {
                    return '';
                }

                const lines = [
                    `<strong>${row.label} · ${row.month ?? ''} ${row.year}</strong>`,
                    `Rentang: ${formatDateShort(row.start)} – ${formatDateShort(row.end)}`,
                    `Defect rate: ${formatPercent(props.focusMode ? row.rqc_rate : row.combined_defect_rate, 2)}`,
                ];

                if (props.focusMode) {
                    lines.push(`Defect / sampel RQC: ${row.defect} / ${row.sample}`);
                } else {
                    lines.push(
                        `RQC: ${formatPercent(row.rqc_rate, 2)} · TQC: ${formatPercent(row.tqc_rate, 2)}`,
                        `Defect / sampel: ${row.combined_defect} / ${row.combined_sample}`,
                    );
                }

                lines.push(
                    `<em>${isSelected(row) ? 'Klik lagi untuk melepas filter minggu' : 'Klik untuk filter minggu ini'}</em>`,
                );

                return lines.join('<br/>');
            },
        },
        xAxis: {
            type: 'category',
            triggerEvent: true,
            data: rows.map((row) => `${row.label}\n${row.month ?? row.year}`),
            axisTick: { show: false },
            axisLine: { lineStyle: { color: '#cbd5e1' } },
            axisLabel: { color: '#475569', fontSize: 10, rotate, align: rotate ? 'right' : 'center', verticalAlign: rotate ? 'middle' : 'top' },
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
                data: rows.map((row, index) =>
                    isSelected(row)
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
        <div class="mb-1 flex flex-none flex-wrap items-center gap-2 text-[11px] font-semibold text-slate-600">
            <span class="inline-flex items-center gap-1.5">
                <span class="h-2.5 w-3 rounded-sm bg-[#b91c1c]" /> WEEKLY DEFECT RATE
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
            Belum ada data mingguan.
        </div>
    </div>
</template>
