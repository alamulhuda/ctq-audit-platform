<script setup>
import { computed, reactive, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { AlertTriangle, Eye, MoreHorizontal, Pencil, RefreshCw, RotateCcw, Trash2 } from 'lucide-vue-next';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/Admin/PageHeader.vue';
import DataTable from '@/Components/Admin/DataTable.vue';
import ConfirmDialog from '@/Components/Admin/ConfirmDialog.vue';
import Badge from '@/Components/ui/Badge.vue';
import Button from '@/Components/ui/Button.vue';
import Card from '@/Components/ui/Card.vue';
import DateRangePicker from '@/Components/ui/DateRangePicker.vue';
import Dialog from '@/Components/ui/Dialog.vue';
import DropdownMenu from '@/Components/ui/DropdownMenu.vue';
import Input from '@/Components/ui/Input.vue';
import Label from '@/Components/ui/Label.vue';
import Select from '@/Components/ui/Select.vue';

const props = defineProps({
    checks: { type: Object, required: true },
    syncStatus: { type: Object, required: true },
    filters: { type: Object, required: true },
    options: { type: Object, required: true },
});

const filterForm = reactive({
    from: props.filters.from ?? '',
    to: props.filters.to ?? '',
    cell_id: props.filters.cell_id ? String(props.filters.cell_id) : '',
    model_id: props.filters.model_id ? String(props.filters.model_id) : '',
});

function applyFilters() {
    const q = {};
    Object.entries(filterForm).forEach(([k, v]) => {
        if (v !== '' && v !== null) q[k] = v;
    });
    router.get('/admin-v2/tqc-daily-checks', q, { preserveState: true, preserveScroll: true, replace: true });
}

function resetFilters() {
    filterForm.from = '';
    filterForm.to = '';
    filterForm.cell_id = '';
    filterForm.model_id = '';
    applyFilters();
}

const syncing = ref(false);
function runSync() {
    syncing.value = true;
    router.post('/admin-v2/tqc-daily-checks/sync', {}, {
        preserveScroll: true,
        onFinish: () => {
            syncing.value = false;
        },
    });
}

const cellOptions = computed(() => [
    { value: '', label: 'Semua cell' },
    ...props.options.cells.map((c) => ({ value: String(c.id), label: c.name })),
]);

const modelOptions = computed(() => [
    { value: '', label: 'Semua model' },
    ...props.options.models.map((m) => ({ value: String(m.id), label: m.name })),
]);

function handleSort({ sort, direction }) {
    const q = {};
    Object.entries(filterForm).forEach(([k, v]) => {
        if (v !== '' && v !== null) q[k] = v;
    });
    router.get('/admin-v2/tqc-daily-checks', { ...q, sort, direction }, { preserveState: true, preserveScroll: true, replace: true });
}

const columns = [
    { key: 'check_date_label', sortKey: 'check_date', label: 'Tanggal', nowrap: true, sortable: true },
    { key: 'cell_name', sortKey: 'cell', label: 'Cell', sortable: true },
    { key: 'model_name', sortKey: 'model', label: 'Model', sortable: true },
    { key: 'target_per_hour', label: 'Target × Jam', align: 'center' },
    { key: 'qty_check', label: 'Penyebut (pcs)', align: 'right', sortable: true },
    { key: 'origin_label', sortKey: 'origin', label: 'Asal', sortable: true },
    { key: 'actions', label: '', align: 'right' },
];

// Edit target & jam
const editOpen = ref(false);
const editingRow = ref(null);
const editForm = useForm({ target_per_hour: 120, hours: 8 });

function openEdit(row) {
    editingRow.value = row;
    editForm.clearErrors();
    editForm.target_per_hour = row.target_per_hour;
    editForm.hours = row.hours;
    editOpen.value = true;
}

function submitEdit() {
    if (!editingRow.value) return;
    editForm.put(`/admin-v2/tqc-daily-checks/${editingRow.value.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            editOpen.value = false;
        },
    });
}

const deleteTarget = ref(null);
const deleteOpen = ref(false);
const deleting = ref(false);

function handleRowMenu(row, item) {
    if (item.key === 'show') router.visit(`/admin-v2/tqc-daily-checks/${row.id}`);
    else if (item.key === 'edit') openEdit(row);
    else if (item.key === 'delete') {
        deleteTarget.value = row;
        deleteOpen.value = true;
    }
}

function confirmDelete() {
    if (!deleteTarget.value) return;
    deleting.value = true;
    router.delete(`/admin-v2/tqc-daily-checks/${deleteTarget.value.id}`, {
        preserveScroll: true,
        onFinish: () => {
            deleting.value = false;
            deleteOpen.value = false;
            deleteTarget.value = null;
        },
    });
}
</script>

<template>
    <Head title="Kalender Produksi TQC — Admin Panel" />

    <AdminLayout title="Kalender Produksi TQC">
        <PageHeader
            title="Kalender Produksi TQC"
            description="Penyebut TQC = target/jam × jam kerja (bawaan 960 pcs/cell/hari). Sinkronkan setelah artikel dipetakan ke model."
        >
            <template #actions>
                <Button size="sm" :disabled="syncing" @click="runSync">
                    <RefreshCw class="size-4" :class="syncing && 'animate-spin'" />
                    {{ syncing ? 'Menyinkronkan...' : 'Sinkronkan Kalender TQC' }}
                </Button>
            </template>
        </PageHeader>

        <!-- Sync status banner -->
        <Card v-if="syncStatus.pending > 0 || syncStatus.unmapped_count > 0" class="mb-5 border-amber-500/40 p-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="space-y-1 text-xs">
                    <div class="flex items-center gap-1.5 font-semibold text-amber-500">
                        <AlertTriangle class="size-4" />
                        <span>Perlu Perhatian</span>
                    </div>
                    <p v-if="syncStatus.pending > 0" class="text-muted-foreground">
                        <strong class="text-foreground">{{ syncStatus.pending }}</strong> kombinasi tanggal/cell/model sudah terpetakan dan siap disinkronkan.
                    </p>
                    <p v-if="syncStatus.unmapped_count > 0" class="text-muted-foreground">
                        {{ syncStatus.unmapped_count }} artikel belum dipetakan:
                        <span class="font-mono font-medium text-foreground">{{ syncStatus.unmapped_codes.join(', ') }}</span>
                    </p>
                </div>
                <Link
                    v-if="syncStatus.unmapped_count > 0"
                    href="/admin-v2/articles?mapping=unmapped"
                    class="inline-flex h-8 items-center rounded-md border border-input bg-card px-3 text-xs font-medium text-foreground hover:bg-accent"
                >
                    Petakan Artikel
                </Link>
            </div>
        </Card>

        <DataTable
            :columns="columns"
            :rows="checks.data"
            :pagination="checks"
            :sort="filters.sort || 'check_date'"
            :direction="filters.direction || 'desc'"
            empty-text="Belum ada baris kalender produksi TQC."
            @sort="handleSort"
        >
            <template #toolbar>
                <div class="flex flex-wrap items-center gap-2">
                    <div class="w-full sm:w-[275px]">
                        <DateRangePicker v-model:from="filterForm.from" v-model:to="filterForm.to" placeholder="Rentang tanggal..." @change="applyFilters" />
                    </div>
                    <div class="w-[calc(50%-0.25rem)] sm:w-[150px]">
                        <Select v-model="filterForm.cell_id" :options="cellOptions" placeholder="Semua cell" @change="applyFilters" />
                    </div>
                    <div class="min-w-[180px] flex-1">
                        <Select v-model="filterForm.model_id" :options="modelOptions" placeholder="Semua model" @change="applyFilters" />
                    </div>
                    <Button variant="outline" size="icon" class="shrink-0" title="Reset filter" @click="resetFilters">
                        <RotateCcw class="size-4" />
                    </Button>
                </div>
            </template>

            <template #cell-check_date_label="{ row }">
                <Link :href="`/admin-v2/tqc-daily-checks/${row.id}`" class="font-medium text-foreground hover:text-primary hover:underline">
                    {{ row.check_date_label }}
                </Link>
            </template>

            <template #cell-cell_name="{ row }">
                <div class="font-mono text-xs font-medium">{{ row.cell_name }}</div>
                <div v-if="row.factory" class="text-xs text-muted-foreground">{{ row.factory }}</div>
            </template>

            <template #cell-model_name="{ row }">
                <Badge variant="info">{{ row.model_name }}</Badge>
            </template>

            <template #cell-target_per_hour="{ row }">
                <span class="font-mono text-xs tabular-nums">{{ row.target_per_hour }} × {{ row.hours }} jam</span>
            </template>

            <template #cell-qty_check="{ row }">
                <span class="font-mono font-semibold tabular-nums text-foreground">{{ row.qty_check.toLocaleString('id-ID') }}</span>
            </template>

            <template #cell-origin_label="{ row }">
                <Badge :variant="row.origin === 'manual' ? 'warning' : 'secondary'">{{ row.origin_label }}</Badge>
            </template>

            <template #cell-actions="{ row }">
                <DropdownMenu
                    :items="[
                        { key: 'show', label: 'Detail pemeriksaan', icon: Eye },
                        { key: 'edit', label: 'Koreksi target/jam', icon: Pencil },
                        { separator: true },
                        { key: 'delete', label: 'Hapus hari ini', icon: Trash2, destructive: true },
                    ]"
                    @select="(item) => handleRowMenu(row, item)"
                >
                    <template #trigger>
                        <Button variant="ghost" size="icon"><MoreHorizontal class="size-4" /></Button>
                    </template>
                </DropdownMenu>
            </template>
        </DataTable>

        <Dialog
            v-model:open="editOpen"
            :title="editingRow ? `Koreksi Target — ${editingRow.check_date_label} (${editingRow.cell_name})` : 'Koreksi Target'"
            description="Baris yang dikoreksi ditandai manual sehingga tidak ditimpa saat sinkronisasi ulang."
        >
            <form id="cal-edit-form" class="space-y-4" @submit.prevent="submitEdit">
                <div class="grid grid-cols-2 gap-3">
                    <div class="space-y-1.5">
                        <Label required>Target per jam</Label>
                        <Input v-model="editForm.target_per_hour" type="number" min="1" max="2000" />
                    </div>
                    <div class="space-y-1.5">
                        <Label required>Jam kerja</Label>
                        <Input v-model="editForm.hours" type="number" min="1" max="24" />
                    </div>
                </div>
                <div class="rounded-md border border-border bg-muted/30 px-3 py-2 text-xs text-muted-foreground">
                    Penyebut baru: <strong class="font-mono text-foreground">{{ (Number(editForm.target_per_hour || 0) * Number(editForm.hours || 0)).toLocaleString('id-ID') }} pcs</strong>
                </div>
            </form>
            <template #footer>
                <Button variant="outline" @click="editOpen = false">Batal</Button>
                <Button type="submit" form="cal-edit-form" :disabled="editForm.processing">Simpan</Button>
            </template>
        </Dialog>

        <ConfirmDialog
            v-model:open="deleteOpen"
            title="Hapus baris kalender produksi?"
            description="Tanggal tanpa baris kalender dianggap tidak berproduksi dan tidak masuk penyebut TQC."
            confirm-label="Ya, hapus"
            :processing="deleting"
            @confirm="confirmDelete"
        />
    </AdminLayout>
</template>
