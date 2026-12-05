<script setup>
import { computed, reactive, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Download,
    Eye,
    MoreHorizontal,
    Pencil,
    Plus,
    RotateCcw,
    Trash2,
    Upload,
} from 'lucide-vue-next';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/Admin/PageHeader.vue';
import DataTable from '@/Components/Admin/DataTable.vue';
import ConfirmDialog from '@/Components/Admin/ConfirmDialog.vue';
import Badge from '@/Components/ui/Badge.vue';
import Button from '@/Components/ui/Button.vue';
import DateRangePicker from '@/Components/ui/DateRangePicker.vue';
import DropdownMenu from '@/Components/ui/DropdownMenu.vue';
import Select from '@/Components/ui/Select.vue';

const props = defineProps({
    inspections: { type: Object, required: true },
    modelTabs: { type: Array, required: true },
    filters: { type: Object, required: true },
    options: { type: Object, required: true },
});

const filterForm = reactive({
    model_id: props.filters.model_id ? String(props.filters.model_id) : '',
    from: props.filters.from ?? '',
    to: props.filters.to ?? '',
    checking_time: props.filters.checking_time ?? '',
    cell_id: props.filters.cell_id ? String(props.filters.cell_id) : '',
    area_id: props.filters.area_id ? String(props.filters.area_id) : '',
    user_id: props.filters.user_id ? String(props.filters.user_id) : '',
});

const selectedIds = ref([]);

function buildQuery() {
    const q = {};
    Object.entries(filterForm).forEach(([k, v]) => {
        if (v !== '' && v !== null && v !== undefined) q[k] = v;
    });
    return q;
}

function applyFilters() {
    router.get('/admin-v2/rqc-inspections', buildQuery(), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

function resetFilters() {
    filterForm.from = '';
    filterForm.to = '';
    filterForm.checking_time = '';
    filterForm.cell_id = '';
    filterForm.area_id = '';
    filterForm.user_id = '';
    applyFilters();
}

const exportUrl = computed(() => {
    const params = new URLSearchParams(buildQuery()).toString();
    return params ? `/admin-v2/rqc-inspections/export-xlsx?${params}` : '/admin-v2/rqc-inspections/export-xlsx';
});

const cellOptions = computed(() => [
    { value: '', label: 'Semua cell' },
    ...props.options.cells.map((c) => ({ value: String(c.id), label: c.name })),
]);

const areaOptions = computed(() => [
    { value: '', label: 'Semua area' },
    ...props.options.areas.map((a) => ({ value: String(a.id), label: a.name })),
]);

const rovingOptions = computed(() => [
    { value: '', label: 'Semua roving' },
    ...props.options.rovings.map((r) => ({ value: String(r.id), label: r.nik ? `${r.name} (${r.nik})` : r.name })),
]);

const checkingTimeOptions = computed(() => [
    { value: '', label: 'Semua waktu' },
    ...Object.entries(props.options.checkingTimes).map(([k, v]) => ({ value: k, label: v })),
]);

function handleSort({ sort, direction }) {
    router.get(
        '/admin-v2/rqc-inspections',
        { ...buildQuery(), sort, direction },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

const columns = [
    { key: 'inspected_date', label: 'Tanggal', nowrap: true, sortable: true },
    { key: 'checking_time', label: 'Waktu', sortable: true },
    { key: 'cell_name', sortKey: 'cell', label: 'Cell', sortable: true },
    { key: 'model_name', sortKey: 'model', label: 'Model & Area', sortable: true },
    { key: 'po_number', sortKey: 'po', label: 'PO & Artikel', sortable: true },
    { key: 'roving_name', sortKey: 'roving', label: 'Roving', sortable: true },
    { key: 'defect_rate', sortKey: 'defect', label: 'Defect / Sampel', align: 'right', sortable: true },
    { key: 'actions', label: '', align: 'right' },
];

// Single & Bulk delete
const deleteOpen = ref(false);
const deleteMode = ref('single');
const deleteTarget = ref(null);
const deleting = ref(false);

function handleRowMenu(row, item) {
    if (item.key === 'show') router.visit(`/admin-v2/rqc-inspections/${row.id}`);
    else if (item.key === 'edit') router.visit(`/admin-v2/rqc-inspections/${row.id}/edit`);
    else if (item.key === 'delete') {
        deleteMode.value = 'single';
        deleteTarget.value = row;
        deleteOpen.value = true;
    }
}

function askBulkDelete() {
    deleteMode.value = 'bulk';
    deleteOpen.value = true;
}

function confirmDelete() {
    deleting.value = true;
    if (deleteMode.value === 'bulk') {
        router.post(
            '/admin-v2/rqc-inspections/bulk-destroy',
            { ids: selectedIds.value },
            {
                preserveScroll: true,
                onFinish: () => {
                    deleting.value = false;
                    deleteOpen.value = false;
                    selectedIds.value = [];
                },
            },
        );
    } else if (deleteTarget.value) {
        router.delete(`/admin-v2/rqc-inspections/${deleteTarget.value.id}`, {
            preserveScroll: true,
            onFinish: () => {
                deleting.value = false;
                deleteOpen.value = false;
                deleteTarget.value = null;
            },
        });
    }
}
</script>

<template>
    <Head title="Input Data RQC — Admin Panel" />

    <AdminLayout title="Input Data RQC">
        <PageHeader
            title="Riwayat & Input Data RQC"
            description="Kelola sesi inspeksi RQC, koreksi temuan defect, impor template XLSX, dan ekspor XLSX sesuai filter aktif."
        >
            <template #actions>
                <Button as="a" :href="exportUrl" variant="outline" size="sm">
                    <Download class="size-4" />
                    Ekspor XLSX
                </Button>
                <Link
                    href="/admin-v2/rqc-import"
                    class="inline-flex h-8 items-center gap-1.5 rounded-md border border-input bg-card px-3 text-xs font-medium text-foreground shadow-sm hover:bg-accent"
                >
                    <Upload class="size-3.5" />
                    Impor XLSX
                </Link>
                <Link
                    href="/admin-v2/rqc-inspections/create"
                    class="inline-flex h-8 items-center gap-1.5 rounded-md bg-primary px-3 text-xs font-medium text-primary-foreground shadow-sm hover:bg-primary/90"
                >
                    <Plus class="size-4" />
                    Tambah Input RQC
                </Link>
            </template>
        </PageHeader>

        <!-- Model Tabs -->
        <div class="mb-4 flex flex-wrap gap-1 rounded-lg border border-border bg-card p-1 shadow-sm">
            <button
                type="button"
                class="rounded-md px-3 py-1 text-xs font-medium transition-colors"
                :class="
                    filterForm.model_id === ''
                        ? 'bg-primary text-primary-foreground shadow-sm'
                        : 'text-muted-foreground hover:bg-accent hover:text-foreground'
                "
                @click="
                    filterForm.model_id = '';
                    applyFilters();
                "
            >
                Semua Model
            </button>
            <button
                v-for="m in modelTabs"
                :key="m.id"
                type="button"
                class="rounded-md px-3 py-1 text-xs font-medium transition-colors"
                :class="
                    filterForm.model_id === String(m.id)
                        ? 'bg-primary text-primary-foreground shadow-sm'
                        : 'text-muted-foreground hover:bg-accent hover:text-foreground'
                "
                @click="
                    filterForm.model_id = String(m.id);
                    applyFilters();
                "
            >
                {{ m.name }}
            </button>
        </div>

        <DataTable
            v-model:selected-ids="selectedIds"
            :columns="columns"
            :rows="inspections.data"
            :pagination="inspections"
            :sort="filters.sort || 'inspected_date'"
            :direction="filters.direction || 'desc'"
            selectable
            empty-text="Belum ada sesi RQC yang cocok dengan filter."
            @sort="handleSort"
        >
            <template #toolbar>
                <div class="space-y-2.5">
                    <div class="flex flex-wrap items-center gap-2">
                        <div class="w-full sm:w-[275px]">
                            <DateRangePicker
                                v-model:from="filterForm.from"
                                v-model:to="filterForm.to"
                                placeholder="Rentang tanggal..."
                                @change="applyFilters"
                            />
                        </div>
                        <div class="w-[calc(50%-0.25rem)] sm:w-[140px]">
                            <Select v-model="filterForm.checking_time" :options="checkingTimeOptions" placeholder="Semua waktu" @change="applyFilters" />
                        </div>
                        <div class="w-[calc(50%-0.25rem)] sm:w-[135px]">
                            <Select v-model="filterForm.cell_id" :options="cellOptions" placeholder="Semua cell" @change="applyFilters" />
                        </div>
                        <div class="w-[calc(50%-0.25rem)] sm:w-[150px]">
                            <Select v-model="filterForm.area_id" :options="areaOptions" placeholder="Semua area" @change="applyFilters" />
                        </div>
                        <div class="min-w-[160px] flex-1">
                            <Select v-model="filterForm.user_id" :options="rovingOptions" placeholder="Semua roving" @change="applyFilters" />
                        </div>
                        <Button variant="outline" size="icon" class="shrink-0" title="Reset filter" @click="resetFilters">
                            <RotateCcw class="size-4" />
                        </Button>
                    </div>

                    <div v-if="selectedIds.length" class="flex items-center justify-between rounded-md border border-destructive/30 bg-destructive/10 px-3 py-2">
                        <span class="text-xs font-medium text-foreground">{{ selectedIds.length }} sesi dipilih</span>
                        <Button variant="destructive" size="sm" @click="askBulkDelete">
                            <Trash2 class="size-3.5" />
                            Hapus Terpilih
                        </Button>
                    </div>
                </div>
            </template>

            <template #cell-inspected_date="{ row }">
                <Link :href="`/admin-v2/rqc-inspections/${row.id}`" class="font-medium text-foreground hover:text-primary hover:underline">
                    {{ row.inspected_date }}
                </Link>
            </template>

            <template #cell-checking_time="{ row }">
                <Badge :variant="row.checking_time === 'MORNING' ? 'info' : 'warning'">
                    {{ row.checking_time_label }}
                </Badge>
            </template>

            <template #cell-cell_name="{ row }">
                <span class="font-mono text-xs font-medium">{{ row.cell_name }}</span>
            </template>

            <template #cell-model_name="{ row }">
                <div class="font-medium text-foreground">{{ row.model_name }}</div>
                <div v-if="row.areas.length" class="mt-0.5 text-xs text-muted-foreground">
                    {{ row.areas.join(' · ') }}
                </div>
            </template>

            <template #cell-po_number="{ row }">
                <div class="font-mono text-xs font-medium text-foreground">{{ row.po_number }}</div>
                <div v-if="row.article" class="mt-0.5 font-mono text-xs text-muted-foreground">
                    {{ row.article }}
                </div>
            </template>

            <template #cell-defect_rate="{ row }">
                <div class="flex flex-col items-end gap-0.5">
                    <Badge :variant="row.over_threshold ? 'destructive' : row.total_defect > 0 ? 'warning' : 'success'">
                        {{ row.defect_rate }}%
                    </Badge>
                    <span class="text-xs text-muted-foreground tabular-nums">
                        {{ row.total_defect }} / {{ row.sample_size }} pcs
                    </span>
                </div>
            </template>

            <template #cell-actions="{ row }">
                <DropdownMenu
                    :items="[
                        { key: 'show', label: 'Lihat detail', icon: Eye },
                        { key: 'edit', label: 'Koreksi sesi', icon: Pencil },
                        { separator: true },
                        { key: 'delete', label: 'Hapus sesi', icon: Trash2, destructive: true },
                    ]"
                    @select="(item) => handleRowMenu(row, item)"
                >
                    <template #trigger>
                        <Button variant="ghost" size="icon"><MoreHorizontal class="size-4" /></Button>
                    </template>
                </DropdownMenu>
            </template>
        </DataTable>

        <ConfirmDialog
            v-model:open="deleteOpen"
            :title="deleteMode === 'bulk' ? `Hapus ${selectedIds.length} sesi terpilih?` : 'Hapus sesi RQC?'"
            description="Item proses, defect, dan area dari sesi ini akan ikut terhapus permanen dan tercatat di activity log."
            confirm-label="Ya, hapus"
            :processing="deleting"
            @confirm="confirmDelete"
        />
    </AdminLayout>
</template>
