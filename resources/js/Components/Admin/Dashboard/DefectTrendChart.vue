<script setup>
import { computed } from 'vue';
import { VisAxis, VisCrosshair, VisGroupedBar, VisLine, VisTooltip, VisXYContainer } from '@unovis/vue';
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

const chartData = computed(() =>
    props.labels.map((label, index) => ({
        index,
        label,
        value: props.values[index] ?? null,
        barValue: props.values[index] ?? 0,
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
const yBar = (d) => d.barValue;
const yThreshold = (d) => d.threshold;
const barColor = (d) => (d.value !== null && d.value > props.threshold ? '#f43f5e' : props.accentColor);

const xTickFormat = (i) => {
    const idx = Math.round(i);
    return chartData.value[idx]?.label ?? '';
};

const yTickFormat = (v) => `${v}%`;

const tooltipTemplate = (d) => {
    const val = d.value === null || d.value === undefined
        ? '<span style="opacity:.6">Tidak ada data</span>'
        : `<strong>${d.value}%</strong>`;
    const dotColor = d.value !== null && d.value > props.threshold ? '#f43f5e' : props.accentColor;

    return `
        <div style="padding:2px 4px;font-size:12px;line-height:1.4">
            <div style="font-weight:600;margin-bottom:2px">${d.label}</div>
            <div style="display:flex;align-items:center;gap:6px">
                <span style="display:inline-block;width:8px;height:8px;border-radius:2px;background:${dotColor}"></span>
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
                <VisGroupedBar
                    :x="x"
                    :y="yBar"
                    :color="barColor"
                    :rounded-corners="4"
                    :bar-padding="0.28"
                />
                <VisLine
                    :x="x"
                    :y="yThreshold"
                    color="#f43f5e"
                    :line-width="1.4"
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
