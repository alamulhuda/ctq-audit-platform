<script setup>
import {
    countDays,
    formatDateRange,
    queryFromFilters,
    shiftDays,
    todayString,
} from '@/Support/dashboard';
import { router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    filters: { type: Object, required: true },
    options: { type: Object, required: true },
    routeName: { type: String, required: true },
    routeParams: { type: Object, default: () => ({}) },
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

const allDates = computed(() => props.filters.range === 'all');

const presetDays = [7, 14, 30, 60];

const activePreset = computed(() => {
    if (allDates.value) {
        return null;
    }

    const { date_from, date_to } = props.filters;

    if (!date_from || date_to !== todayString()) {
        return null;
    }

    const days = countDays(date_from, date_to);

    return presetDays.includes(days) ? days : null;
});

const rangeText = computed(() =>
    allDates.value
        ? 'Semua tanggal'
        : formatDateRange(props.filters.date_from, props.filters.date_to),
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
        route(props.routeName, {
            ...props.routeParams,
            ...queryFromFilters(props.filters, overrides),
        }),
        {},
        { preserveScroll: true, preserveState: true, replace: true },
    );
}

function applyRange() {
    open.value = false;

    if (!from.value || !to.value) {
        return;
    }

    navigate({ date_from: from.value, date_to: to.value, range: null });
}

function applyPreset(days) {
    const end = todayString();

    from.value = shiftDays(end, -(days - 1));
    to.value = end;
    applyRange();
}

function applyAllDates() {
    open.value = false;

    navigate({ date_from: null, date_to: null, range: 'all' });
}

function applyCell(event) {
    const value = event.target.value;

    navigate({ cell_id: value === '' ? null : Number(value) });
}

function applyPeriod(event) {
    navigate({ period: event.target.value || 'auto' });
}

const resolvedPeriodLabel = computed(
    () =>
        props.options.periods?.find(
            (period) => period.value === props.filters.resolved_period,
        )?.label ?? '',
);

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
                class="inline-flex min-w-[200px] items-center justify-between gap-2 rounded-md border border-[#2f7ed8] bg-[#2f7ed8] px-3 py-1.5 text-left text-xs font-semibold text-white shadow-sm transition hover:bg-[#256bb8]"
                @click.stop="open = !open"
            >
                <span>{{ rangeText }}</span>
                <svg
                    class="h-4 w-4 text-white/80"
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
                <div class="mt-2 grid grid-cols-3 gap-1.5">
                    <button
                        v-for="days in presetDays"
                        :key="days"
                        type="button"
                        class="rounded-md px-2 py-1 text-sm font-semibold transition"
                        :class="
                            activePreset === days
                                ? 'bg-[#2f7ed8] text-white shadow-sm'
                                : 'bg-slate-100 text-slate-700 hover:bg-slate-200'
                        "
                        :aria-pressed="activePreset === days"
                        @click="applyPreset(days)"
                    >
                        {{ days }} hari
                    </button>
                    <button
                        type="button"
                        class="col-span-3 rounded-md px-2 py-1 text-sm font-semibold transition"
                        :class="
                            allDates
                                ? 'bg-[#2f7ed8] text-white shadow-sm'
                                : 'bg-slate-100 text-slate-700 hover:bg-slate-200'
                        "
                        :aria-pressed="allDates"
                        @click="applyAllDates"
                    >
                        Semua tanggal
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
            :value="filters.period ?? 'auto'"
            aria-label="Periode tampilan"
            title="Periode tampilan"
            class="min-w-[128px] rounded-md border border-slate-300 bg-white px-2 py-1 text-sm font-semibold text-slate-700 shadow-sm"
            @change="applyPeriod"
        >
            <option
                v-for="period in options.periods ?? []"
                :key="period.value"
                :value="period.value"
            >
                {{ period.label }}
            </option>
        </select>
        <span
            v-if="filters.period === 'auto' && resolvedPeriodLabel"
            class="rounded-md bg-slate-100 px-2 py-1 text-[10px] font-black uppercase tracking-wide text-slate-500"
            title="Periode hasil mode otomatis"
        >
            {{ resolvedPeriodLabel }}
        </span>

        <select
            v-if="showCell"
            :value="filters.cell_id ?? ''"
            class="min-w-[150px] rounded-md border border-slate-300 bg-white px-2 py-1 text-sm font-semibold text-slate-700 shadow-sm"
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
            class="min-w-[150px] rounded-md border border-slate-300 bg-white px-2 py-1 text-sm font-semibold text-slate-700 shadow-sm"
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
