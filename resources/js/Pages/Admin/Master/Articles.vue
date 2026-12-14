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
import Switch from '@/Components/ui/Switch.vue';

const props = defineProps({
    articles: { type: Object, required: true },
    counts: { type: Object, required: true },
    models: { type: Array, required: true },
    filters: { type: Object, required: true },
});

const filterForm = reactive({
    search: props.filters.search ?? '',
    mapping: props.filters.mapping ?? '',
    model_id: props.filters.model_id ? String(props.filters.model_id) : '',
});

const modelOptions = computed(() => [
    { value: '', label: 'Belum dipetakan' },
    ...props.models.map((m) => ({
        value: String(m.id),
        label: m.is_active ? m.name : `${m.name} (Nonaktif)`,
    })),
]);

const modelFilterOptions = computed(() => [
    { value: '', label: 'Semua model' },
    ...props.models.map((m) => ({ value: String(m.id), label: m.name })),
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
    if (filterForm.mapping) q.mapping = filterForm.mapping;
    if (filterForm.model_id) q.model_id = filterForm.model_id;
    router.get('/admin/articles', q, { preserveState: true, preserveScroll: true, replace: true });
}

const columns = [
    { key: 'code', label: 'Kode Artikel' },
    { key: 'model_name', label: 'Model RQC' },
    { key: 'tqc_count', label: 'Data TQC', align: 'center' },
    { key: 'status', label: 'Status' },
    { key: 'actions', label: '', align: 'right' },
];

const sheetOpen = ref(false);
const editing = ref(null);
const form = useForm({ code: '', name: '', model_id: '', is_active: true });

function openCreate() {
    editing.value = null;
    form.reset();
    form.clearErrors();
    form.is_active = true;
    sheetOpen.value = true;
}

function openEdit(row) {
    editing.value = row;
    form.clearErrors();
    form.code = row.code;
    form.name = row.name ?? '';
    form.model_id = row.model_id ? String(row.model_id) : '';
    form.is_active = Boolean(row.is_active);
    sheetOpen.value = true;
}

function submit() {
    if (editing.value) {
        form.put(`/admin/articles/${editing.value.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                sheetOpen.value = false;
            },
        });
    } else {
        form.post('/admin/articles', {
            preserveScroll: true,
            onSuccess: () => {
                sheetOpen.value = false;
            },
        });
    }
}

const selectedIds = ref([]);
watch(
    () => props.articles.data,
    () => {
        selectedIds.value = [];
    },
);

const deleteMode = ref('single');
const deleteTarget = ref(null);
const deleteOpen = ref(false);
const deleting = ref(false);

function handleMenu(row, item) {
    if (item.key === 'edit') openEdit(row);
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
            '/admin/articles/bulk-destroy',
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
    router.delete(`/admin/articles/${deleteTarget.value.id}`, {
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
    <Head title="Master Artikel — Admin Panel" />

    <AdminLayout title="Artikel">
        <PageHeader
            title="Master Artikel & Pemetaan Model"
            description="Impor TQC mencocokkan model berdasarkan kode artikel. Satu artikel menempel ke satu model RQC."
        >
            <template #actions>
                <Button
                    v-if="selectedIds.length > 0"
                    variant="destructive"
                    size="sm"
                    @click="askBulkDelete"
                >
                    <Trash2 class="size-4" />
                    Hapus ({{ selectedIds.length }})
                </Button>
                <Button size="sm" @click="openCreate">
                    <Plus class="size-4" />
                    Tambah Artikel
                </Button>
            </template>
        </PageHeader>

        <div class="mb-4 inline-flex rounded-lg border border-border bg-card p-1 shadow-sm">
            <button
                v-for="tab in [
                    { key: '', label: 'Semua', count: counts.all },
                    { key: 'mapped', label: 'Sudah Dipetakan', count: counts.mapped },
                    { key: 'unmapped', label: 'Belum Dipetakan', count: counts.unmapped },
                ]"
                :key="tab.key"
                type="button"
                class="inline-flex items-center gap-1.5 rounded-md px-3 py-1 text-xs font-medium transition-colors"
                :class="
                    filterForm.mapping === tab.key
                        ? 'bg-primary text-primary-foreground shadow-sm'
                        : 'text-muted-foreground hover:bg-accent hover:text-foreground'
                "
                @click="
                    filterForm.mapping = tab.key;
                    applyFilters();
                "
            >
                <span>{{ tab.label }}</span>
                <span class="rounded bg-black/10 px-1.5 py-0.5 text-[10px] tabular-nums dark:bg-white/15">
                    {{ tab.count }}
                </span>
            </button>
        </div>

        <DataTable
            v-model:selected-ids="selectedIds"
            selectable
            :columns="columns"
            :rows="articles.data"
            :pagination="articles"
            empty-text="Belum ada data artikel."
        >
            <template #toolbar>
                <div class="flex flex-col gap-2.5 sm:flex-row sm:items-center sm:justify-between">
                    <div class="relative w-full sm:max-w-xs">
                        <Search class="pointer-events-none absolute left-2.5 top-2.5 size-4 text-muted-foreground" />
                        <Input v-model="filterForm.search" placeholder="Cari kode atau nama artikel..." class="pl-8" />
                    </div>
                    <div class="w-full sm:w-56">
                        <Select v-model="filterForm.model_id" :options="modelFilterOptions" placeholder="Semua model" @change="applyFilters" />
                    </div>
                </div>
            </template>

            <template #cell-code="{ row }">
                <div class="font-mono text-sm font-medium text-foreground">{{ row.code }}</div>
                <div v-if="row.name" class="text-xs text-muted-foreground">{{ row.name }}</div>
            </template>

            <template #cell-model_name="{ row }">
                <Badge v-if="row.model_name" variant="info">{{ row.model_name }}</Badge>
                <Badge v-else variant="warning">Belum dipetakan</Badge>
            </template>

            <template #cell-tqc_count="{ row }">
                <span class="text-xs font-medium tabular-nums text-muted-foreground">{{ row.tqc_count }}</span>
            </template>

            <template #cell-status="{ row }">
                <span class="inline-flex items-center gap-1.5 text-xs font-medium">
                    <span class="size-2 rounded-full" :class="row.is_active ? 'bg-emerald-500' : 'bg-muted-foreground/40'" />
                    {{ row.is_active ? 'Aktif' : 'Nonaktif' }}
                </span>
            </template>

            <template #cell-actions="{ row }">
                <DropdownMenu
                    :items="[
                        { key: 'edit', label: 'Edit & Petakan', icon: Pencil },
                        { separator: true },
                        { key: 'delete', label: 'Hapus artikel', icon: Trash2, destructive: true },
                    ]"
                    @select="(item) => handleMenu(row, item)"
                >
                    <template #trigger>
                        <Button variant="ghost" size="icon"><MoreHorizontal class="size-4" /></Button>
                    </template>
                </DropdownMenu>
            </template>
        </DataTable>

        <Sheet
            v-model:open="sheetOpen"
            :title="editing ? `Edit Artikel — ${editing.code}` : 'Tambah Artikel Baru'"
            description="Petakan artikel ke model RQC agar data TQC masuk ke dashboard model tersebut."
        >
            <form id="article-form" class="space-y-4" @submit.prevent="submit">
                <div class="space-y-1.5">
                    <Label for-id="art-code" required>Kode Artikel</Label>
                    <Input id="art-code" v-model="form.code" placeholder="mis. IH8218" />
                    <p v-if="form.errors.code" class="text-xs text-destructive">{{ form.errors.code }}</p>
                </div>
                <div class="space-y-1.5">
                    <Label for-id="art-name">Nama / Deskripsi</Label>
                    <Input id="art-name" v-model="form.name" placeholder="Opsional" />
                </div>
                <div class="space-y-1.5">
                    <Label>Model RQC</Label>
                    <Select v-model="form.model_id" :options="modelOptions" placeholder="Belum dipetakan" />
                    <p v-if="form.errors.model_id" class="text-xs text-destructive">{{ form.errors.model_id }}</p>
                </div>
                <div class="flex items-center justify-between rounded-lg border border-border bg-muted/20 px-3.5 py-2.5">
                    <div>
                        <div class="text-sm font-medium text-foreground">Artikel aktif</div>
                        <div class="text-xs text-muted-foreground">Nonaktifkan bila SKU sudah tidak diproduksi.</div>
                    </div>
                    <Switch v-model="form.is_active" />
                </div>
            </form>
            <template #footer>
                <Button variant="outline" :disabled="form.processing" @click="sheetOpen = false">Batal</Button>
                <Button type="submit" form="article-form" :disabled="form.processing">
                    {{ form.processing ? 'Menyimpan...' : 'Simpan' }}
                </Button>
            </template>
        </Sheet>

        <ConfirmDialog
            v-model:open="deleteOpen"
            :title="deleteMode === 'bulk' ? `Hapus ${selectedIds.length} artikel terpilih?` : 'Hapus artikel?'"
            :description="
                deleteMode === 'bulk'
                    ? `${selectedIds.length} artikel yang dipilih akan dihapus bila belum dipakai PO atau data TQC. Artikel yang masih dipakai akan dilewati otomatis.`
                    : deleteTarget
                      ? `Artikel ${deleteTarget.code} akan dihapus bila belum dipakai PO atau data TQC.`
                      : ''
            "
            confirm-label="Ya, hapus"
            :processing="deleting"
            @confirm="confirmDelete"
        />
    </AdminLayout>
</template>
