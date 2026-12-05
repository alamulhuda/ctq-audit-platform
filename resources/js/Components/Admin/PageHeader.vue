<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import {
    Boxes,
    CalendarDays,
    ClipboardCheck,
    Cpu,
    FileSpreadsheet,
    FileText,
    FolderUp,
    Grid2x2,
    History,
    Layers,
    LayoutDashboard,
    ListChecks,
    Palette,
    ShieldCheck,
    SlidersHorizontal,
    Tag,
    Tags,
    Users,
} from 'lucide-vue-next';

const props = defineProps({
    title: { type: String, required: true },
    description: { type: String, default: '' },
    icon: { type: [Object, Function], default: null },
});

const page = usePage();

const resolvedIcon = computed(() => {
    if (props.icon) return props.icon;
    const path = (page.url || '').split('?')[0];

    if (path.includes('/rqc-import')) return FolderUp;
    if (path.includes('/rqc-inspections')) return ClipboardCheck;
    if (path.includes('/tqc-import')) return FolderUp;
    if (path.includes('/tqc-imports')) return History;
    if (path.includes('/tqc-inspections')) return FileSpreadsheet;
    if (path.includes('/tqc-daily-checks')) return CalendarDays;
    if (path.includes('/models')) return Boxes;
    if (path.includes('/model-processes')) return ListChecks;
    if (path.includes('/usp-groups')) return ShieldCheck;
    if (path.includes('/areas')) return Layers;
    if (path.includes('/cells')) return Grid2x2;
    if (path.includes('/ctq-types')) return Tags;
    if (path.includes('/articles')) return Tag;
    if (path.includes('/purchase-orders')) return FileText;
    if (path.includes('/users')) return Users;
    if (path.includes('/roles')) return ShieldCheck;
    if (path.includes('/dashboard-settings')) return Palette;
    if (path.includes('/settings')) return SlidersHorizontal;
    if (path.includes('/admin')) return LayoutDashboard;

    return Cpu;
});
</script>

<template>
    <div class="mb-5 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between lg:gap-6">
        <div class="flex min-w-0 flex-1 items-start gap-3">
            <div
                class="mt-0.5 flex size-10 shrink-0 items-center justify-center rounded-lg border border-primary/20 bg-primary/10 text-primary"
            >
                <component :is="resolvedIcon" class="size-5" />
            </div>
            <div class="min-w-0">
                <h1 class="truncate text-2xl font-semibold tracking-tight text-foreground">
                    {{ title }}
                </h1>
                <p v-if="description" class="mt-0.5 text-sm text-muted-foreground">
                    {{ description }}
                </p>
            </div>
        </div>
        <div v-if="$slots.actions" class="flex shrink-0 flex-wrap items-center gap-2 lg:flex-nowrap">
            <slot name="actions" />
        </div>
    </div>
</template>
