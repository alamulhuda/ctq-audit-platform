<script setup>
import { formatDateRange, queryFromFilters, shiftDays, todayString } from '@/Support/dashboard';
import { router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    filters: { type: Object, required: true },
    options: { type: Object, required: true },
    routeName: { type: String, required: true },
    showCheckingTime: { type: Boolean, default: false },
    showCell: { type: Boolean, default: true },
});

const open = ref(false);
const rangeRef = ref(null);
const from = ref(props.filters.date_from);
const to = ref(props.filters.date_to);

watch(
    () => [props.filters.date_from, props.filters.date_to],
    ([nextFrom, nextTo]) => {
        from.value = nextFrom;
        to.value = nextTo;
    },
);

const rangeText = computed(() =>
    formatDateRange(props.filters.date_from, props.filters.date_to),
);

const factories = computed(() => {
    const groups = new Map();

    for (const cell of props.options.cells ?? []) {
        const factory = cell.factory || 'Lainnya';
        groups.set(factory, [...(groups.get(factory) ?? []), cell]);
    }

    return Array.from(groups.entries());
});

const checkingTimes = computed(() => props.options.checking_times ?? []);

function navigate(overrides = {}) {
    router.get(
        route(props.routeName),
        queryFromFilters(props.filters, overrides),
        { preserveScroll: true, preserveState: true, replace: true },
    );
}

function applyRange() {
    open.value = false;

    if (!from.value || !to.value) {
        return;
    }

    navigate({ date_from: from.value, date_to: to.value });
}

function applyPreset(days) {
    const end = todayString();

    from.value = shiftDays(end, -(days - 1));
    to.value = end;
    applyRange();
}

function applyCell(event) {
    const value = event.target.value;

    navigate({ cell_id: value === '' ? null : Number(value) });
}

function applyCheckingTime(event) {
    const value = event.target.value;

    navigate({ checking_time: value === '' ? null : value });
}

function closeOnOutside(event) {
    if (rangeRef.value && !rangeRef.value.contains(event.target)) {
        open.value = false;
    }
}

onMounted(() => document.addEventListener('click', closeOnOutside));
onBeforeUnmount(() => document.removeEventListener('click', closeOnOutside));
</script>

<template>
    <div class="flex flex-wrap items-center gap-3">
        <div ref="rangeRef" class="relative">
            <button
                type="button"
                class="inline-flex min-w-[200px] items-center justify-between gap-2 rounded-md border border-slate-300 bg-white px-3 py-1.5 text-left text-xs font-semibold text-slate-700 shadow-sm transition hover:border-slate-400"
                @click.stop="open = !open"
            >
                <span>{{ rangeText }}</span>
                <svg
                    class="h-4 w-4 text-slate-500"
                    viewBox="0 0 20 20"
                    fill="currentColor"
                >
                    <path
                        fill-rule="evenodd"
                        d="M5.23 7.21a.75.75 0 011.06.02L10 11.17l3.71-3.94a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z"
                        clip-rule="evenodd"
                    />
                </svg>
            </button>

            <div
                v-if="open"
                class="absolute left-0 top-full z-40 mt-2 w-[320px] rounded-xl border border-slate-200 bg-white p-4 shadow-xl"
                @click.stop
            >
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">
                    Pilih rentang tanggal
                </p>
                <div class="mt-2 grid grid-cols-4 gap-1.5">
                    <button
                        v-for="days in [7, 14, 30, 60]"
                        :key="days"
                        type="button"
                        class="rounded-md bg-slate-100 px-2 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-200"
                        @click="applyPreset(days)"
                    >
                        {{ days }} hari
                    </button>
                </div>
                <div class="mt-3 grid grid-cols-2 gap-2">
                    <label class="text-xs font-medium text-slate-600">
                        Dari
                        <input
                            v-model="from"
                            type="date"
                            class="mt-1 w-full rounded-md border-slate-300 text-sm"
                        />
                    </label>
                    <label class="text-xs font-medium text-slate-600">
                        Sampai
                        <input
                            v-model="to"
                            type="date"
                            class="mt-1 w-full rounded-md border-slate-300 text-sm"
                        />
                    </label>
                </div>
                <button
                    type="button"
                    class="mt-3 w-full rounded-md bg-brand-600 px-3 py-2 text-sm font-semibold text-white transition hover:bg-brand-700"
                    @click="applyRange"
                >
                    Terapkan
                </button>
            </div>
        </div>

        <select
            v-if="showCell"
            :value="filters.cell_id ?? ''"
            class="min-w-[150px] rounded-md border border-slate-300 bg-white px-2 py-1.5 text-xs font-semibold text-slate-700 shadow-sm"
            @change="applyCell"
        >
            <option value="">FACTORY / CELL</option>
            <optgroup
                v-for="[factory, cells] in factories"
                :key="factory"
                :label="factory"
            >
                <option v-for="cell in cells" :key="cell.id" :value="cell.id">
                    {{ cell.name }}
                </option>
            </optgroup>
        </select>

        <select
            v-if="showCheckingTime"
            :value="filters.checking_time ?? ''"
            class="min-w-[150px] rounded-md border border-slate-300 bg-white px-2 py-1.5 text-xs font-semibold text-slate-700 shadow-sm"
            @change="applyCheckingTime"
        >
            <option value="">CHECKING TIME</option>
            <option
                v-for="time in checkingTimes"
                :key="time.value"
                :value="time.value"
            >
                {{ time.label }}
            </option>
        </select>
    </div>
</template>
