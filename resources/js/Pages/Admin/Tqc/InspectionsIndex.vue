<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Calendar, ChevronsDownUp, ChevronsUpDown, MoreHorizontal, Pencil, Plus, RotateCcw, Search, SlidersHorizontal, Trash2 } from 'lucide-vue-next';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/Admin/PageHeader.vue';
import DataTable from '@/Components/Admin/DataTable.vue';
import ConfirmDialog from '@/Components/Admin/ConfirmDialog.vue';
import Badge from '@/Components/ui/Badge.vue';
import Button from '@/Components/ui/Button.vue';
import DatePicker from '@/Components/ui/DatePicker.vue';
import DateRangePicker from '@/Components/ui/DateRangePicker.vue';
import Dialog from '@/Components/ui/Dialog.vue';
import DropdownMenu from '@/Components/ui/DropdownMenu.vue';
import Input from '@/Components/ui/Input.vue';
import Label from '@/Components/ui/Label.vue';
import Select from '@/Components/ui/Select.vue';
import Sheet from '@/Components/ui/Sheet.vue';

const props = defineProps({
    defects: { type: Object, required: true },
    filters: { type: Object, required: true },
    options: { type: Object, required: true },
});

const filterForm = reactive({
    search: props.filters.search ?? '',
    from: props.filters.from ?? '',
    to: props.filters.to ?? '',
    cell_id: props.filters.cell_id ? String(props.filters.cell_id) : '',
    model_id: props.filters.model_id ? String(props.filters.model_id) : '',
    category: props.filters.category ?? '',
});

let timer = null;
watch(
    () => filterForm.search,
    () => {
        clearTimeout(timer);
        timer = setTimeout(applyFilters, 280);
    },
);

function applyFilters() {
    const q = {};
    Object.entries(filterForm).forEach(([k, v]) => {
        if (v !== '' && v !== null) q[k] = v;
    });
    router.get('/admin/tqc-inspections', q, { preserveState: true, preserveScroll: true, replace: true });
}

function resetFilters() {
    filterForm.search = '';
    filterForm.from = '';
    filterForm.to = '';
    filterForm.cell_id = '';
    filterForm.model_id = '';
    filterForm.category = '';
    applyFilters();
}

const cellOptions = computed(() => [
    { value: '', label: 'Semua cell' },
    ...props.options.cells.map((c) => ({ value: String(c.id), label: c.name })),
]);

const modelOptions = computed(() => [
    { value: '', label: 'Semua model' },
    ...props.options.models.map((m) => ({ value: String(m.id), label: m.name })),
]);

const categoryOptions = computed(() => [
    { value: '', label: 'Semua kategori' },
    ...props.options.categories.map((c) => ({ value: c, label: c })),
]);

const orderSelectOptions = computed(() =>
    props.options.orders.map((o) => ({
        value: String(o.id),
        label: o.article ? `${o.po_number} · ${o.article}` : o.po_number,
    })),
);

const cellSelectOptions = computed(() =>
    props.options.cells.map((c) => ({
        value: String(c.id),
        label: c.factory ? `${c.name} · ${c.factory}` : c.name,
    })),
);

function handleSort({ sort, direction }) {
    const q = {};
    Object.entries(filterForm).forEach(([k, v]) => {
        if (v !== '' && v !== null) q[k] = v;
    });
    router.get('/admin/tqc-inspections', { ...q, sort, direction }, { preserveState: true, preserveScroll: true, replace: true });
}

const columns = [
    { key: 'inspected_date_label', sortKey: 'inspected_date', label: 'Tanggal & Jam', nowrap: true, sortable: true },
    { key: 'cell_name', sortKey: 'cell', label: 'Cell', sortable: true },
    { key: 'model_name', sortKey: 'po', label: 'Model & PO', sortable: true },
    { key: 'category', label: 'Kategori', sortable: true },
    { key: 'defect_name', label: 'Defect', sortable: true },
    { key: 'qty', label: 'Qty', align: 'right', sortable: true },
    { key: 'actions', label: '', align: 'right' },
];

// Tambah defect manual
const createOpen = ref(false);
const createForm = useForm({
    inspected_date: new Date().toISOString().slice(0, 10),
    time_start: '08:00',
    cell_id: '',
    purchase_order_id: '',
    seq: 1,
    category: '',
    defect_name: '',
    defect_code: '',
    qty: 1,
});

function submitCreate() {
    createForm.post('/admin/tqc-inspections', {
        preserveScroll: true,
        onSuccess: () => {
            createOpen.value = false;
            createForm.reset('defect_name', 'defect_code', 'qty');
            createForm.qty = 1;
        },
    });
}

// Ubah defect
const defectDialogOpen = ref(false);
const editingDefect = ref(null);
const defectForm = useForm({ defect_name: '', defect_code: '', qty: 1 });

function openEditDefect(row) {
    editingDefect.value = row;
    defectForm.clearErrors();
    defectForm.defect_name = row.defect_name;
    defectForm.defect_code = row.defect_code ?? '';
    defectForm.qty = row.qty;
    defectDialogOpen.value = true;
}

function submitEditDefect() {
    if (!editingDefect.value) return;
    defectForm.put(`/admin/tqc-defects/${editingDefect.value.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            defectDialogOpen.value = false;
        },
    });
}

// Ubah header pemeriksaan (dipicu dari header grup tanggal)
const tableRef = ref(null);
const headerDialogOpen = ref(false);
const editingHeaderId = ref(null);
const groupHeaderRows = ref([]);
const headerForm = useForm({
    inspected_date: '',
    time_start: '',
    cell_id: '',
    purchase_order_id: '',
    seq: 1,
    category: '',
});

const headerInspectionOptions = computed(() =>
    groupHeaderRows.value.map((row) => ({
        value: String(row.inspection_id),
        label: `${row.hour_label || row.time_start || '—'} · ${row.cell_name || '—'} · ${row.po_number || '—'} (Seq ${row.seq ?? 1})`,
    })),
);

function populateHeaderForm(row) {
    if (!row) return;
    editingHeaderId.value = row.inspection_id;
    headerForm.clearErrors();
    headerForm.inspected_date = row.inspected_date ?? '';
    headerForm.time_start = row.time_start ?? '';
    headerForm.cell_id = row.cell_id ? String(row.cell_id) : '';
    headerForm.purchase_order_id = row.purchase_order_id ? String(row.purchase_order_id) : '';
    headerForm.seq = row.seq ?? 1;
    headerForm.category = row.category ?? '';
}

function openEditHeaderForGroup(groupRows) {
    const uniqueByInspection = [];
    const seen = new Set();
    for (const r of groupRows) {
        if (!r.inspection_id || seen.has(r.inspection_id)) continue;
        seen.add(r.inspection_id);
        uniqueByInspection.push(r);
    }
    if (!uniqueByInspection.length) return;
    groupHeaderRows.value = uniqueByInspection;
    populateHeaderForm(uniqueByInspection[0]);
    headerDialogOpen.value = true;
}

function handleSelectHeaderInspection(val) {
    const found = groupHeaderRows.value.find((r) => String(r.inspection_id) === String(val));
    if (found) populateHeaderForm(found);
}

function toggleAllGroups() {
    if (!tableRef.value) return;
    if (tableRef.value.allGroupsCollapsed) {
        tableRef.value.expandAllGroups();
    } else {
        tableRef.value.collapseAllGroups();
    }
}

function submitEditHeader() {
    if (!editingHeaderId.value) return;
    headerForm.put(`/admin/tqc-inspections/${editingHeaderId.value}/header`, {
        preserveScroll: true,
        onSuccess: () => {
            headerDialogOpen.value = false;
        },
    });
}

// Hapus defect (single & bulk)
const selectedIds = ref([]);
const deleteMode = ref('single');
const deleteTarget = ref(null);
const deleteOpen = ref(false);
const deleting = ref(false);

watch(
    () => props.defects.data,
    () => {
        selectedIds.value = [];
    },
);

function handleRowMenu(row, item) {
    if (item.key === 'defect') openEditDefect(row);
    else if (item.key === 'delete') {
        deleteMode.value = 'single';
        deleteTarget.value = row;
        deleteOpen.value = true;
    }
}

function askBulkDelete() {
    if (!selectedIds.value.length) return;
    deleteMode.value = 'bulk';
    deleteTarget.value = null;
    deleteOpen.value = true;
}

function confirmDelete() {
    deleting.value = true;
    if (deleteMode.value === 'bulk') {
        router.post(
            '/admin/tqc-defects/bulk-destroy',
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
        return;
    }

    if (!deleteTarget.value) {
        deleting.value = false;
        return;
    }
    router.delete(`/admin/tqc-defects/${deleteTarget.value.id}`, {
        preserveScroll: true,
        onFinish: () => {
            deleting.value = false;
            deleteOpen.value = false;
            deleteTarget.value = null;
        },
    });
}

function groupQtyTotal(groupRows) {
    return groupRows.reduce((sum, row) => sum + Number(row.qty || 0), 0);
}
</script>

<template>
    <Head title="Data TQC — Admin Panel" />

    <AdminLayout title="Data TQC">
        <PageHeader
            title="Data Defect TQC"
            description="Satu baris = satu defect. Koreksi defect atau header tercatat di activity log tanpa menimpa file sumber."
        >
            <template #actions>
                <Button
                    v-if="selectedIds.length > 0"
                    variant="destructive"
                    size="sm"
                    @click="askBulkDelete"
                >
                    <Trash2 class="size-4" />
                    Hapus Terpilih ({{ selectedIds.length }})
                </Button>
                <Button size="sm" @click="createOpen = true">
                    <Plus class="size-4" />
                    Tambah Defect Manual
                </Button>
            </template>
        </PageHeader>

        <DataTable
            ref="tableRef"
            v-model:selected-ids="selectedIds"
            selectable
            group-by="inspected_date"
            :columns="columns"
            :rows="defects.data"
            :pagination="defects"
            :sort="filters.sort || 'inspected_date'"
            :direction="filters.direction || 'desc'"
            empty-text="Belum ada data defect TQC."
            @sort="handleSort"
        >
            <template #group-header="{ rows: groupRows }">
                <Calendar class="size-3.5 text-primary" />
                <span class="text-sm font-semibold text-foreground">
                    {{ groupRows[0]?.inspected_date_label || 'Tanpa Tanggal' }}
                </span>
                <Badge variant="outline">{{ groupRows.length }} baris defect</Badge>
                <Badge variant="destructive">Total Qty {{ groupQtyTotal(groupRows) }}</Badge>
            </template>
            <template #group-actions="{ rows: groupRows }">
                <Button
                    variant="outline"
                    size="sm"
                    class="h-7 px-2.5 text-xs"
                    @click.stop="openEditHeaderForGroup(groupRows)"
                >
                    <SlidersHorizontal class="size-3.5" />
                    Ubah Header
                </Button>
            </template>
            <template #toolbar>
                <div class="flex flex-wrap items-center gap-2">
                    <div class="relative w-full sm:w-52">
                        <Search class="pointer-events-none absolute left-2.5 top-2.5 size-4 text-muted-foreground" />
                        <Input v-model="filterForm.search" placeholder="Cari defect atau PO..." class="pl-8" />
                    </div>
                    <div class="w-full sm:w-[270px]">
                        <DateRangePicker v-model:from="filterForm.from" v-model:to="filterForm.to" placeholder="Rentang tanggal..." @change="applyFilters" />
                    </div>
                    <div class="w-[calc(50%-0.25rem)] sm:w-[135px]">
                        <Select v-model="filterForm.cell_id" :options="cellOptions" placeholder="Semua cell" @change="applyFilters" />
                    </div>
                    <div class="w-[calc(50%-0.25rem)] sm:w-[160px]">
                        <Select v-model="filterForm.model_id" :options="modelOptions" placeholder="Semua model" @change="applyFilters" />
                    </div>
                    <div class="min-w-[140px] flex-1">
                        <Select v-model="filterForm.category" :options="categoryOptions" placeholder="Semua kategori" @change="applyFilters" />
                    </div>
                    <Button
                        v-if="defects.data.length > 0"
                        variant="outline"
                        size="sm"
                        class="h-9 shrink-0"
                        @click="toggleAllGroups"
                    >
                        <ChevronsUpDown v-if="tableRef?.allGroupsCollapsed" class="size-4" />
                        <ChevronsDownUp v-else class="size-4" />
                        {{ tableRef?.allGroupsCollapsed ? 'Buka Semua' : 'Tutup Semua' }}
                    </Button>
                    <Button variant="outline" size="icon" class="shrink-0" title="Reset filter" @click="resetFilters">
                        <RotateCcw class="size-4" />
                    </Button>
                </div>
            </template>

            <template #cell-inspected_date_label="{ row }">
                <div class="font-medium text-foreground">{{ row.inspected_date_label }}</div>
                <div class="font-mono text-xs text-muted-foreground">{{ row.hour_label }}</div>
            </template>

            <template #cell-cell_name="{ row }">
                <span class="font-mono text-xs font-medium">{{ row.cell_name }}</span>
            </template>

            <template #cell-model_name="{ row }">
                <div class="font-medium text-foreground">{{ row.model_name || 'Belum dipetakan' }}</div>
                <div class="font-mono text-xs text-muted-foreground">
                    {{ row.po_number }}<span v-if="row.article"> · {{ row.article }}</span>
                </div>
            </template>

            <template #cell-category="{ row }">
                <Badge v-if="row.category" variant="outline">{{ row.category }}</Badge>
                <span v-else class="text-xs text-muted-foreground">—</span>
            </template>

            <template #cell-defect_name="{ row }">
                <div class="font-medium text-foreground">{{ row.defect_name }}</div>
                <div v-if="row.defect_code" class="font-mono text-xs text-muted-foreground">{{ row.defect_code }}</div>
            </template>

            <template #cell-qty="{ row }">
                <Badge variant="destructive" class="tabular-nums">{{ row.qty }}</Badge>
            </template>

            <template #cell-actions="{ row }">
                <DropdownMenu
                    :items="[
                        { key: 'defect', label: 'Ubah defect', icon: Pencil },
                        { separator: true },
                        { key: 'delete', label: 'Hapus defect', icon: Trash2, destructive: true },
                    ]"
                    @select="(item) => handleRowMenu(row, item)"
                >
                    <template #trigger>
                        <Button variant="ghost" size="icon"><MoreHorizontal class="size-4" /></Button>
                    </template>
                </DropdownMenu>
            </template>
        </DataTable>

        <!-- Sheet Tambah Defect Manual -->
        <Sheet v-model:open="createOpen" title="Tambah Defect TQC Manual" description="Baris manual ditandai origin = manual.">
            <form id="tqc-create-form" class="space-y-4" @submit.prevent="submitCreate">
                <div class="grid grid-cols-2 gap-3">
                    <div class="space-y-1.5">
                        <Label for-id="tc-date" required>Tanggal</Label>
                        <DatePicker id="tc-date" v-model="createForm.inspected_date" />
                    </div>
                    <div class="space-y-1.5">
                        <Label for-id="tc-time" required>Jam / Kode ERP</Label>
                        <Input id="tc-time" v-model="createForm.time_start" placeholder="08:00 atau A008" />
                    </div>
                </div>
                <div class="space-y-1.5">
                    <Label required>Cell</Label>
                    <Select v-model="createForm.cell_id" :options="cellSelectOptions" placeholder="Pilih cell..." />
                </div>
                <div class="space-y-1.5">
                    <Label required>Purchase Order</Label>
                    <Select v-model="createForm.purchase_order_id" :options="orderSelectOptions" placeholder="Pilih PO..." />
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div class="space-y-1.5">
                        <Label for-id="tc-seq">Seq</Label>
                        <Input id="tc-seq" v-model="createForm.seq" type="number" min="0" />
                    </div>
                    <div class="space-y-1.5">
                        <Label for-id="tc-cat">Kategori</Label>
                        <Input id="tc-cat" v-model="createForm.category" placeholder="Assembly" />
                    </div>
                </div>
                <div class="space-y-1.5">
                    <Label for-id="tc-name" required>Nama Defect</Label>
                    <Input id="tc-name" v-model="createForm.defect_name" placeholder="mis. Over cementing" />
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div class="space-y-1.5">
                        <Label for-id="tc-code">Kode Defect</Label>
                        <Input id="tc-code" v-model="createForm.defect_code" placeholder="Opsional" />
                    </div>
                    <div class="space-y-1.5">
                        <Label for-id="tc-qty" required>Qty Defect</Label>
                        <Input id="tc-qty" v-model="createForm.qty" type="number" min="1" />
                    </div>
                </div>
            </form>
            <template #footer>
                <Button variant="outline" :disabled="createForm.processing" @click="createOpen = false">Batal</Button>
                <Button type="submit" form="tqc-create-form" :disabled="createForm.processing">
                    {{ createForm.processing ? 'Menyimpan...' : 'Simpan Defect' }}
                </Button>
            </template>
        </Sheet>

        <!-- Dialog Ubah Defect -->
        <Dialog v-model:open="defectDialogOpen" title="Ubah Defect TQC">
            <form id="tqc-edit-defect" class="space-y-4" @submit.prevent="submitEditDefect">
                <div class="space-y-1.5">
                    <Label required>Nama Defect</Label>
                    <Input v-model="defectForm.defect_name" />
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div class="space-y-1.5">
                        <Label>Kode Defect</Label>
                        <Input v-model="defectForm.defect_code" />
                    </div>
                    <div class="space-y-1.5">
                        <Label required>Qty</Label>
                        <Input v-model="defectForm.qty" type="number" min="1" />
                    </div>
                </div>
            </form>
            <template #footer>
                <Button variant="outline" @click="defectDialogOpen = false">Batal</Button>
                <Button type="submit" form="tqc-edit-defect" :disabled="defectForm.processing">Simpan</Button>
            </template>
        </Dialog>

        <!-- Dialog Ubah Header -->
        <Dialog v-model:open="headerDialogOpen" title="Ubah Header Pemeriksaan TQC">
            <form id="tqc-edit-header" class="space-y-4" @submit.prevent="submitEditHeader">
                <div v-if="headerInspectionOptions.length > 1" class="space-y-1.5">
                    <Label required>Pilih Pemeriksaan pada Tanggal Ini</Label>
                    <Select
                        :model-value="String(editingHeaderId ?? '')"
                        :options="headerInspectionOptions"
                        @update:model-value="handleSelectHeaderInspection"
                    />
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div class="space-y-1.5">
                        <Label required>Tanggal</Label>
                        <DatePicker v-model="headerForm.inspected_date" />
                    </div>
                    <div class="space-y-1.5">
                        <Label required>Jam / Kode ERP</Label>
                        <Input v-model="headerForm.time_start" />
                    </div>
                </div>
                <div class="space-y-1.5">
                    <Label required>Cell</Label>
                    <Select v-model="headerForm.cell_id" :options="cellSelectOptions" />
                </div>
                <div class="space-y-1.5">
                    <Label required>Purchase Order</Label>
                    <Select v-model="headerForm.purchase_order_id" :options="orderSelectOptions" />
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div class="space-y-1.5">
                        <Label>Seq</Label>
                        <Input v-model="headerForm.seq" type="number" min="0" />
                    </div>
                    <div class="space-y-1.5">
                        <Label>Kategori</Label>
                        <Input v-model="headerForm.category" />
                    </div>
                </div>
            </form>
            <template #footer>
                <Button variant="outline" @click="headerDialogOpen = false">Batal</Button>
                <Button type="submit" form="tqc-edit-header" :disabled="headerForm.processing">Simpan Header</Button>
            </template>
        </Dialog>

        <ConfirmDialog
            v-model:open="deleteOpen"
            :title="deleteMode === 'bulk' ? `Hapus ${selectedIds.length} baris defect TQC?` : 'Hapus baris defect TQC?'"
            :description="
                deleteMode === 'bulk'
                    ? `${selectedIds.length} baris defect TQC yang dipilih akan dihapus permanen. Pemeriksaan tanpa defect tersisa ikut dibersihkan.`
                    : deleteTarget
                      ? `Defect ${deleteTarget.defect_name} (qty ${deleteTarget.qty}) akan dihapus.`
                      : ''
            "
            confirm-label="Ya, hapus"
            :processing="deleting"
            @confirm="confirmDelete"
        />
    </AdminLayout>
</template>
