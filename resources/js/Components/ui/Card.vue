<script setup>
import { cn } from '@/lib/utils';

const props = defineProps({
    class: { type: String, default: '' },
    gradient: { type: Boolean, default: false },
});
</script>

<template>
    <div
        :class="
            cn(
                'rounded-xl border border-border bg-card text-card-foreground shadow-sm',
                gradient &&
                    'bg-gradient-to-l from-emerald-500/[0.09] via-card to-card dark:from-emerald-500/[0.14] dark:via-emerald-500/[0.04] dark:to-card dark:shadow-[inset_-1px_0_0_0_rgba(16,185,129,0.14)]',
                props.class,
            )
        "
    >
        <slot />
    </div>
</template>
