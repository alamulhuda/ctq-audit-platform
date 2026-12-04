<script setup>
import { cn } from '@/lib/utils';

const model = defineModel({ type: String, default: '' });

const props = defineProps({
    rows: { type: Number, default: 3 },
    class: { type: String, default: '' },
});
</script>

<template>
    <textarea
        v-model="model"
        :rows="rows"
        :class="
            cn(
                'flex min-h-[72px] w-full rounded-md border border-input bg-card px-3 py-2 text-sm text-foreground shadow-sm transition-colors placeholder:text-muted-foreground focus-visible:border-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring/30 disabled:cursor-not-allowed disabled:opacity-50',
                props.class,
            )
        "
    />
</template>
