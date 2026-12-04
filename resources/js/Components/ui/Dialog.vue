<script setup>
import {
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogOverlay,
    DialogPortal,
    DialogRoot,
    DialogTitle,
} from 'reka-ui';
import { X } from 'lucide-vue-next';
import { cn } from '@/lib/utils';

const open = defineModel('open', { type: Boolean, default: false });

const props = defineProps({
    title: { type: String, default: '' },
    description: { type: String, default: '' },
    contentClass: { type: String, default: '' },
});
</script>

<template>
    <DialogRoot v-model:open="open">
        <DialogPortal>
            <DialogOverlay
                class="fixed inset-0 z-50 bg-slate-950/50 backdrop-blur-[1px] data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0"
            />
            <DialogContent
                :class="
                    cn(
                        'admin-content fixed left-1/2 top-1/2 z-50 grid w-full max-w-lg -translate-x-1/2 -translate-y-1/2 gap-4 rounded-xl border border-border bg-card p-6 text-card-foreground shadow-xl duration-200 data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0 data-[state=closed]:zoom-out-95 data-[state=open]:zoom-in-95',
                        props.contentClass,
                    )
                "
            >
                <div v-if="title || description" class="flex flex-col gap-1 pr-6">
                    <DialogTitle v-if="title" class="text-base font-semibold tracking-tight text-foreground">
                        {{ title }}
                    </DialogTitle>
                    <DialogDescription v-if="description" class="text-sm text-muted-foreground">
                        {{ description }}
                    </DialogDescription>
                </div>

                <slot />

                <div v-if="$slots.footer" class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    <slot name="footer" />
                </div>

                <DialogClose
                    class="absolute right-4 top-4 rounded-md p-1 text-muted-foreground opacity-70 transition-opacity hover:bg-accent hover:opacity-100 focus:outline-none focus:ring-2 focus:ring-ring"
                    aria-label="Tutup"
                >
                    <X class="size-4" />
                </DialogClose>
            </DialogContent>
        </DialogPortal>
    </DialogRoot>
</template>
