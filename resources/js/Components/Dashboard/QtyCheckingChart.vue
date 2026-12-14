<script setup>
import { formatNumber, formatPercent } from '@/Support/dashboard';
import { computed } from 'vue';

const props = defineProps({
    items: { type: Array, required: true },
});

// Sampel dan defect memakai skala yang sama supaya batang defect tidak
// terlihat lebih tinggi hanya karena penyebutnya berbeda.
const maxValue = computed(() =>
    Math.max(
        1,
        ...props.items.flatMap((item) => [Number(item.sample) || 0, Number(item.defect) || 0]),
    ),
);

function barHeight(value) {
    if (!value) {
        return '0%';
    }

    // Sisakan ruang di atas batang untuk angka qty.
    return `${Math.max(1.5, (Number(value) / maxValue.value) * 90)}%`;
}
</script>

<template>
    <div class="grid h-full min-h-0 grid-cols-2 gap-2">
        <div
            v-for="item in items"
            :key="item.value"
            class="flex h-full min-h-0 flex-col rounded-md border border-slate-200 px-1.5 py-2"
        >
            <p class="flex-none text-center text-[11px] font-black uppercase leading-tight tracking-wide text-slate-700">
                <span class="block">Qty Checking</span>
                <span class="block">{{ item.label }}</span>
            </p>
            <p class="mt-0.5 flex-none text-center text-[10px] font-medium text-slate-500">
                {{ formatPercent(item.defect_rate, 2) }} defect
            </p>

            <div class="mt-1 flex min-h-0 flex-1 items-stretch justify-center gap-2">
                <div class="flex min-h-0 w-10 flex-col">
                    <div class="relative flex-1">
                        <div
                            class="absolute inset-x-1 bottom-0 rounded-t bg-[#5b9bd5]"
                            :style="{ height: barHeight(item.sample) }"
                        >
                            <span class="absolute -top-4 left-0 right-0 text-center text-[9px] font-bold text-blue-700">
                                {{ item.sample ? formatNumber(item.sample) : '—' }}
                            </span>
                        </div>
                    </div>
                    <span class="mt-1 text-center text-[9px] font-semibold text-slate-500">
                        SAMPEL
                    </span>
                </div>

                <div class="flex min-h-0 w-10 flex-col">
                    <div class="relative flex-1">
                        <div
                            class="absolute inset-x-1 bottom-0 rounded-t bg-[#c0392b]"
                            :style="{ height: barHeight(item.defect) }"
                        >
                            <span class="absolute -top-4 left-0 right-0 text-center text-[9px] font-bold text-red-700">
                                {{ item.defect ? formatNumber(item.defect) : 0 }}
                            </span>
                        </div>
                    </div>
                    <span class="mt-1 text-center text-[9px] font-semibold text-slate-500">
                        DEFECT
                    </span>
                </div>
            </div>

            <p class="mt-1 flex-none text-center text-[10px] font-black uppercase tracking-wide text-slate-700">
                {{ item.label }}
            </p>
        </div>
    </div>
</template>
