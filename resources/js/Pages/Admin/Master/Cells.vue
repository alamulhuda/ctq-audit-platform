<script setup>
import { reactive, ref, watch } from 'vue';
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
    cells: { type: Object, required: true },
    factories: { type: Array, required: true },
    filters: { type: Object, required: true },
});

const filterForm = reactive({
    search: props.filters.search ?? '',
    factory: props.filters.factory ?? '',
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
    if (filterForm.search) q.search = filterForm.search;
    if (filterForm.factory) q.factory = filterForm.factory;
    router.get('/admin-v2/cells', q, { preserveState: true, preserveScroll: true, replace: true });
}

function setFactory(factory) {
    filterForm.factory = factory;
    applyFilters();
}

const columns = [
    { key: 'name', label: 'Cell' },
    { key: 'factory', label: 'Pabrik / Building' },
    { key: 'updated_at', label: 'Diperbarui' },
    { key: 'actions', label: '', align: 'right' },
];

const dialogOpen = ref(false);
const editing = ref(null);
const form = useForm({ name: '', factory: '' });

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
    form.factory = row.factory ?? '';
    dialogOpen.value = true;
}

function submit() {
    if (editing.value) {
        form.put(`/admin-v2/cells/${editing.value.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                dialogOpen.value = false;
            },
        });
    } else {
        form.post('/admin-v2/cells', {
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
    router.delete(`/admin-v2/cells/${deleteTarget.value.id}`, {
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
    <Head title="Master Cell — Admin Panel" />

    <AdminLayout title="Cell">
        <PageHeader
            title="Master Cell"
            description="Daftar lini/cell produksi beserta nama pabriknya. Ejaan pabrik otomatis diseragamkan."
        >
            <template #actions>
                <Button size="sm" @click="openCreate">
                    <Plus class="size-4" />
                    Tambah Cell
                </Button>
            </template>
        </PageHeader>

        <div v-if="factories.length" class="mb-4 flex flex-wrap gap-1.5">
            <button
                type="button"
                class="rounded-md border px-3 py-1.5 text-xs font-medium transition-colors"
                :class="
                    filterForm.factory === ''
                        ? 'border-primary bg-primary text-primary-foreground shadow-sm'
                        : 'border-border bg-card text-muted-foreground hover:bg-accent hover:text-foreground'
                "
                @click="setFactory('')"
            >
                Semua Pabrik
            </button>
            <button
                v-for="f in factories"
                :key="f"
                type="button"
                class="rounded-md border px-3 py-1.5 text-xs font-medium transition-colors"
                :class="
                    filterForm.factory === f
                        ? 'border-primary bg-primary text-primary-foreground shadow-sm'
                        : 'border-border bg-card text-muted-foreground hover:bg-accent hover:text-foreground'
                "
                @click="setFactory(f)"
            >
                {{ f }}
            </button>
        </div>

        <DataTable :columns="columns" :rows="cells.data" :pagination="cells" empty-text="Belum ada data cell.">
            <template #toolbar>
                <div class="relative w-full sm:max-w-xs">
                    <Search class="pointer-events-none absolute left-2.5 top-2.5 size-4 text-muted-foreground" />
                    <Input v-model="filterForm.search" placeholder="Cari cell atau pabrik..." class="pl-8" />
                </div>
            </template>

            <template #cell-name="{ row }">
                <span class="font-mono text-sm font-medium text-foreground">{{ row.name }}</span>
            </template>

            <template #cell-factory="{ row }">
                <Badge v-if="row.factory" variant="outline">{{ row.factory }}</Badge>
                <span v-else class="text-xs text-muted-foreground">—</span>
            </template>

            <template #cell-actions="{ row }">
                <DropdownMenu
                    :items="[
                        { key: 'edit', label: 'Edit cell', icon: Pencil },
                        { separator: true },
                        { key: 'delete', label: 'Hapus cell', icon: Trash2, destructive: true },
                    ]"
                    @select="(item) => handleMenu(row, item)"
                >
                    <template #trigger>
                        <Button variant="ghost" size="icon"><MoreHorizontal class="size-4" /></Button>
                    </template>
                </DropdownMenu>
            </template>
        </DataTable>

        <Dialog v-model:open="dialogOpen" :title="editing ? 'Edit Cell' : 'Tambah Cell Baru'">
            <form id="cell-form" class="space-y-4" @submit.prevent="submit">
                <div class="space-y-1.5">
                    <Label for-id="cell-name" required>Nama Cell</Label>
                    <Input id="cell-name" v-model="form.name" placeholder="mis. F1-13" />
                    <p v-if="form.errors.name" class="text-xs text-destructive">{{ form.errors.name }}</p>
                </div>
                <div class="space-y-1.5">
                    <Label for-id="cell-factory">Pabrik / Building</Label>
                    <Input id="cell-factory" v-model="form.factory" placeholder="mis. Factory 1" />
                    <p v-if="form.errors.factory" class="text-xs text-destructive">{{ form.errors.factory }}</p>
                </div>
            </form>
            <template #footer>
                <Button variant="outline" :disabled="form.processing" @click="dialogOpen = false">Batal</Button>
                <Button type="submit" form="cell-form" :disabled="form.processing">
                    {{ form.processing ? 'Menyimpan...' : 'Simpan' }}
                </Button>
            </template>
        </Dialog>

        <ConfirmDialog
            v-model:open="deleteOpen"
            title="Hapus cell?"
            :description="deleteTarget ? `Cell ${deleteTarget.name} akan dihapus bila belum dipakai riwayat RQC/TQC.` : ''"
            confirm-label="Ya, hapus"
            :processing="deleting"
            @confirm="confirmDelete"
        />
    </AdminLayout>
</template>
