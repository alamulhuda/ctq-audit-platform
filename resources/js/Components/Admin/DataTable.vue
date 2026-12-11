<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp, ArrowUpDown, ChevronDown, ChevronLeft, ChevronRight } from 'lucide-vue-next';
import Card from '@/Components/ui/Card.vue';
import Checkbox from '@/Components/ui/Checkbox.vue';
import Skeleton from '@/Components/ui/Skeleton.vue';
import { cn } from '@/lib/utils';

const props = defineProps({
    columns: { type: Array, required: true },
    rows: { type: Array, required: true },
    pagination: { type: Object, default: null },
    sort: { type: String, default: '' },
    direction: { type: String, default: 'asc' },
    emptyText: { type: String, default: 'Belum ada data.' },
    selectable: { type: Boolean, default: false },
    selectedIds: { type: Array, default: () => [] },
    rowKey: { type: String, default: 'id' },
    groupBy: { type: String, default: '' },
    loading: { type: Boolean, default: false },
    skeletonRows: { type: Number, default: 5 },
});

const reloading = ref(false);
let reloadTimer = null;
let stopStart = null;
let stopFinish = null;

onMounted(() => {
    stopStart = router.on('start', (event) => {
        const visit = event.detail?.visit;
        const isGet = (visit?.method ?? 'get').toLowerCase() === 'get';
        const samePage = (visit?.url?.pathname ?? '') === window.location.pathname;
        clearTimeout(reloadTimer);
        if (isGet && samePage) {
            reloadTimer = setTimeout(() => {
                reloading.value = true;
            }, 80);
        }
    });
    stopFinish = router.on('finish', () => {
        clearTimeout(reloadTimer);
        reloading.value = false;
    });
});

onBeforeUnmount(() => {
    clearTimeout(reloadTimer);
    stopStart?.();
    stopFinish?.();
});

const isLoading = computed(() => props.loading || reloading.value);

const pageLinks = computed(() => {
    const links = props.pagination?.links;
    if (!Array.isArray(links) || links.length <= 2) return [];
    return links.slice(1, -1);
});

const emit = defineEmits(['sort', 'update:selectedIds']);

const defaultCollapsed = ref(false);
const groupOverrides = ref({});

function groupStorageKey() {
    if (typeof window === 'undefined' || !props.groupBy) return null;
    return `datatable:collapsed:${window.location.pathname}:${props.groupBy}`;
}

onMounted(() => {
    const storageKey = groupStorageKey();
    if (!storageKey) return;
    try {
        defaultCollapsed.value = window.sessionStorage.getItem(storageKey) === '1';
    } catch {
        defaultCollapsed.value = false;
    }
});

const groupedRows = computed(() => {
    if (!props.groupBy) return [];
    const groups = [];
    const map = new Map();
    for (const row of props.rows) {
        const key = String(row[props.groupBy] ?? '—');
        let group = map.get(key);
        if (!group) {
            group = { key, rows: [] };
            map.set(key, group);
            groups.push(group);
        }
        group.rows.push(row);
    }
    return groups;
});

function isGroupCollapsed(key) {
    if (Object.prototype.hasOwnProperty.call(groupOverrides.value, key)) {
        return Boolean(groupOverrides.value[key]);
    }
    return defaultCollapsed.value;
}

function toggleGroupCollapse(key) {
    groupOverrides.value = {
        ...groupOverrides.value,
        [key]: !isGroupCollapsed(key),
    };
}

const allGroupsCollapsed = computed(() => {
    if (!groupedRows.value.length) return defaultCollapsed.value;
    return groupedRows.value.every((g) => isGroupCollapsed(g.key));
});

function persistDefaultCollapsed(value) {
    const storageKey = groupStorageKey();
    if (!storageKey) return;
    try {
        window.sessionStorage.setItem(storageKey, value ? '1' : '0');
    } catch {
        // Abaikan jika sessionStorage diblokir.
    }
}

function collapseAllGroups() {
    defaultCollapsed.value = true;
    groupOverrides.value = {};
    persistDefaultCollapsed(true);
}

function expandAllGroups() {
    defaultCollapsed.value = false;
    groupOverrides.value = {};
    persistDefaultCollapsed(false);
}

defineExpose({
    collapseAllGroups,
    expandAllGroups,
    allGroupsCollapsed,
});

function groupCheckState(groupRows) {
    if (!groupRows.length) return false;
    const count = groupRows.filter((row) => props.selectedIds.includes(row[props.rowKey])).length;
    if (count === 0) return false;
    if (count === groupRows.length) return true;
    return 'indeterminate';
}

function toggleGroupSelection(groupRows, val) {
    const ids = groupRows.map((row) => row[props.rowKey]);
    if (val === true) {
        const next = new Set([...props.selectedIds, ...ids]);
        emit('update:selectedIds', [...next]);
    } else {
        const removeSet = new Set(ids);
        emit(
            'update:selectedIds',
            props.selectedIds.filter((item) => !removeSet.has(item)),
        );
    }
}

const headerCheckState = computed(() => {
    if (!props.rows.length) return false;
    const count = props.rows.filter((row) => props.selectedIds.includes(row[props.rowKey])).length;
    if (count === 0) return false;
    if (count === props.rows.length) return true;
    return 'indeterminate';
});

function toggleAll(val) {
    if (val === true) {
        emit(
            'update:selectedIds',
            props.rows.map((row) => row[props.rowKey]),
        );
    } else {
        emit('update:selectedIds', []);
    }
}

function toggleRow(id) {
    if (props.selectedIds.includes(id)) {
        emit(
            'update:selectedIds',
            props.selectedIds.filter((item) => item !== id),
        );
    } else {
        emit('update:selectedIds', [...props.selectedIds, id]);
    }
}

function colSortKey(column) {
    return column.sortKey ?? column.key;
}

function handleSort(column) {
    if (!column.sortable) return;
    const key = colSortKey(column);
    const nextDirection = props.sort === key && props.direction === 'asc' ? 'desc' : 'asc';
    emit('sort', { sort: key, direction: nextDirection });
}
</script>

<template>
    <Card class="overflow-hidden">
        <div v-if="$slots.toolbar" class="border-b border-border bg-card px-4 py-3">
            <slot name="toolbar" />
        </div>

        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-left text-sm">
                <thead>
                    <tr class="border-b border-border bg-muted/40 text-xs font-medium uppercase tracking-wider text-muted-foreground">
                        <th v-if="selectable" class="w-10 px-4 py-2.5">
                            <Checkbox
                                :model-value="headerCheckState"
                                aria-label="Pilih semua"
                                @update:model-value="toggleAll"
                            />
                        </th>
                        <th
                            v-for="col in columns"
                            :key="col.key"
                            :class="
                                cn(
                                    'whitespace-nowrap px-4 py-2.5',
                                    col.align === 'right' && 'text-right',
                                    col.align === 'center' && 'text-center',
                                    col.sortable && 'cursor-pointer select-none hover:text-foreground',
                                )
                            "
                            @click="handleSort(col)"
                        >
                            <span class="inline-flex items-center gap-1">
                                {{ col.label }}
                                <template v-if="col.sortable">
                                    <ArrowUp v-if="sort === colSortKey(col) && direction === 'asc'" class="size-3.5 text-primary" />
                                    <ArrowDown v-else-if="sort === colSortKey(col) && direction === 'desc'" class="size-3.5 text-primary" />
                                    <ArrowUpDown v-else class="size-3.5 opacity-40" />
                                </template>
                            </span>
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border/70">
                    <template v-if="isLoading">
                        <tr v-for="n in skeletonRows" :key="`sk-${n}`">
                            <td v-if="selectable" class="px-4 py-3">
                                <Skeleton class="size-4 rounded-[4px]" />
                            </td>
                            <td v-for="col in columns" :key="col.key" class="px-4 py-3">
                                <Skeleton
                                    class="h-4"
                                    :class="col.align === 'right' ? 'ml-auto w-16' : 'w-3/4'"
                                />
                            </td>
                        </tr>
                    </template>
                    <template v-else>
                    <template v-if="groupBy && rows.length">
                        <template v-for="group in groupedRows" :key="group.key">
                            <tr class="bg-muted/50 hover:bg-muted/70">
                                <td v-if="selectable" class="px-4 py-2">
                                    <Checkbox
                                        :model-value="groupCheckState(group.rows)"
                                        :aria-label="`Pilih semua pada ${group.key}`"
                                        @update:model-value="(val) => toggleGroupSelection(group.rows, val)"
                                    />
                                </td>
                                <td :colspan="columns.length" class="px-4 py-2">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <button
                                            type="button"
                                            class="flex min-w-0 flex-1 items-center gap-2 text-left"
                                            @click="toggleGroupCollapse(group.key)"
                                        >
                                            <ChevronRight
                                                v-if="isGroupCollapsed(group.key)"
                                                class="size-4 shrink-0 text-muted-foreground"
                                            />
                                            <ChevronDown
                                                v-else
                                                class="size-4 shrink-0 text-muted-foreground"
                                            />
                                            <div class="flex flex-wrap items-center gap-2">
                                                <slot
                                                    name="group-header"
                                                    :group-key="group.key"
                                                    :rows="group.rows"
                                                    :collapsed="isGroupCollapsed(group.key)"
                                                    :toggle="() => toggleGroupCollapse(group.key)"
                                                >
                                                    <span class="font-semibold text-foreground">{{ group.key }}</span>
                                                    <span class="text-xs text-muted-foreground">{{ group.rows.length }} baris</span>
                                                </slot>
                                            </div>
                                        </button>
                                        <div v-if="$slots['group-actions']" class="flex shrink-0 items-center gap-1.5">
                                            <slot
                                                name="group-actions"
                                                :group-key="group.key"
                                                :rows="group.rows"
                                                :collapsed="isGroupCollapsed(group.key)"
                                                :toggle="() => toggleGroupCollapse(group.key)"
                                            />
                                        </div>
                                    </div>
                                </td>
                            </tr>
                            <template v-if="!isGroupCollapsed(group.key)">
                                <tr
                                    v-for="row in group.rows"
                                    :key="row[rowKey]"
                                    :class="
                                        cn(
                                            'transition-colors',
                                            selectable && selectedIds.includes(row[rowKey])
                                                ? 'bg-blue-50/70 hover:bg-blue-50 dark:bg-blue-950/35 dark:hover:bg-blue-950/45'
                                                : 'hover:bg-muted/30',
                                        )
                                    "
                                >
                                    <td v-if="selectable" class="px-4 py-2.5">
                                        <Checkbox
                                            :model-value="selectedIds.includes(row[rowKey])"
                                            @update:model-value="() => toggleRow(row[rowKey])"
                                        />
                                    </td>
                                    <td
                                        v-for="col in columns"
                                        :key="col.key"
                                        :class="
                                            cn(
                                                'px-4 py-2.5 align-middle text-foreground',
                                                col.align === 'right' && 'text-right tabular-nums',
                                                col.align === 'center' && 'text-center',
                                                col.nowrap && 'whitespace-nowrap',
                                            )
                                        "
                                    >
                                        <slot :name="`cell-${col.key}`" :row="row" :value="row[col.key]">
                                            {{ row[col.key] ?? '—' }}
                                        </slot>
                                    </td>
                                </tr>
                            </template>
                        </template>
                    </template>
                    <template v-else>
                    <tr
                        v-for="row in rows"
                        :key="row[rowKey]"
                        :class="
                            cn(
                                'transition-colors',
                                selectable && selectedIds.includes(row[rowKey])
                                    ? 'bg-blue-50/70 hover:bg-blue-50 dark:bg-blue-950/35 dark:hover:bg-blue-950/45'
                                    : 'hover:bg-muted/30',
                            )
                        "
                    >
                        <td v-if="selectable" class="px-4 py-2.5">
                            <Checkbox
                                :model-value="selectedIds.includes(row[rowKey])"
                                @update:model-value="() => toggleRow(row[rowKey])"
                            />
                        </td>
                        <td
                            v-for="col in columns"
                            :key="col.key"
                            :class="
                                cn(
                                    'px-4 py-2.5 align-middle text-foreground',
                                    col.align === 'right' && 'text-right tabular-nums',
                                    col.align === 'center' && 'text-center',
                                    col.nowrap && 'whitespace-nowrap',
                                )
                            "
                        >
                            <slot :name="`cell-${col.key}`" :row="row" :value="row[col.key]">
                                {{ row[col.key] ?? '—' }}
                            </slot>
                        </td>
                    </tr>
                    </template>
                    <tr v-if="!rows.length">
                        <td :colspan="columns.length + (selectable ? 1 : 0)" class="px-4 py-10 text-center text-sm text-muted-foreground">
                            {{ emptyText }}
                        </td>
                    </tr>
                    </template>
                </tbody>
            </table>
        </div>

        <div
            v-if="pagination && pagination.last_page > 1"
            class="flex flex-col items-center justify-between gap-2 border-t border-border bg-muted/20 px-4 py-2.5 text-xs text-muted-foreground sm:flex-row"
        >
            <div>
                Menampilkan <span class="font-medium text-foreground">{{ pagination.from ?? 0 }}</span>
                – <span class="font-medium text-foreground">{{ pagination.to ?? 0 }}</span>
                dari <span class="font-medium text-foreground">{{ pagination.total }}</span> data
            </div>
            <div class="flex items-center gap-1">
                <Link
                    v-if="pagination.prev_page_url"
                    :href="pagination.prev_page_url"
                    preserve-state
                    preserve-scroll
                    class="inline-flex h-8 items-center gap-1 rounded-md border border-border bg-card px-2.5 text-foreground hover:bg-accent"
                >
                    <ChevronLeft class="size-3.5" />
                    Sebelumnya
                </Link>
                <span v-else class="inline-flex h-8 items-center gap-1 rounded-md border border-border/60 px-2.5 opacity-40">
                    <ChevronLeft class="size-3.5" />
                    Sebelumnya
                </span>

                <div v-if="pageLinks.length" class="hidden items-center gap-1 sm:flex">
                    <template v-for="(link, idx) in pageLinks" :key="`${link.label}-${idx}`">
                        <span
                            v-if="!link.url"
                            class="inline-flex h-8 min-w-8 items-center justify-center px-1.5 text-muted-foreground"
                        >
                            {{ link.label }}
                        </span>
                        <Link
                            v-else
                            :href="link.url"
                            preserve-state
                            preserve-scroll
                            :class="
                                cn(
                                    'inline-flex h-8 min-w-8 items-center justify-center rounded-md border px-2 font-medium transition-colors',
                                    link.active
                                        ? 'border-primary bg-primary text-primary-foreground'
                                        : 'border-border bg-card text-foreground hover:bg-accent',
                                )
                            "
                        >
                            {{ link.label }}
                        </Link>
                    </template>
                </div>

                <span class="px-2 font-medium text-foreground sm:hidden">
                    {{ pagination.current_page }} / {{ pagination.last_page }}
                </span>

                <Link
                    v-if="pagination.next_page_url"
                    :href="pagination.next_page_url"
                    preserve-state
                    preserve-scroll
                    class="inline-flex h-8 items-center gap-1 rounded-md border border-border bg-card px-2.5 text-foreground hover:bg-accent"
                >
                    Berikutnya
                    <ChevronRight class="size-3.5" />
                </Link>
                <span v-else class="inline-flex h-8 items-center gap-1 rounded-md border border-border/60 px-2.5 opacity-40">
                    Berikutnya
                    <ChevronRight class="size-3.5" />
                </span>
            </div>
        </div>
    </Card>
</template>
