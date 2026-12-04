<script setup>
import { CheckboxIndicator, CheckboxRoot } from 'reka-ui';
import { Check, Minus } from 'lucide-vue-next';
import { cn } from '@/lib/utils';

const checked = defineModel({ type: [Boolean, String], default: false });

const props = defineProps({
    disabled: { type: Boolean, default: false },
    ariaLabel: { type: String, default: undefined },
    class: { type: String, default: '' },
});
</script>

<template>
    <CheckboxRoot
        v-model="checked"
        :disabled="disabled"
        :aria-label="ariaLabel"
        :class="
            cn(
                'peer inline-flex size-4 shrink-0 items-center justify-center rounded-[4px] border border-zinc-300 bg-transparent shadow-xs transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50 dark:border-zinc-700 data-[state=checked]:border-primary data-[state=checked]:bg-primary data-[state=checked]:text-primary-foreground data-[state=indeterminate]:border-primary data-[state=indeterminate]:bg-primary data-[state=indeterminate]:text-primary-foreground',
                props.class,
            )
        "
    >
        <CheckboxIndicator class="flex items-center justify-center text-current">
            <Minus v-if="checked === 'indeterminate'" class="size-3 stroke-[2.75]" />
            <Check v-else class="size-3 stroke-[2.75]" />
        </CheckboxIndicator>
    </CheckboxRoot>
</template>
