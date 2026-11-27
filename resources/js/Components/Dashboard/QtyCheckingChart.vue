<script setup>
import { formatNumber, formatPercent } from '@/Support/dashboard';
import { computed } from 'vue';

const props = defineProps({
    items: { type: Array, required: true },
});

const maxSample = computed(() =>
    Math.max(1, ...props.items.map((item) => Number(item.sample) || 0)),
);
const maxDefect = computed(() =>
    Math.max(1, ...props.items.map((item) => Number(item.defect) || 0)),
);

function sampleHeight(item) {
    if (!item.sample) {
        return '0%';
    }

    return `${Math.max(4, (item.sample / maxSample.value) * 100)}%`;
}

function defectHeight(item) {
    if (!item.defect) {
        return '0%';
    }

    return `${Math.max(4, (item.defect / maxDefect.value) * 100)}%`;
}
</script>

<template>
    <div class="grid h-full min-h-0 grid-cols-2 gap-2">
        <div
            v-for="item in items"
            :key="item.value"
            class="flex h-full min-h-0 flex-col rounded-md border border-slate-200 p-1.5"
        >
            <p class="text-center text-[11px] font-black uppercase tracking-wide text-slate-700">
                Qty Checking {{ item.label }}
            </p>
            <p class="mt-0.5 text-center text-[10px] font-medium text-slate-500">
                {{ formatPercent(item.defect_rate, 2) }} defect
            </p>

            <div class="mt-1 flex min-h-0 flex-1 items-stretch gap-2">
                <div class="flex flex-1 flex-col">
                    <span class="text-center text-[9px] font-bold text-blue-700">
                        {{ item.sample ? formatNumber(item.sample) : '—' }}
                    </span>
                    <div class="relative mt-1 flex-1">
                        <div
                            class="absolute inset-x-1 bottom-0 rounded-t bg-[#5b9bd5]"
                            :style="{ height: sampleHeight(item) }"
                        />
                    </div>
                    <span class="mt-1 text-center text-[9px] font-semibold text-slate-500">
                        SAMPEL
                    </span>
                </div>

                <div class="flex w-8 flex-col">
                    <span class="text-center text-[9px] font-bold text-red-700">
                        {{ item.defect ? formatNumber(item.defect) : 0 }}
                    </span>
                    <div class="relative mt-1 flex-1">
                        <div
                            class="absolute inset-x-0.5 bottom-0 rounded-t bg-[#c0392b]"
                            :style="{ height: defectHeight(item) }"
                        />
                    </div>
                    <span class="mt-1 text-center text-[9px] font-semibold text-slate-500">
                        DEFECT
                    </span>
                </div>
            </div>

            <p class="mt-1 text-center text-[10px] font-black uppercase tracking-wide text-slate-700">
                {{ item.label }}
            </p>
        </div>
    </div>
</template>
