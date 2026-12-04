<script setup>
import Dialog from '@/Components/ui/Dialog.vue';
import Button from '@/Components/ui/Button.vue';

const open = defineModel('open', { type: Boolean, default: false });

defineProps({
    title: { type: String, default: 'Konfirmasi tindakan' },
    description: { type: String, default: '' },
    confirmLabel: { type: String, default: 'Ya, lanjutkan' },
    cancelLabel: { type: String, default: 'Batal' },
    destructive: { type: Boolean, default: true },
    processing: { type: Boolean, default: false },
});

const emit = defineEmits(['confirm']);
</script>

<template>
    <Dialog v-model:open="open" :title="title" :description="description" content-class="max-w-md">
        <template #footer>
            <Button variant="outline" :disabled="processing" @click="open = false">
                {{ cancelLabel }}
            </Button>
            <Button
                :variant="destructive ? 'destructive' : 'default'"
                :disabled="processing"
                @click="emit('confirm')"
            >
                {{ processing ? 'Memproses...' : confirmLabel }}
            </Button>
        </template>
    </Dialog>
</template>
