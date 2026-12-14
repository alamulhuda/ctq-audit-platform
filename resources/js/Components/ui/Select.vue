<script setup>
import { computed } from 'vue';
import {
    SelectContent,
    SelectItem,
    SelectItemIndicator,
    SelectItemText,
    SelectPortal,
    SelectRoot,
    SelectTrigger,
    SelectValue,
    SelectViewport,
} from 'reka-ui';
import { Check, ChevronDown } from 'lucide-vue-next';
import { cn } from '@/lib/utils';

const EMPTY_SENTINEL = '__all__';

const model = defineModel({ type: [String, Number], default: '' });

const props = defineProps({
    id: { type: String, default: undefined },
    options: { type: Array, default: () => [] },
    placeholder: { type: String, default: 'Pilih opsi...' },
    disabled: { type: Boolean, default: false },
    class: { type: String, default: '' },
});

const emit = defineEmits(['change']);

const internalValue = computed({
    get() {
        const val = model.value;
        return val === '' || val === null || val === undefined ? EMPTY_SENTINEL : String(val);
    },
    set(next) {
        const resolved = next === EMPTY_SENTINEL ? '' : next;
        model.value = resolved;
        emit('change', resolved);
    },
});

const normalizedOptions = computed(() =>
    props.options.map((opt) => ({
        value: opt.value === '' || opt.value === null || opt.value === undefined ? EMPTY_SENTINEL : String(opt.value),
        label: opt.label,
        disabled: Boolean(opt.disabled),
    })),
);
</script>

<template>
    <SelectRoot v-model="internalValue" :disabled="disabled">
        <SelectTrigger
            :id="id"
            :class="
                cn(
                    'flex h-9 w-full min-w-0 items-center justify-between gap-2 overflow-hidden whitespace-nowrap rounded-md border border-input bg-transparent px-3 py-2 text-sm text-foreground shadow-sm transition-colors placeholder:text-muted-foreground focus:outline-none focus:ring-1 focus:ring-ring disabled:cursor-not-allowed disabled:opacity-50 dark:bg-input/30 [&>span]:min-w-0 [&>span]:truncate',
                    props.class,
                )
            "
        >
            <SelectValue :placeholder="placeholder" />
            <ChevronDown class="size-4 shrink-0 text-muted-foreground opacity-70" />
        </SelectTrigger>

        <SelectPortal>
            <SelectContent
                position="popper"
                :side-offset="4"
                class="z-50 max-h-72 min-w-[var(--reka-select-trigger-width)] max-w-[calc(100vw-2rem)] overflow-hidden rounded-md border border-border bg-popover text-popover-foreground shadow-md data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0 data-[state=closed]:zoom-out-95 data-[state=open]:zoom-in-95"
            >
                <SelectViewport class="p-1">
                    <SelectItem
                        v-for="opt in normalizedOptions"
                        :key="opt.value"
                        :value="opt.value"
                        :disabled="opt.disabled"
                        class="relative flex w-full cursor-default select-none items-center rounded-sm py-1.5 pl-2.5 pr-8 text-sm outline-none focus:bg-accent focus:text-accent-foreground data-[disabled]:pointer-events-none data-[disabled]:opacity-50"
                    >
                        <SelectItemText>{{ opt.label }}</SelectItemText>
                        <span class="absolute right-2 flex size-3.5 items-center justify-center">
                            <SelectItemIndicator>
                                <Check class="size-3.5" />
                            </SelectItemIndicator>
                        </span>
                    </SelectItem>
                </SelectViewport>
            </SelectContent>
        </SelectPortal>
    </SelectRoot>
</template>
