<script setup>
import HorizontalBars from '@/Components/Dashboard/HorizontalBars.vue';
import { computed } from 'vue';

const props = defineProps({
    title: { type: String, required: true },
    tone: { type: String, default: 'rqc' },
    areas: { type: Array, required: true },
    activeId: { type: [Number, String], default: null },
});

defineEmits(['select-item']);

const color = computed(() => (props.tone === 'tqc' ? '#b91c1c' : '#f59e0b'));
const headerClass = computed(() =>
    props.tone === 'tqc' ? 'bg-[#c0392b]' : 'bg-[#f2a33c]',
);
</script>

<template>
    <section class="flex h-full min-h-0 flex-col overflow-hidden rounded-lg border border-slate-300 bg-white shadow-sm">
        <div
            class="flex-none px-3 py-1 text-center text-lg font-black uppercase tracking-wide text-white sm:text-xl"
            :class="headerClass"
        >
            {{ title }}
        </div>

        <div
            v-if="areas.length === 0"
            class="flex min-h-0 flex-1 items-center justify-center px-4 text-center text-xs text-slate-400"
        >
            Belum ada data defect pada rentang ini.
        </div>

        <div
            v-else
            class="grid min-h-0 flex-1 auto-rows-fr gap-2 p-2"
            :class="
                areas.length === 3
                    ? 'sm:grid-cols-3'
                    : areas.length > 1
                        ? 'sm:grid-cols-2'
                        : 'grid-cols-1'
            "
        >
            <div
                v-for="area in areas"
                :key="area.id"
                class="flex min-h-0 flex-col rounded-md border border-slate-200 p-1.5"
            >
                <h4
                    class="flex-none text-center text-xs font-black uppercase tracking-wide text-slate-800"
                >
                    {{ area.name }}
                </h4>
                <div class="min-h-0 flex-1">
                    <HorizontalBars
                        v-if="area.items.length > 0"
                        :items="area.items"
                        :color="color"
                        mode="percent"
                        :active-id="activeId"
                        :item-label="tone === 'tqc' ? 'defect' : 'proses'"
                        fill
                        @select-item="$emit('select-item', $event)"
                    />
                    <div
                        v-else
                        class="flex h-full items-center justify-center text-[10px] text-slate-400"
                    >
                        Belum ada defect
                    </div>
                </div>
            </div>
        </div>
    </section>
</template>
