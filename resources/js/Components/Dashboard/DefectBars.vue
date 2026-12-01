<script setup>
import { chartTooltip } from '@/Support/echarts';
import { truncateLabel } from '@/Support/dashboard';
import VChart from 'vue-echarts';
import { computed } from 'vue';

const props = defineProps({
    items: { type: Array, required: true },
});

const emit = defineEmits(['select']);

const option = computed(() => {
    const rows = [...props.items].reverse();

    return {
        grid: {
            left: 8,
            right: 32,
            top: 8,
            bottom: 8,
            // Mode auto membiarkan ECharts melebarkan ruang label tanpa
            // memotong teksnya di tepi kartu.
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

                return [
                    `<strong>${row.name}</strong>`,
                    `${row.process}`,
                    `Qty defect: ${row.qty}`,
                ].join('<br/>');
            },
        },
        xAxis: {
            type: 'value',
            minInterval: 1,
            axisLabel: { color: '#6b7280', fontSize: 10 },
            splitLine: { lineStyle: { color: '#f3f4f6' } },
        },
        yAxis: {
            type: 'category',
            data: rows.map((row) => truncateLabel(row.name)),
            axisTick: { show: false },
            axisLine: { lineStyle: { color: '#e5e7eb' } },
            axisLabel: {
                color: '#374151',
                fontSize: 10,
            },
        },
        series: [
            {
                type: 'bar',
                barMaxWidth: 20,
                data: rows.map((row) => row.qty),
                itemStyle: { color: '#f59e0b', borderRadius: [0, 4, 4, 0] },
                label: {
                    show: true,
                    position: 'right',
                    color: '#374151',
                    fontSize: 10,
                },
            },
        ],
    };
});

function onClick(params) {
    const row = [...props.items].reverse()[params?.dataIndex];

    if (row) {
        emit('select', row);
    }
}
</script>

<template>
    <div :style="{ height: `${Math.max(160, items.length * 34)}px` }">
        <VChart
            :option="option"
            autoresize
            class="h-full w-full cursor-pointer"
            @click="onClick"
        />
    </div>
</template>
