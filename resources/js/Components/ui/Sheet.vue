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
                class="fixed inset-0 z-50 bg-slate-950/45 backdrop-blur-[1px] data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0"
            />
            <DialogContent
                :class="
                    cn(
                        'admin-content fixed inset-y-0 right-0 z-50 flex h-full w-full max-w-md flex-col border-l border-border bg-card text-card-foreground shadow-2xl duration-200 data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:slide-out-to-right data-[state=open]:slide-in-from-right',
                        props.contentClass,
                    )
                "
            >
                <div class="flex items-start justify-between gap-4 border-b border-border px-6 py-4">
                    <div class="min-w-0">
                        <DialogTitle v-if="title" class="text-base font-semibold tracking-tight text-foreground">
                            {{ title }}
                        </DialogTitle>
                        <DialogDescription v-if="description" class="mt-0.5 text-sm text-muted-foreground">
                            {{ description }}
                        </DialogDescription>
                    </div>
                    <DialogClose
                        class="rounded-md p-1 text-muted-foreground transition-colors hover:bg-accent hover:text-foreground focus:outline-none focus:ring-2 focus:ring-ring"
                        aria-label="Tutup"
                    >
                        <X class="size-4" />
                    </DialogClose>
                </div>

                <div class="flex-1 overflow-y-auto px-6 py-5">
                    <slot />
                </div>

                <div v-if="$slots.footer" class="flex items-center justify-end gap-2 border-t border-border bg-muted/20 px-6 py-3.5">
                    <slot name="footer" />
                </div>
            </DialogContent>
        </DialogPortal>
    </DialogRoot>
</template>
