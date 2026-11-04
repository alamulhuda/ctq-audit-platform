<script setup>
import {
    firstDayOfMonth,
    queryFromFilters,
    shiftDate,
    todayString,
} from '@/Support/dashboard';
import { router } from '@inertiajs/vue3';
import { computed, reactive, watch } from 'vue';

const props = defineProps({
    routeName: { type: String, required: true },
    filters: { type: Object, required: true },
    options: { type: Object, required: true },
    focus: { type: Object, default: () => ({ process: null, defect: null }) },
});

const selectClass =
    'block w-full rounded-lg border-gray-300 bg-white py-2 pl-3 pr-8 text-sm text-gray-900 shadow-sm focus:border-brand-500 focus:ring-brand-500';

const local = reactive({
    date_from: props.filters.date_from,
    date_to: props.filters.date_to,
    period: props.filters.period,
    model_id: props.filters.model_id ?? '',
    cell_id: props.filters.cell_id ?? '',
    purchase_order_id: props.filters.purchase_order_id ?? '',
    area_id: props.filters.area_id ?? '',
});

watch(
    () => props.filters,
    (filters) => {
        local.date_from = filters.date_from;
        local.date_to = filters.date_to;
        local.period = filters.period;
        local.model_id = filters.model_id ?? '';
        local.cell_id = filters.cell_id ?? '';
        local.purchase_order_id = filters.purchase_order_id ?? '';
        local.area_id = filters.area_id ?? '';
    },
    { deep: true },
);

const purchaseOrders = computed(() =>
    props.options.purchase_orders.filter(
        (po) =>
            !local.model_id || Number(po.model_id) === Number(local.model_id),
    ),
);

const resolvedPeriodLabel = computed(
    () =>
        props.options.periods.find(
            (period) => period.value === props.filters.resolved_period,
        )?.label ?? '',
);

const hasFocus = computed(
    () => Boolean(props.filters.process_id || props.filters.defect_id),
);

const monthOptions = computed(() => {
    const options = [];
    const now = new Date();

    for (let index = 0; index < 24; index += 1) {
        const date = new Date(now.getFullYear(), now.getMonth() - index, 1);
        const value = `${date.getFullYear()}-${`${date.getMonth() + 1}`.padStart(2, '0')}`;

        options.push({
            value,
            label: date.toLocaleDateString('id-ID', {
                month: 'short',
                year: 'numeric',
            }),
        });
    }

    return options;
});

function applyMonth(value) {
    const [year, month] = value.split('-').map(Number);
    const lastDay = new Date(year, month, 0).getDate();

    local.date_from = `${value}-01`;
    local.date_to = `${value}-${`${lastDay}`.padStart(2, '0')}`;
    apply();
}

function apply(overrides = {}) {
    const query = queryFromFilters(
        {
            ...props.filters,
            ...local,
            model_id: local.model_id || null,
            cell_id: local.cell_id || null,
            purchase_order_id: local.purchase_order_id || null,
            area_id: local.area_id || null,
        },
        overrides,
    );

    router.get(route(props.routeName), query, {
        preserveScroll: true,
        preserveState: true,
        replace: true,
    });
}

function changeModel() {
    local.purchase_order_id = '';
    apply();
}

function useLastDays(days) {
    const dateTo = todayString();
    local.date_to = dateTo;
    local.date_from = shiftDate(dateTo, -(days - 1));
    apply();
}

function useThisMonth() {
    const dateTo = todayString();
    local.date_to = dateTo;
    local.date_from = firstDayOfMonth(dateTo);
    apply();
}

function resetAll() {
    router.get(route(props.routeName), {}, {
        preserveScroll: true,
        preserveState: true,
        replace: true,
    });
}

function clearFocus(key) {
    apply({ [key]: null });
}
</script>

<template>
    <section class="rounded-2xl bg-white p-4 shadow-sm">
        <div class="flex flex-wrap items-end gap-3">
            <div class="min-w-[8.5rem] flex-1">
                <label
                    for="filter-date-from"
                    class="mb-1 block text-xs font-medium text-gray-600"
                >
                    Dari tanggal
                </label>
                <input
                    id="filter-date-from"
                    v-model="local.date_from"
                    type="date"
                    :max="local.date_to"
                    class="block w-full rounded-lg border-gray-300 py-2 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500"
                    @change="apply()"
                />
            </div>

            <div class="min-w-[8.5rem] flex-1">
                <label
                    for="filter-date-to"
                    class="mb-1 block text-xs font-medium text-gray-600"
                >
                    Sampai tanggal
                </label>
                <input
                    id="filter-date-to"
                    v-model="local.date_to"
                    type="date"
                    :min="local.date_from"
                    class="block w-full rounded-lg border-gray-300 py-2 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500"
                    @change="apply()"
                />
            </div>

            <div class="min-w-[9rem] flex-1">
                <label
                    for="filter-period"
                    class="mb-1 block text-xs font-medium text-gray-600"
                >
                    Tampilan
                </label>
                <select
                    id="filter-period"
                    v-model="local.period"
                    :class="selectClass"
                    @change="apply()"
                >
                    <option
                        v-for="period in options.periods"
                        :key="period.value"
                        :value="period.value"
                    >
                        {{
                            period.value === 'auto'
                                ? `Otomatis (${resolvedPeriodLabel})`
                                : period.label
                        }}
                    </option>
                </select>
            </div>

            <div class="min-w-[9rem] flex-1">
                <label
                    for="filter-model"
                    class="mb-1 block text-xs font-medium text-gray-600"
                >
                    Model
                </label>
                <select
                    id="filter-model"
                    v-model="local.model_id"
                    :class="selectClass"
                    @change="changeModel"
                >
                    <option value="">Semua model</option>
                    <option
                        v-for="model in options.models"
                        :key="model.id"
                        :value="model.id"
                    >
                        {{ model.name }}
                    </option>
                </select>
            </div>

            <div class="min-w-[8rem] flex-1">
                <label
                    for="filter-cell"
                    class="mb-1 block text-xs font-medium text-gray-600"
                >
                    Cell
                </label>
                <select
                    id="filter-cell"
                    v-model="local.cell_id"
                    :class="selectClass"
                    @change="apply()"
                >
                    <option value="">Semua cell</option>
                    <option
                        v-for="cell in options.cells"
                        :key="cell.id"
                        :value="cell.id"
                    >
                        {{ cell.name }}
                    </option>
                </select>
            </div>

            <div class="min-w-[10rem] flex-1">
                <label
                    for="filter-area"
                    class="mb-1 block text-xs font-medium text-gray-600"
                >
                    Area
                </label>
                <select
                    id="filter-area"
                    v-model="local.area_id"
                    :class="selectClass"
                    @change="apply()"
                >
                    <option value="">Semua area</option>
                    <option
                        v-for="area in options.areas"
                        :key="area.id"
                        :value="area.id"
                    >
                        {{ area.name }}
                    </option>
                </select>
            </div>

            <div class="min-w-[12rem] flex-1">
                <label
                    for="filter-po"
                    class="mb-1 block text-xs font-medium text-gray-600"
                >
                    PO
                </label>
                <select
                    id="filter-po"
                    v-model="local.purchase_order_id"
                    :class="selectClass"
                    @change="apply()"
                >
                    <option value="">Semua PO</option>
                    <option
                        v-for="po in purchaseOrders"
                        :key="po.id"
                        :value="po.id"
                    >
                        {{ po.po_number
                        }}{{ po.article ? ` — ${po.article}` : '' }}
                    </option>
                </select>
            </div>
        </div>

        <div
            class="mt-3 flex flex-wrap items-center gap-2 border-t border-gray-100 pt-3"
        >
            <span class="text-xs font-medium text-gray-500">Pintasan:</span>
            <button
                type="button"
                class="rounded-full bg-gray-100 px-3 py-1 text-xs font-medium text-gray-700 hover:bg-gray-200"
                @click="useLastDays(7)"
            >
                7 hari
            </button>
            <button
                type="button"
                class="rounded-full bg-gray-100 px-3 py-1 text-xs font-medium text-gray-700 hover:bg-gray-200"
                @click="useLastDays(30)"
            >
                30 hari
            </button>
            <button
                type="button"
                class="rounded-full bg-gray-100 px-3 py-1 text-xs font-medium text-gray-700 hover:bg-gray-200"
                @click="useLastDays(90)"
            >
                90 hari
            </button>
            <button
                type="button"
                class="rounded-full bg-gray-100 px-3 py-1 text-xs font-medium text-gray-700 hover:bg-gray-200"
                @click="useThisMonth"
            >
                Bulan ini
            </button>
            <label for="filter-month" class="ml-2 text-xs font-medium text-gray-500">
                Pilih bulan:
            </label>
            <select
                id="filter-month"
                :value="filters.date_to.slice(0, 7)"
                class="rounded-lg border-gray-300 py-1 pl-2 pr-7 text-xs text-gray-700 focus:border-brand-500 focus:ring-brand-500"
                @change="applyMonth($event.target.value)"
            >
                <option
                    v-for="month in monthOptions"
                    :key="month.value"
                    :value="month.value"
                >
                    {{ month.label }}
                </option>
            </select>
            <button
                type="button"
                class="ml-auto text-xs font-medium text-brand-700 hover:text-brand-900"
                @click="resetAll"
            >
                Reset filter
            </button>
        </div>

        <div
            v-if="hasFocus"
            class="mt-3 flex flex-wrap items-center gap-2 border-t border-gray-100 pt-3"
        >
            <span class="text-xs font-medium text-gray-500">Fokus:</span>
            <button
                v-if="filters.process_id"
                type="button"
                class="inline-flex items-center gap-1 rounded-full bg-brand-50 px-3 py-1 text-xs font-medium text-brand-800 hover:bg-brand-100"
                @click="clearFocus('process_id')"
            >
                Proses: {{ focus.process?.name ?? `#${filters.process_id}` }}
                <span aria-hidden="true">×</span>
            </button>
            <button
                v-if="filters.defect_id"
                type="button"
                class="inline-flex items-center gap-1 rounded-full bg-brand-50 px-3 py-1 text-xs font-medium text-brand-800 hover:bg-brand-100"
                @click="clearFocus('defect_id')"
            >
                Defect: {{ focus.defect?.name ?? `#${filters.defect_id}` }}
                <span aria-hidden="true">×</span>
            </button>
            <span class="text-xs text-gray-400">
                Fokus hanya mempersempit top defect dan temuan.
            </span>
        </div>
    </section>
</template>
