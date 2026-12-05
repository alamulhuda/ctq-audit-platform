<script setup>
import { cn } from '@/lib/utils';

const props = defineProps({
    class: { type: String, default: '' },
});
</script>

<template>
    <div :class="cn('animate-pulse rounded-md bg-muted/80', props.class)" />
</template>
