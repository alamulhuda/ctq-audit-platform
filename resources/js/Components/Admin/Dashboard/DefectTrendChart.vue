<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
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
    accentColor: { type: String, default: '#10b981' },
});

const isDark = ref(false);
let observer = null;

function syncTheme() {
    isDark.value = document.documentElement.classList.contains('dark');
}

onMounted(() => {
    syncTheme();
    observer = new MutationObserver(syncTheme);
    observer.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
});

onBeforeUnmount(() => {
    observer?.disconnect();
});

const hasData = computed(() => props.values.some((v) => v !== null && v !== undefined));

const option = computed(() => {
    const dark = isDark.value;
    const axisColor = dark ? '#27272a' : '#e4e4e7';
    const labelColor = dark ? '#a1a1aa' : '#71717a';
    const tooltipBg = dark ? '#18181b' : '#09090b';
    const tooltipBorder = dark ? '#27272a' : '#27272a';

    return {
        animationDuration: 350,
        grid: { top: 22, right: 16, bottom: 26, left: 42 },
        tooltip: {
            trigger: 'axis',
            backgroundColor: tooltipBg,
            borderColor: tooltipBorder,
            textStyle: { color: '#fafafa', fontSize: 12 },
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
            axisLine: { lineStyle: { color: axisColor } },
            axisTick: { show: false },
            axisLabel: { color: labelColor, fontSize: 11 },
        },
        yAxis: {
            type: 'value',
            min: 0,
            axisLabel: { color: labelColor, fontSize: 11, formatter: '{value}%' },
            splitLine: { lineStyle: { color: axisColor, type: 'dashed' } },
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
                itemStyle: { color: props.accentColor, borderColor: dark ? '#121212' : '#ffffff', borderWidth: 1.5 },
                areaStyle: {
                    color: {
                        type: 'linear',
                        x: 0,
                        y: 0,
                        x2: 0,
                        y2: 1,
                        colorStops: [
                            { offset: 0, color: `${props.accentColor}2e` },
                            { offset: 1, color: `${props.accentColor}00` },
                        ],
                    },
                },
                markLine: {
                    silent: true,
                    symbol: 'none',
                    lineStyle: { color: '#f43f5e', type: 'dashed', width: 1.2 },
                    label: {
                        formatter: `Ambang ${props.threshold}%`,
                        position: 'insideEndTop',
                        color: '#f43f5e',
                        fontSize: 10,
                    },
                    data: [{ yAxis: props.threshold }],
                },
            },
        ],
    };
});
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
