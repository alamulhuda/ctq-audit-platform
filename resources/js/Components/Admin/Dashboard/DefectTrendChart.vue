<script setup>
import { computed } from 'vue';
import { VisArea, VisAxis, VisCrosshair, VisLine, VisTooltip, VisXYContainer } from '@unovis/vue';
import { CurveType } from '@unovis/ts';
import Card from '@/Components/ui/Card.vue';
import Badge from '@/Components/ui/Badge.vue';

const props = defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: '' },
    labels: { type: Array, default: () => [] },
    values: { type: Array, default: () => [] },
    threshold: { type: Number, default: 20 },
    accentColor: { type: String, default: '#3b82f6' },
});

const gradientId = computed(() => `shadcn-area-${props.title.toLowerCase().replace(/[^a-z0-9]+/g, '-')}`);

const chartData = computed(() =>
    props.labels.map((label, index) => ({
        index,
        label,
        value: props.values[index] ?? null,
        areaValue: props.values[index] ?? 0,
        threshold: props.threshold,
    })),
);

const hasData = computed(() => props.values.some((v) => v !== null && v !== undefined));

const yMax = computed(() => {
    const numeric = props.values.filter((v) => v !== null && v !== undefined);
    const peak = Math.max(props.threshold, ...numeric, 5);
    return Math.ceil((peak * 1.15) / 5) * 5;
});

const x = (d) => d.index;
const yArea = (d) => d.areaValue;
const yLine = (d) => d.areaValue;
const yThreshold = (d) => d.threshold;

const xTickFormat = (i) => {
    const idx = Math.round(i);
    return chartData.value[idx]?.label ?? '';
};

const yTickFormat = (v) => `${v}%`;

const tooltipTemplate = (d) => {
    const val = d.value === null || d.value === undefined
        ? '<span style="opacity:.6">Tidak ada data</span>'
        : `<strong>${d.value}%</strong>`;

    return `
        <div style="padding:2px 4px;font-size:12px;line-height:1.4">
            <div style="font-weight:600;margin-bottom:2px">${d.label}</div>
            <div style="display:flex;align-items:center;gap:6px">
                <span style="display:inline-block;width:8px;height:8px;border-radius:9999px;background:${props.accentColor}"></span>
                <span>Defect rate: ${val}</span>
            </div>
            <div style="opacity:.65;font-size:11px;margin-top:2px">Ambang: ${d.threshold}%</div>
        </div>
    `;
};
</script>

<template>
    <Card class="p-5">
        <div class="mb-4 flex items-start justify-between gap-2">
            <div>
                <h3 class="text-base font-semibold tracking-tight text-foreground">{{ title }}</h3>
                <p v-if="subtitle" class="mt-0.5 text-sm text-muted-foreground">{{ subtitle }}</p>
            </div>
            <Badge variant="outline" class="font-mono text-[11px]">Ambang {{ threshold }}%</Badge>
        </div>

        <div v-if="hasData" class="shadcn-chart h-56 w-full">
            <VisXYContainer
                :data="chartData"
                :height="224"
                :y-domain="[0, yMax]"
                :margin="{ top: 8, right: 12, bottom: 8, left: 6 }"
            >
                <svg width="0" height="0" aria-hidden="true">
                    <defs>
                        <linearGradient :id="gradientId" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" :stop-color="accentColor" stop-opacity="0.32" />
                            <stop offset="100%" :stop-color="accentColor" stop-opacity="0.01" />
                        </linearGradient>
                    </defs>
                </svg>

                <VisArea
                    :x="x"
                    :y="yArea"
                    :color="`url(#${gradientId})`"
                    :curve-type="CurveType.MonotoneX"
                />
                <VisLine
                    :x="x"
                    :y="yLine"
                    :color="accentColor"
                    :line-width="2"
                    :curve-type="CurveType.MonotoneX"
                />
                <VisLine
                    :x="x"
                    :y="yThreshold"
                    color="#f43f5e"
                    :line-width="1.2"
                    :line-dash-array="[4, 4]"
                />
                <VisAxis
                    type="x"
                    :tick-format="xTickFormat"
                    :grid-line="false"
                    :tick-line="false"
                    :num-ticks="Math.min(6, chartData.length)"
                />
                <VisAxis
                    type="y"
                    :tick-format="yTickFormat"
                    :grid-line="true"
                    :tick-line="false"
                    :domain-line="false"
                    :num-ticks="4"
                />
                <VisCrosshair :template="tooltipTemplate" :color="accentColor" />
                <VisTooltip />
            </VisXYContainer>
        </div>

        <div
            v-else
            class="flex h-56 items-center justify-center rounded-lg border border-dashed border-border bg-muted/20 text-xs text-muted-foreground"
        >
            Belum ada data pada rentang filter ini.
        </div>
    </Card>
</template>
