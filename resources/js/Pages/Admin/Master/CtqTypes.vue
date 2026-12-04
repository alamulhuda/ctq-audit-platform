<script setup>
import { ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { MoreHorizontal, Pencil, Plus, Search, Trash2 } from 'lucide-vue-next';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/Admin/PageHeader.vue';
import DataTable from '@/Components/Admin/DataTable.vue';
import ConfirmDialog from '@/Components/Admin/ConfirmDialog.vue';
import Badge from '@/Components/ui/Badge.vue';
import Button from '@/Components/ui/Button.vue';
import Dialog from '@/Components/ui/Dialog.vue';
import DropdownMenu from '@/Components/ui/DropdownMenu.vue';
import Input from '@/Components/ui/Input.vue';
import Label from '@/Components/ui/Label.vue';

const props = defineProps({
    ctqTypes: { type: Object, required: true },
    filters: { type: Object, required: true },
});

const search = ref(props.filters.search ?? '');
let timer = null;
watch(search, (val) => {
    clearTimeout(timer);
    timer = setTimeout(() => {
        router.get('/admin-v2/ctq-types', val ? { search: val } : {}, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }, 280);
});

const columns = [
    { key: 'name', label: 'Nama Tipe CTQ' },
    { key: 'processes_count', label: 'Proses Terkait', align: 'center' },
    { key: 'updated_at', label: 'Diperbarui' },
    { key: 'actions', label: '', align: 'right' },
];

const dialogOpen = ref(false);
const editing = ref(null);
const form = useForm({ name: '' });

function openCreate() {
    editing.value = null;
    form.reset();
    form.clearErrors();
    dialogOpen.value = true;
}

function openEdit(row) {
    editing.value = row;
    form.clearErrors();
    form.name = row.name;
    dialogOpen.value = true;
}

function submit() {
    if (editing.value) {
        form.put(`/admin-v2/ctq-types/${editing.value.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                dialogOpen.value = false;
            },
        });
    } else {
        form.post('/admin-v2/ctq-types', {
            preserveScroll: true,
            onSuccess: () => {
                dialogOpen.value = false;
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
    router.delete(`/admin-v2/ctq-types/${deleteTarget.value.id}`, {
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
    <Head title="Tipe CTQ — Admin Panel" />

    <AdminLayout title="Tipe CTQ">
        <PageHeader
            title="Master Tipe CTQ"
            description="Kategori dimensi CTQ untuk proses RQC (mis. Appearance, Bonding, Dimension)."
        >
            <template #actions>
                <Button size="sm" @click="openCreate">
                    <Plus class="size-4" />
                    Tambah Tipe CTQ
                </Button>
            </template>
        </PageHeader>

        <DataTable :columns="columns" :rows="ctqTypes.data" :pagination="ctqTypes" empty-text="Belum ada tipe CTQ.">
            <template #toolbar>
                <div class="relative w-full sm:max-w-xs">
                    <Search class="pointer-events-none absolute left-2.5 top-2.5 size-4 text-muted-foreground" />
                    <Input v-model="search" placeholder="Cari tipe CTQ..." class="pl-8" />
                </div>
            </template>

            <template #cell-name="{ row }">
                <span class="font-medium text-foreground">{{ row.name }}</span>
            </template>

            <template #cell-processes_count="{ row }">
                <Badge :variant="row.processes_count > 0 ? 'violet' : 'secondary'" class="tabular-nums">
                    {{ row.processes_count }} proses
                </Badge>
            </template>

            <template #cell-actions="{ row }">
                <DropdownMenu
                    :items="[
                        { key: 'edit', label: 'Edit tipe CTQ', icon: Pencil },
                        { separator: true },
                        { key: 'delete', label: 'Hapus tipe CTQ', icon: Trash2, destructive: true },
                    ]"
                    @select="(item) => handleMenu(row, item)"
                >
                    <template #trigger>
                        <Button variant="ghost" size="icon"><MoreHorizontal class="size-4" /></Button>
                    </template>
                </DropdownMenu>
            </template>
        </DataTable>

        <Dialog v-model:open="dialogOpen" :title="editing ? 'Edit Tipe CTQ' : 'Tambah Tipe CTQ'">
            <form id="ctq-type-form" class="space-y-4" @submit.prevent="submit">
                <div class="space-y-1.5">
                    <Label for-id="ctq-type-name" required>Nama Tipe CTQ</Label>
                    <Input id="ctq-type-name" v-model="form.name" placeholder="mis. Appearance" />
                    <p v-if="form.errors.name" class="text-xs text-destructive">{{ form.errors.name }}</p>
                </div>
            </form>
            <template #footer>
                <Button variant="outline" :disabled="form.processing" @click="dialogOpen = false">Batal</Button>
                <Button type="submit" form="ctq-type-form" :disabled="form.processing">
                    {{ form.processing ? 'Menyimpan...' : 'Simpan' }}
                </Button>
            </template>
        </Dialog>

        <ConfirmDialog
            v-model:open="deleteOpen"
            title="Hapus tipe CTQ?"
            :description="deleteTarget ? `Tipe CTQ ${deleteTarget.name} akan dihapus bila tidak lagi dipakai.` : ''"
            confirm-label="Ya, hapus"
            :processing="deleting"
            @confirm="confirmDelete"
        />
    </AdminLayout>
</template>
