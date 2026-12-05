<script setup>
import { ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Eye, MoreHorizontal, Search, Trash2, Upload } from 'lucide-vue-next';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/Admin/PageHeader.vue';
import DataTable from '@/Components/Admin/DataTable.vue';
import ConfirmDialog from '@/Components/Admin/ConfirmDialog.vue';
import Badge from '@/Components/ui/Badge.vue';
import Button from '@/Components/ui/Button.vue';
import DropdownMenu from '@/Components/ui/DropdownMenu.vue';
import Input from '@/Components/ui/Input.vue';

const props = defineProps({
    imports: { type: Object, required: true },
    filters: { type: Object, required: true },
});

const search = ref(props.filters.search ?? '');
let timer = null;
watch(search, (val) => {
    clearTimeout(timer);
    timer = setTimeout(() => {
        router.get('/admin-v2/tqc-imports', val ? { search: val } : {}, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }, 280);
});

function handleSort({ sort, direction }) {
    const q = { sort, direction };
    if (search.value) q.search = search.value;
    router.get('/admin-v2/tqc-imports', q, { preserveState: true, preserveScroll: true, replace: true });
}

const columns = [
    { key: 'file_name', label: 'Berkas', sortable: true },
    { key: 'status', label: 'Status', sortable: true },
    { key: 'rows_imported', label: 'Diproses / Baru', align: 'right', sortable: true },
    { key: 'defect_qty', label: 'Qty Defect', align: 'right', sortable: true },
    { key: 'rows_failed', label: 'Gagal', align: 'right', sortable: true },
    { key: 'created_at', label: 'Diunggah', sortable: true },
    { key: 'actions', label: '', align: 'right' },
];

const deleteTarget = ref(null);
const deleteOpen = ref(false);
const deleting = ref(false);

function handleMenu(row, item) {
    if (item.key === 'show') router.visit(`/admin-v2/tqc-imports/${row.id}`);
    else if (item.key === 'delete') {
        deleteTarget.value = row;
        deleteOpen.value = true;
    }
}

function confirmDelete() {
    if (!deleteTarget.value) return;
    deleting.value = true;
    router.delete(`/admin-v2/tqc-imports/${deleteTarget.value.id}`, {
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
    <Head title="Riwayat Unggah TQC — Admin Panel" />

    <AdminLayout title="Riwayat Unggah TQC">
        <PageHeader
            title="Riwayat Unggah TQC"
            description="Menghapus unggahan akan ikut menghapus pemeriksaan & defect unggahan itu serta membersihkan baris kalender impor yang tidak dipakai."
        >
            <template #actions>
                <Link
                    href="/admin-v2/tqc-import"
                    class="inline-flex h-8 items-center gap-1.5 rounded-md bg-primary px-3 text-xs font-medium text-primary-foreground shadow-sm hover:bg-primary/90"
                >
                    <Upload class="size-3.5" />
                    Unggah TQC Baru
                </Link>
            </template>
        </PageHeader>

        <DataTable
            :columns="columns"
            :rows="imports.data"
            :pagination="imports"
            :sort="filters.sort || 'created_at'"
            :direction="filters.direction || 'desc'"
            empty-text="Belum ada riwayat unggahan TQC."
            @sort="handleSort"
        >
            <template #toolbar>
                <div class="relative w-full sm:max-w-xs">
                    <Search class="pointer-events-none absolute left-2.5 top-2.5 size-4 text-muted-foreground" />
                    <Input v-model="search" placeholder="Cari nama file..." class="pl-8" />
                </div>
            </template>

            <template #cell-file_name="{ row }">
                <Link :href="`/admin-v2/tqc-imports/${row.id}`" class="font-medium text-foreground hover:text-primary hover:underline">
                    {{ row.file_name }}
                </Link>
                <div class="text-xs text-muted-foreground">Oleh {{ row.uploader }}</div>
            </template>

            <template #cell-status="{ row }">
                <Badge :variant="row.status === 'completed' ? 'success' : 'destructive'">
                    {{ row.status === 'completed' ? 'Selesai' : 'Gagal' }}
                </Badge>
            </template>

            <template #cell-rows_imported="{ row }">
                <span class="font-medium tabular-nums">{{ row.rows_imported }}</span>
                <span class="text-xs text-muted-foreground"> ({{ row.rows_created }} baru)</span>
            </template>

            <template #cell-defect_qty="{ row }">
                <Badge variant="warning" class="tabular-nums">{{ row.defect_qty }}</Badge>
            </template>

            <template #cell-rows_failed="{ row }">
                <Badge :variant="row.rows_failed > 0 ? 'destructive' : 'secondary'" class="tabular-nums">
                    {{ row.rows_failed }}
                </Badge>
            </template>

            <template #cell-actions="{ row }">
                <DropdownMenu
                    :items="[
                        { key: 'show', label: 'Lihat detail', icon: Eye },
                        { separator: true },
                        { key: 'delete', label: 'Hapus unggahan', icon: Trash2, destructive: true },
                    ]"
                    @select="(item) => handleMenu(row, item)"
                >
                    <template #trigger>
                        <Button variant="ghost" size="icon"><MoreHorizontal class="size-4" /></Button>
                    </template>
                </DropdownMenu>
            </template>
        </DataTable>

        <ConfirmDialog
            v-model:open="deleteOpen"
            title="Hapus riwayat unggahan TQC?"
            :description="deleteTarget ? `Pemeriksaan, defect, dan baris kalender impor milik ${deleteTarget.file_name} akan ikut dihapus. Baris kalender manual tetap dipertahankan.` : ''"
            confirm-label="Ya, hapus"
            :processing="deleting"
            @confirm="confirmDelete"
        />
    </AdminLayout>
</template>
