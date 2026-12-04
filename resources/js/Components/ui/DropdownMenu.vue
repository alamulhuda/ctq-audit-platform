<script setup>
import {
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuPortal,
    DropdownMenuRoot,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from 'reka-ui';
import { cn } from '@/lib/utils';

const props = defineProps({
    align: { type: String, default: 'end' },
    contentClass: { type: String, default: '' },
    label: { type: String, default: '' },
    items: { type: Array, default: () => [] },
});

const emit = defineEmits(['select']);
</script>

<template>
    <DropdownMenuRoot>
        <DropdownMenuTrigger as-child>
            <slot name="trigger" />
        </DropdownMenuTrigger>

        <DropdownMenuPortal>
            <DropdownMenuContent
                :align="align"
                :side-offset="6"
                :class="
                    cn(
                        'z-50 min-w-[11rem] overflow-hidden rounded-md border border-border bg-popover p-1 text-popover-foreground shadow-md data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0 data-[state=closed]:zoom-out-95 data-[state=open]:zoom-in-95',
                        props.contentClass,
                    )
                "
            >
                <DropdownMenuLabel v-if="label" class="px-2 py-1.5 text-xs font-semibold text-muted-foreground">
                    {{ label }}
                </DropdownMenuLabel>
                <DropdownMenuSeparator v-if="label" class="-mx-1 my-1 h-px bg-border" />

                <template v-for="(item, idx) in items" :key="idx">
                    <DropdownMenuSeparator v-if="item.separator" class="-mx-1 my-1 h-px bg-border" />
                    <DropdownMenuItem
                        v-else
                        :disabled="item.disabled"
                        :class="
                            cn(
                                'relative flex cursor-pointer select-none items-center gap-2 rounded-sm px-2 py-1.5 text-sm outline-none transition-colors focus:bg-accent focus:text-accent-foreground data-[disabled]:pointer-events-none data-[disabled]:opacity-50',
                                item.destructive && 'text-destructive focus:bg-destructive/10 focus:text-destructive',
                            )
                        "
                        @select="emit('select', item)"
                    >
                        <component :is="item.icon" v-if="item.icon" class="size-4 shrink-0" />
                        <span>{{ item.label }}</span>
                    </DropdownMenuItem>
                </template>
            </DropdownMenuContent>
        </DropdownMenuPortal>
    </DropdownMenuRoot>
</template>
