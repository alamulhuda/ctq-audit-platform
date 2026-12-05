<script setup>
import { chartTooltip } from '@/Support/echarts';
import { formatPercent, truncateLabel } from '@/Support/dashboard';
import VChart from 'vue-echarts';
import { computed } from 'vue';

const props = defineProps({
    items: { type: Array, required: true },
    color: { type: String, default: '#b91c1c' },
    mode: { type: String, default: 'percent' },
    max: { type: Number, default: null },
    limit: { type: Number, default: null },
    fill: { type: Boolean, default: false },
    activeId: { type: [Number, String], default: null },
    itemLabel: { type: String, default: 'defect' },
});

const emit = defineEmits(['select-item']);

function onChartClick(params) {
    // Klik pada nama (axis label) juga memfilter, bukan hanya batangnya.
    const row =
        params?.componentType === 'yAxis'
            ? rows.value.find((item) => truncateLabel(item.name) === params.value)
            : rows.value[params?.dataIndex];

    if (row?.id !== undefined && row?.id !== null) {
        emit('select-item', row.id);
    }
}

const rows = computed(() =>
    props.items.map((item) => ({
        ...item,
        value: item.value === null || item.value === undefined ? 0 : item.value,
    })),
);

const option = computed(() => {
    const isCount = props.mode === 'count';
    const values = rows.value.map((row) => (isCount ? row.value : row.value * 100));
    // Sumbu dibuat pasti supaya bar transparan bisa menutup seluruh baris;
    // dengan begitu baris 0% pun tetap bisa diklik untuk memfilter.
    const axisMax = props.max ?? Math.max(1, ...values);
    const data = rows.value.map((row, index) => {
        const value = values[index];

        return props.activeId !== null && row.id === props.activeId
            ? { value, itemStyle: { color: '#7f1d1d', borderColor: '#1e3a8a', borderWidth: 2 } }
            : value;
    });

    return {
        grid: {
            left: 8,
            right: 54,
            top: 4,
            bottom: 20,
            // Mode auto membiarkan ECharts melebarkan ruang label tanpa
            // memotong teksnya di tepi kartu.
            outerBoundsContain: 'axisLabel',
        },
        tooltip: {
            ...chartTooltip(),
            trigger: 'axis',
            axisPointer: { type: 'none' },
            formatter: (params) => {
                const row = rows.value[params?.[0]?.dataIndex];

                if (!row) {
                    return '';
                }

                const base = isCount
                    ? `<strong>${row.name}</strong><br/>Qty: ${row.value}`
                    : `<strong>${row.name}</strong><br/>Rate: ${formatPercent(row.value, 2)}<br/>Defect / sampel: ${row.defect ?? '—'} / ${row.sample ?? '—'}`;

                return row.id === undefined || row.id === null
                    ? base
                    : `${base}<br/><em>${props.activeId === row.id ? 'Klik lagi untuk melepas filter' : `Klik untuk filter ${props.itemLabel} ini`}</em>`;
            },
        },
        xAxis: {
            type: 'value',
            min: 0,
            max: axisMax,
            // Sedikit tick supaya angka sumbu tidak bertumpuk di kartu sempit.
            splitNumber: 2,
            minInterval: isCount ? 1 : undefined,
            axisLabel: {
                color: '#64748b',
                fontSize: 11,
                hideOverlap: true,
                formatter: isCount ? '{value}' : '{value}%',
            },
            splitLine: { lineStyle: { color: '#eef2f7' } },
        },
        yAxis: {
            type: 'category',
            inverse: true,
            triggerEvent: true,
            data: rows.value.map((row) => truncateLabel(row.name)),
            axisTick: { show: false },
            axisLine: { lineStyle: { color: '#e2e8f0' } },
            axisLabel: {
                color: '#334155',
                fontSize: 11,
            },
        },
        series: [
            {
                // Area klik transparan selebar baris, supaya klik di mana pun
                // pada baris (termasuk proses 0%) tetap memfilter.
                type: 'bar',
                barWidth: '100%',
                data: rows.value.map(() => axisMax),
                itemStyle: { color: 'rgba(0,0,0,0)' },
                emphasis: { disabled: true },
                tooltip: { show: false },
                cursor: 'pointer',
                z: 1,
            },
            {
                type: 'bar',
                barWidth: 14,
                barGap: '-100%',
                data,
                z: 2,
                itemStyle: { color: props.color, borderRadius: [0, 4, 4, 0] },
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
        :class="[
            fill ? 'h-full min-h-[80px] w-full' : '',
            rows.some((row) => row.id !== undefined && row.id !== null) ? 'cursor-pointer' : '',
        ]"
        :style="fill ? undefined : { height: `${Math.max(150, items.length * 34)}px` }"
    >
        <VChart :option="option" autoresize class="h-full w-full" @click="onChartClick" />
    </div>
</template>
