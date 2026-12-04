<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { MoreHorizontal, Pencil, Plus, Search, Trash2 } from 'lucide-vue-next';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/Admin/PageHeader.vue';
import DataTable from '@/Components/Admin/DataTable.vue';
import ConfirmDialog from '@/Components/Admin/ConfirmDialog.vue';
import Badge from '@/Components/ui/Badge.vue';
import Button from '@/Components/ui/Button.vue';
import DropdownMenu from '@/Components/ui/DropdownMenu.vue';
import Input from '@/Components/ui/Input.vue';
import Label from '@/Components/ui/Label.vue';
import Select from '@/Components/ui/Select.vue';
import Sheet from '@/Components/ui/Sheet.vue';

const props = defineProps({
    orders: { type: Object, required: true },
    models: { type: Array, required: true },
    articles: { type: Array, required: true },
    filters: { type: Object, required: true },
});

const filterForm = reactive({
    search: props.filters.search ?? '',
    model_id: props.filters.model_id ? String(props.filters.model_id) : '',
});

const modelFilterOptions = computed(() => [
    { value: '', label: 'Semua model' },
    ...props.models.map((m) => ({ value: String(m.id), label: m.name })),
]);

const modelSelectOptions = computed(() =>
    props.models.map((m) => ({
        value: String(m.id),
        label: m.is_active ? m.name : `${m.name} (Nonaktif)`,
    })),
);

const articleSelectOptions = computed(() => [
    { value: '', label: 'Tanpa artikel master' },
    ...props.articles.map((a) => ({
        value: String(a.id),
        label: a.name ? `${a.code} — ${a.name}` : a.code,
    })),
]);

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
    if (filterForm.search) q.search = filterForm.search;
    if (filterForm.model_id) q.model_id = filterForm.model_id;
    router.get('/admin-v2/purchase-orders', q, { preserveState: true, preserveScroll: true, replace: true });
}

const columns = [
    { key: 'po_number', label: 'Nomor PO' },
    { key: 'model_name', label: 'Model' },
    { key: 'article', label: 'Artikel' },
    { key: 'qty_order', label: 'Qty Order', align: 'right' },
    { key: 'destination', label: 'Destination' },
    { key: 'actions', label: '', align: 'right' },
];

const sheetOpen = ref(false);
const editing = ref(null);
const form = useForm({
    po_number: '',
    model_id: '',
    article_id: '',
    article: '',
    pwi_no: '',
    qty_order: '',
    destination: '',
});

function openCreate() {
    editing.value = null;
    form.reset();
    form.clearErrors();
    sheetOpen.value = true;
}

function openEdit(row) {
    editing.value = row;
    form.clearErrors();
    form.po_number = row.po_number;
    form.model_id = row.model_id ? String(row.model_id) : '';
    form.article_id = row.article_id ? String(row.article_id) : '';
    form.article = row.article ?? '';
    form.pwi_no = row.pwi_no ?? '';
    form.qty_order = row.qty_order ?? '';
    form.destination = row.destination ?? '';
    sheetOpen.value = true;
}

function submit() {
    if (editing.value) {
        form.put(`/admin-v2/purchase-orders/${editing.value.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                sheetOpen.value = false;
            },
        });
    } else {
        form.post('/admin-v2/purchase-orders', {
            preserveScroll: true,
            onSuccess: () => {
                sheetOpen.value = false;
            },
        });
    }
}

const deleteTarget = ref(null);
const deleteOpen = ref(false);
const deleting = ref(false);

function handleMenu(row, item) {
    if (item.key === 'edit') openEdit(row);
    else if (item.key === 'delete') {
        deleteTarget.value = row;
        deleteOpen.value = true;
    }
}

function confirmDelete() {
    if (!deleteTarget.value) return;
    deleting.value = true;
    router.delete(`/admin-v2/purchase-orders/${deleteTarget.value.id}`, {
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
    <Head title="Purchase Order — Admin Panel" />

    <AdminLayout title="Purchase Order">
        <PageHeader
            title="Master Purchase Order"
            description="Daftar PO alfanumerik per model beserta artikel, qty order, dan tujuan pengiriman."
        >
            <template #actions>
                <Button size="sm" @click="openCreate">
                    <Plus class="size-4" />
                    Tambah PO
                </Button>
            </template>
        </PageHeader>

        <DataTable :columns="columns" :rows="orders.data" :pagination="orders" empty-text="Belum ada data PO.">
            <template #toolbar>
                <div class="flex flex-col gap-2.5 sm:flex-row sm:items-center sm:justify-between">
                    <div class="relative w-full sm:max-w-xs">
                        <Search class="pointer-events-none absolute left-2.5 top-2.5 size-4 text-muted-foreground" />
                        <Input v-model="filterForm.search" placeholder="Cari PO, artikel, atau destination..." class="pl-8" />
                    </div>
                    <div class="w-full sm:w-56">
                        <Select v-model="filterForm.model_id" :options="modelFilterOptions" placeholder="Semua model" @change="applyFilters" />
                    </div>
                </div>
            </template>

            <template #cell-po_number="{ row }">
                <div class="font-mono text-sm font-medium text-foreground">{{ row.po_number }}</div>
                <div v-if="row.pwi_no" class="text-xs text-muted-foreground">PWI: {{ row.pwi_no }}</div>
            </template>

            <template #cell-model_name="{ row }">
                <Badge v-if="row.model_name" variant="outline">{{ row.model_name }}</Badge>
                <span v-else class="text-xs text-muted-foreground">—</span>
            </template>

            <template #cell-article="{ row }">
                <span class="font-mono text-xs text-foreground">{{ row.article || '—' }}</span>
            </template>

            <template #cell-qty_order="{ row }">
                <span class="tabular-nums">{{ row.qty_order ? Number(row.qty_order).toLocaleString('id-ID') : '—' }}</span>
            </template>

            <template #cell-actions="{ row }">
                <DropdownMenu
                    :items="[
                        { key: 'edit', label: 'Edit PO', icon: Pencil },
                        { separator: true },
                        { key: 'delete', label: 'Hapus PO', icon: Trash2, destructive: true },
                    ]"
                    @select="(item) => handleMenu(row, item)"
                >
                    <template #trigger>
                        <Button variant="ghost" size="icon"><MoreHorizontal class="size-4" /></Button>
                    </template>
                </DropdownMenu>
            </template>
        </DataTable>

        <Sheet v-model:open="sheetOpen" :title="editing ? `Edit PO — ${editing.po_number}` : 'Tambah Purchase Order'">
            <form id="po-form" class="space-y-4" @submit.prevent="submit">
                <div class="space-y-1.5">
                    <Label for-id="po-num" required>Nomor PO</Label>
                    <Input id="po-num" v-model="form.po_number" placeholder="mis. MTF-0046039874" />
                    <p v-if="form.errors.po_number" class="text-xs text-destructive">{{ form.errors.po_number }}</p>
                </div>
                <div class="space-y-1.5">
                    <Label required>Model</Label>
                    <Select v-model="form.model_id" :options="modelSelectOptions" placeholder="Pilih model" />
                    <p v-if="form.errors.model_id" class="text-xs text-destructive">{{ form.errors.model_id }}</p>
                </div>
                <div class="space-y-1.5">
                    <Label>Artikel Master</Label>
                    <Select v-model="form.article_id" :options="articleSelectOptions" placeholder="Tanpa artikel master" />
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div class="space-y-1.5">
                        <Label for-id="po-qty">Qty Order</Label>
                        <Input id="po-qty" v-model="form.qty_order" type="number" min="0" placeholder="500" />
                    </div>
                    <div class="space-y-1.5">
                        <Label for-id="po-dest">Destination</Label>
                        <Input id="po-dest" v-model="form.destination" placeholder="U.S.A" />
                    </div>
                </div>
                <div class="space-y-1.5">
                    <Label for-id="po-pwi">PWI No</Label>
                    <Input id="po-pwi" v-model="form.pwi_no" placeholder="Opsional" />
                </div>
            </form>
            <template #footer>
                <Button variant="outline" :disabled="form.processing" @click="sheetOpen = false">Batal</Button>
                <Button type="submit" form="po-form" :disabled="form.processing">
                    {{ form.processing ? 'Menyimpan...' : 'Simpan' }}
                </Button>
            </template>
        </Sheet>

        <ConfirmDialog
            v-model:open="deleteOpen"
            title="Hapus PO?"
            :description="deleteTarget ? `PO ${deleteTarget.po_number} akan dihapus bila belum dipakai riwayat RQC/TQC.` : ''"
            confirm-label="Ya, hapus"
            :processing="deleting"
            @confirm="confirmDelete"
        />
    </AdminLayout>
</template>
