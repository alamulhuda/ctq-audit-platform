<script setup>
import { computed } from 'vue';
import VChart from 'vue-echarts';
import { use } from 'echarts/core';
import { CanvasRenderer } from 'echarts/renderers';
import { LineChart } from 'echarts/charts';
import { GridComponent, MarkLineComponent, TooltipComponent } from 'echarts/components';
import Card from '@/Components/ui/Card.vue';
import Badge from '@/Components/ui/Badge.vue';

use([CanvasRenderer, LineChart, GridComponent, TooltipComponent, MarkLineComponent]);

const props = defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: '' },
    labels: { type: Array, default: () => [] },
    values: { type: Array, default: () => [] },
    threshold: { type: Number, default: 20 },
    accentColor: { type: String, default: '#0057b8' },
});

const hasData = computed(() => props.values.some((v) => v !== null && v !== undefined));

const option = computed(() => ({
    animationDuration: 350,
    grid: { top: 22, right: 16, bottom: 26, left: 42 },
    tooltip: {
        trigger: 'axis',
        backgroundColor: '#0f172a',
        borderColor: '#1e293b',
        textStyle: { color: '#f8fafc', fontSize: 12 },
        formatter(params) {
            const point = params?.[0];
            if (!point) return '';
            const val = point.value === null || point.value === undefined ? 'Tidak ada data' : `${point.value}%`;
            return `<div style="font-weight:600;margin-bottom:2px">${point.axisValue}</div><div>Defect rate: <b>${val}</b></div>`;
        },
    },
    xAxis: {
        type: 'category',
        data: props.labels,
        boundaryGap: false,
        axisLine: { lineStyle: { color: '#cbd5e1' } },
        axisTick: { show: false },
        axisLabel: { color: '#64748b', fontSize: 11 },
    },
    yAxis: {
        type: 'value',
        min: 0,
        axisLabel: { color: '#64748b', fontSize: 11, formatter: '{value}%' },
        splitLine: { lineStyle: { color: '#e2e8f0', type: 'dashed' } },
    },
    series: [
        {
            name: 'Defect rate',
            type: 'line',
            smooth: 0.25,
            connectNulls: false,
            symbol: 'circle',
            symbolSize: 6,
            data: props.values,
            lineStyle: { width: 2.2, color: props.accentColor },
            itemStyle: { color: props.accentColor, borderColor: '#ffffff', borderWidth: 1.5 },
            areaStyle: {
                color: {
                    type: 'linear',
                    x: 0,
                    y: 0,
                    x2: 0,
                    y2: 1,
                    colorStops: [
                        { offset: 0, color: `${props.accentColor}26` },
                        { offset: 1, color: `${props.accentColor}02` },
                    ],
                },
            },
            markLine: {
                silent: true,
                symbol: 'none',
                lineStyle: { color: '#e11d48', type: 'dashed', width: 1.2 },
                label: {
                    formatter: `Ambang ${props.threshold}%`,
                    position: 'insideEndTop',
                    color: '#e11d48',
                    fontSize: 10,
                },
                data: [{ yAxis: props.threshold }],
            },
        },
    ],
}));
</script>

<template>
    <Card class="p-5">
        <div class="mb-3 flex items-start justify-between gap-2">
            <div>
                <h3 class="text-sm font-semibold tracking-tight text-foreground">{{ title }}</h3>
                <p v-if="subtitle" class="mt-0.5 text-xs text-muted-foreground">{{ subtitle }}</p>
            </div>
            <Badge variant="outline" class="font-mono text-[11px]">Ambang {{ threshold }}%</Badge>
        </div>

        <div v-if="hasData" class="h-56 w-full">
            <VChart :option="option" autoresize class="h-full w-full" />
        </div>
        <div v-else class="flex h-56 items-center justify-center rounded-lg border border-dashed border-border bg-muted/20 text-xs text-muted-foreground">
            Belum ada data pada rentang filter ini.
        </div>
    </Card>
</template>
