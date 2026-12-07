<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ExternalLink, FileCheck2, MoreHorizontal, Pencil, Plus, Search, Trash2 } from 'lucide-vue-next';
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
    documents: { type: Object, required: true },
    availableModels: { type: Array, required: true },
    filters: { type: Object, required: true },
});

const filterForm = reactive({
    search: props.filters.search ?? '',
    status: props.filters.status ?? '',
});

const statusFilterOptions = [
    { value: '', label: 'Status: Semua' },
    { value: 'PASSED', label: 'PASSED' },
    { value: 'DRAFT', label: 'DRAFT' },
    { value: 'FAILED', label: 'FAILED' },
];

const statusOptions = [
    { value: 'DRAFT', label: 'DRAFT' },
    { value: 'PASSED', label: 'PASSED' },
    { value: 'FAILED', label: 'FAILED' },
];

const modelOptions = computed(() =>
    props.availableModels.map((m) => ({ value: String(m.id), label: m.name })),
);

let searchTimer = null;
watch(
    () => filterForm.search,
    () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(applyFilters, 300);
    },
);

function applyFilters() {
    const query = {};
    if (filterForm.search) query.search = filterForm.search;
    if (filterForm.status) query.status = filterForm.status;

    router.get('/admin/ctq-documents', query, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

const columns = [
    { key: 'model', label: 'Model & Referensi' },
    { key: 'season', label: 'Season' },
    { key: 'counts', label: 'Isi Dokumen' },
    { key: 'status', label: 'Status' },
    { key: 'updated', label: 'Diperbarui' },
    { key: 'actions', label: '', align: 'right' },
];

function statusVariant(status) {
    if (status === 'PASSED') return 'default';
    if (status === 'FAILED') return 'destructive';
    return 'secondary';
}

// Sheet Buat Baru
const sheetOpen = ref(false);
const createForm = useForm({
    model_id: '',
    development_season: '',
    audit_reference_id: '',
    standard_code: 'PW/QPP-13/F-01 Rev.A',
    audit_gate: 'CS3 Pre-Production',
    overall_status: 'DRAFT',
});

function openCreate() {
    createForm.reset();
    createForm.clearErrors();
    createForm.model_id = props.availableModels[0] ? String(props.availableModels[0].id) : '';
    createForm.standard_code = 'PW/QPP-13/F-01 Rev.A';
    createForm.audit_gate = 'CS3 Pre-Production';
    createForm.overall_status = 'DRAFT';
    sheetOpen.value = true;
}

function submitCreate() {
    createForm.post('/admin/ctq-documents', {
        preserveScroll: true,
        onSuccess: () => {
            sheetOpen.value = false;
        },
    });
}

// Hapus
const deleteTarget = ref(null);
const deleteOpen = ref(false);
const deleting = ref(false);

function rowMenuItems() {
    return [
        { key: 'edit', label: 'Kelola Point & Evidence', icon: Pencil },
        { key: 'portal', label: 'Lihat di Portal', icon: ExternalLink },
        { separator: true },
        { key: 'delete', label: 'Hapus CTQ Document', icon: Trash2, destructive: true },
    ];
}

function handleRowMenu(row, item) {
    if (item.key === 'edit') router.visit(`/admin/ctq-documents/${row.id}/edit`);
    else if (item.key === 'portal') window.open(`/ctq-documents/${row.model_id}`, '_blank');
    else if (item.key === 'delete') {
        deleteTarget.value = row;
        deleteOpen.value = true;
    }
}

function confirmDelete() {
    if (!deleteTarget.value) return;
    deleting.value = true;
    router.delete(`/admin/ctq-documents/${deleteTarget.value.id}`, {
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
    <Head title="CTQ Document — Admin Panel" />

    <AdminLayout title="CTQ Document">
        <PageHeader
            title="CTQ Audit Document"
            description="Kelola Assessment Point, Result, dan unggah bukti dokumen per model untuk portal CTQ Document."
        >
            <template #actions>
                <Button :as="Link" href="/ctq-documents" variant="outline" size="sm">
                    <ExternalLink class="size-4" />
                    Buka Portal
                </Button>
                <Button size="sm" :disabled="availableModels.length === 0" @click="openCreate">
                    <Plus class="size-4" />
                    Buat CTQ Document
                </Button>
            </template>
        </PageHeader>

        <DataTable
            :columns="columns"
            :rows="documents.data"
            :pagination="documents"
            empty-text="Belum ada CTQ Document. Klik 'Buat CTQ Document' untuk mulai mengisi."
        >
            <template #toolbar>
                <div class="flex flex-col gap-2.5 sm:flex-row sm:items-center sm:justify-between">
                    <div class="relative w-full sm:max-w-xs">
                        <Search class="pointer-events-none absolute left-2.5 top-2.5 size-4 text-muted-foreground" />
                        <Input
                            v-model="filterForm.search"
                            placeholder="Cari model, season, atau Audit ID..."
                            class="pl-8"
                        />
                    </div>
                    <div class="w-full sm:w-48">
                        <Select
                            v-model="filterForm.status"
                            :options="statusFilterOptions"
                            placeholder="Status: Semua"
                            @change="applyFilters"
                        />
                    </div>
                </div>
            </template>

            <template #cell-model="{ row }">
                <Link
                    :href="`/admin/ctq-documents/${row.id}/edit`"
                    class="group flex items-center gap-3"
                >
                    <div class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">
                        <FileCheck2 class="size-4" />
                    </div>
                    <div class="min-w-0">
                        <div class="truncate font-semibold text-foreground group-hover:text-primary">
                            {{ row.model_name }}
                        </div>
                        <div class="truncate font-mono text-xs text-muted-foreground">
                            {{ row.audit_reference_id || 'Belum ada Audit ID' }}
                        </div>
                    </div>
                </Link>
            </template>

            <template #cell-season="{ row }">
                <span class="text-sm text-foreground">{{ row.development_season || '—' }}</span>
            </template>

            <template #cell-counts="{ row }">
                <div class="flex items-center gap-1.5">
                    <Badge variant="outline" class="text-[11px] tabular-nums">
                        {{ row.points_count }} Point
                    </Badge>
                    <Badge variant="secondary" class="text-[11px] tabular-nums">
                        {{ row.attachments_count }} File
                    </Badge>
                </div>
            </template>

            <template #cell-status="{ row }">
                <Badge :variant="statusVariant(row.overall_status)">
                    {{ row.overall_status }}
                </Badge>
            </template>

            <template #cell-updated="{ row }">
                <div class="text-xs text-muted-foreground">
                    <div>{{ row.updated_at || '—' }}</div>
                    <div v-if="row.updated_by_name" class="truncate">{{ row.updated_by_name }}</div>
                </div>
            </template>

            <template #cell-actions="{ row }">
                <div class="flex items-center justify-end gap-1">
                    <Button :as="Link" :href="`/admin/ctq-documents/${row.id}/edit`" variant="outline" size="sm">
                        Kelola
                    </Button>
                    <DropdownMenu :items="rowMenuItems()" @select="(item) => handleRowMenu(row, item)">
                        <template #trigger>
                            <Button variant="ghost" size="icon" aria-label="Menu aksi">
                                <MoreHorizontal class="size-4" />
                            </Button>
                        </template>
                    </DropdownMenu>
                </div>
            </template>
        </DataTable>

        <!-- Sheet Buat CTQ Document -->
        <Sheet
            v-model:open="sheetOpen"
            title="Buat CTQ Document Baru"
            description="Pilih model sepatu dan lengkapi metadata audit. Setelah dibuat, Anda bisa menambahkan Assessment Point dan bukti dokumen."
        >
            <form id="create-ctq-doc-form" class="space-y-4" @submit.prevent="submitCreate">
                <div class="space-y-1.5">
                    <Label for-id="doc-model" required>Model Sepatu</Label>
                    <Select
                        id="doc-model"
                        v-model="createForm.model_id"
                        :options="modelOptions"
                        placeholder="Pilih model aktif..."
                    />
                    <p v-if="createForm.errors.model_id" class="text-xs text-destructive">
                        {{ createForm.errors.model_id }}
                    </p>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div class="space-y-1.5">
                        <Label for-id="doc-season">Development Season</Label>
                        <Input id="doc-season" v-model="createForm.development_season" placeholder="mis. SS27 / FW27" />
                        <p v-if="createForm.errors.development_season" class="text-xs text-destructive">
                            {{ createForm.errors.development_season }}
                        </p>
                    </div>
                    <div class="space-y-1.5">
                        <Label for-id="doc-ref">Audit Reference ID</Label>
                        <Input id="doc-ref" v-model="createForm.audit_reference_id" placeholder="mis. PWI-CTQ-2026-0884" />
                        <p v-if="createForm.errors.audit_reference_id" class="text-xs text-destructive">
                            {{ createForm.errors.audit_reference_id }}
                        </p>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div class="space-y-1.5">
                        <Label for-id="doc-std">Standard</Label>
                        <Input id="doc-std" v-model="createForm.standard_code" placeholder="PW/QPP-13/F-01 Rev.A" />
                    </div>
                    <div class="space-y-1.5">
                        <Label for-id="doc-gate">Audit Gate</Label>
                        <Input id="doc-gate" v-model="createForm.audit_gate" placeholder="CS3 Pre-Production" />
                    </div>
                </div>

                <div class="space-y-1.5">
                    <Label for-id="doc-status" required>Status Dokumen</Label>
                    <Select
                        id="doc-status"
                        v-model="createForm.overall_status"
                        :options="statusOptions"
                    />
                </div>
            </form>

            <template #footer>
                <Button variant="outline" :disabled="createForm.processing" @click="sheetOpen = false">
                    Batal
                </Button>
                <Button type="submit" form="create-ctq-doc-form" :disabled="createForm.processing">
                    {{ createForm.processing ? 'Membuat...' : 'Buat & Kelola Point' }}
                </Button>
            </template>
        </Sheet>

        <ConfirmDialog
            v-model:open="deleteOpen"
            title="Hapus CTQ Document?"
            :description="deleteTarget ? `Seluruh Assessment Point dan file bukti untuk ${deleteTarget.model_name} akan dihapus permanen.` : ''"
            confirm-label="Ya, hapus"
            :processing="deleting"
            @confirm="confirmDelete"
        />
    </AdminLayout>
</template>
