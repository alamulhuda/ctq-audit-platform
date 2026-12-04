<script setup>
import { computed } from 'vue';
import { cva } from 'class-variance-authority';
import { cn } from '@/lib/utils';

const badgeVariants = cva(
    'inline-flex items-center justify-center gap-1 whitespace-nowrap rounded-full border px-2.5 py-0.5 text-xs font-medium w-fit shrink-0 [&>svg]:size-3 [&>svg]:pointer-events-none transition-colors focus:outline-none focus:ring-2 focus:ring-ring focus:ring-offset-1',
    {
        variants: {
            variant: {
                default: 'border-transparent bg-primary text-primary-foreground shadow-sm',
                secondary: 'border-transparent bg-secondary text-secondary-foreground',
                destructive: 'border-transparent bg-destructive text-destructive-foreground shadow-sm',
                outline: 'border-border bg-transparent text-foreground',
                success: 'border-transparent bg-emerald-600 text-white shadow-sm dark:bg-emerald-500/90 dark:text-white',
                warning: 'border-transparent bg-amber-500 text-white shadow-sm dark:bg-amber-500/90 dark:text-zinc-950',
                info: 'border-transparent bg-blue-600 text-white shadow-sm dark:bg-blue-500 dark:text-white',
                violet: 'border-transparent bg-violet-600 text-white shadow-sm dark:bg-violet-500 dark:text-white',
            },
        },
        defaultVariants: {
            variant: 'default',
        },
    },
);

const props = defineProps({
    variant: { type: String, default: 'default' },
    class: { type: String, default: '' },
});

const classes = computed(() => cn(badgeVariants({ variant: props.variant }), props.class));
</script>

<template>
    <span :class="classes">
        <slot />
    </span>
</template>
