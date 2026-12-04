<script setup>
import { cn } from '@/lib/utils';

const props = defineProps({
    forId: { type: String, default: undefined },
    required: { type: Boolean, default: false },
    class: { type: String, default: '' },
});
</script>

<template>
    <label
        :for="forId"
        :class="cn('text-xs font-medium leading-none text-foreground peer-disabled:cursor-not-allowed peer-disabled:opacity-70', props.class)"
    >
        <slot />
        <span v-if="required" class="ml-0.5 text-destructive">*</span>
    </label>
</template>
