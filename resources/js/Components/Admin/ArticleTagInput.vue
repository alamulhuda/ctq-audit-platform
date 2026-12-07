<script setup>
import { ref } from 'vue';
import { X } from 'lucide-vue-next';

const props = defineProps({
    modelValue: { type: Array, default: () => [] },
    placeholder: { type: String, default: 'Ketik kode artikel lalu tekan Enter...' },
    id: { type: String, default: '' },
});

const emit = defineEmits(['update:modelValue']);
const draft = ref('');

function commitDraft() {
    const raw = draft.value;
    if (!raw.trim()) return;

    const parts = raw
        .split(/[\n,;]+/)
        .map((s) => s.trim())
        .filter(Boolean);

    if (parts.length === 0) {
        draft.value = '';
        return;
    }

    const existingLower = new Set(props.modelValue.map((v) => String(v).toLowerCase()));
    const next = [...props.modelValue];

    for (const part of parts) {
        if (!existingLower.has(part.toLowerCase())) {
            existingLower.add(part.toLowerCase());
            next.push(part);
        }
    }

    emit('update:modelValue', next);
    draft.value = '';
}

function handleKeydown(event) {
    if (event.key === 'Enter' || event.key === ',' || event.key === ';') {
        event.preventDefault();
        commitDraft();
    } else if (event.key === 'Backspace' && draft.value === '' && props.modelValue.length > 0) {
        emit('update:modelValue', props.modelValue.slice(0, -1));
    }
}

function removeTag(index) {
    emit(
        'update:modelValue',
        props.modelValue.filter((_, idx) => idx !== index),
    );
}
</script>

<template>
    <div
        class="flex min-h-9 flex-wrap items-center gap-1.5 rounded-md border border-input bg-background px-2.5 py-1.5 text-sm shadow-xs focus-within:ring-2 focus-within:ring-ring focus-within:ring-offset-1"
    >
        <span
            v-for="(tag, index) in modelValue"
            :key="`${tag}-${index}`"
            class="inline-flex items-center gap-1 rounded-md bg-primary/15 px-2 py-0.5 font-mono text-xs font-semibold text-primary"
        >
            <span>{{ tag }}</span>
            <button
                type="button"
                class="rounded-sm p-0.5 text-primary/70 transition hover:bg-primary/20 hover:text-primary"
                :aria-label="`Hapus ${tag}`"
                @click="removeTag(index)"
            >
                <X class="size-3" />
            </button>
        </span>

        <input
            :id="id"
            v-model="draft"
            type="text"
            :placeholder="modelValue.length === 0 ? placeholder : 'Tambah artikel...'"
            class="min-w-[120px] flex-1 border-0 bg-transparent p-0 text-xs text-foreground placeholder:text-muted-foreground focus:outline-none focus:ring-0"
            @keydown="handleKeydown"
            @blur="commitDraft"
        />
    </div>
</template>
