<script setup>
import { cn } from '@/lib/utils';

const model = defineModel({ type: [String, Number], default: '' });

const props = defineProps({
    type: { type: String, default: 'text' },
    class: { type: String, default: '' },
});
</script>

<template>
    <input
        v-model="model"
        :type="type"
        :class="
            cn(
                'flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm text-foreground shadow-sm transition-colors placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-50 dark:bg-input/30',
                props.class,
            )
        "
    />
</template>
