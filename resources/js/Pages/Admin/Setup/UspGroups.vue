<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { MoreHorizontal, Pencil, Plus, Search, Trash2, X } from 'lucide-vue-next';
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
    groups: { type: Object, required: true },
    models: { type: Array, required: true },
    processes: { type: Array, default: () => [] },
    tqcDefectSuggestions: { type: Array, required: true },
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
    props.models.map((m) => ({ value: String(m.id), label: m.name })),
);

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
    router.get('/admin/usp-groups', q, { preserveState: true, preserveScroll: true, replace: true });
}

const columns = [
    { key: 'name', label: 'Grup USP' },
    { key: 'model_name', label: 'Model' },
    { key: 'processes_count', label: 'Proses RQC', align: 'center' },
    { key: 'tqc_defects', label: 'Pemetaan Defect TQC' },
    { key: 'status', label: 'Status' },
    { key: 'actions', label: '', align: 'right' },
];

const sheetOpen = ref(false);
const editing = ref(null);
const form = useForm({
    model_id: '',
    name: '',
    sort_order: 0,
    is_active: true,
    process_ids: [],
    tqc_defects: [],
});

const defectDraft = ref('');

const availableProcesses = computed(() => {
    const mid = Number(form.model_id);
    if (!mid) return [];
    return props.processes.filter((p) => Number(p.model_id) === mid);
});

watch(
    () => form.model_id,
    (nextModelId) => {
        const mid = Number(nextModelId);
        if (!mid) {
            form.process_ids = [];
            return;
        }
        const allowed = new Set(
            props.processes.filter((p) => Number(p.model_id) === mid).map((p) => Number(p.id)),
        );
        form.process_ids = form.process_ids.filter((id) => allowed.has(Number(id)));
    },
);

function toggleProcess(processId) {
    const id = Number(processId);
    const idx = form.process_ids.indexOf(id);
    if (idx === -1) {
        form.process_ids.push(id);
    } else {
        form.process_ids.splice(idx, 1);
    }
}

function openCreate() {
    editing.value = null;
    form.reset();
    form.clearErrors();
    form.is_active = true;
    form.process_ids = [];
    form.tqc_defects = [];
    defectDraft.value = '';
    sheetOpen.value = true;
}

function openEdit(row) {
    editing.value = row;
    form.clearErrors();
    form.model_id = String(row.model_id);
    form.name = row.name;
    form.sort_order = row.sort_order ?? 0;
    form.is_active = Boolean(row.is_active);
    form.process_ids = (row.process_ids ?? []).map((id) => Number(id));
    form.tqc_defects = (row.tqc_defects ?? []).map((d) => ({ ...d }));
    defectDraft.value = '';
    sheetOpen.value = true;
}

function addTqcDefect() {
    const name = defectDraft.value.trim();
    if (!name) return;
    if (form.tqc_defects.some((d) => d.defect_name.toLowerCase() === name.toLowerCase())) {
        defectDraft.value = '';
        return;
    }
    const found = props.tqcDefectSuggestions.find((s) => s.defect_name.toLowerCase() === name.toLowerCase());
    form.tqc_defects.push({
        defect_name: found?.defect_name ?? name,
        defect_code: found?.defect_code ?? '',
    });
    defectDraft.value = '';
}

function removeTqcDefect(index) {
    form.tqc_defects.splice(index, 1);
}

function submit() {
    if (editing.value) {
        form.put(`/admin/usp-groups/${editing.value.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                sheetOpen.value = false;
            },
        });
    } else {
        form.post('/admin/usp-groups', {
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
    router.delete(`/admin/usp-groups/${deleteTarget.value.id}`, {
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
    <Head title="Grup USP — Admin Panel" />

    <AdminLayout title="Grup USP">
        <PageHeader
            title="Grup USP (Defect CTQ)"
            description="Kelompokkan proses RQC dan petakan nama defect TQC untuk setiap tab di halaman Defect CTQ."
        >
            <template #actions>
                <Button size="sm" @click="openCreate">
                    <Plus class="size-4" />
                    Tambah Grup USP
                </Button>
            </template>
        </PageHeader>

        <DataTable :columns="columns" :rows="groups.data" :pagination="groups" empty-text="Belum ada grup USP.">
            <template #toolbar>
                <div class="flex flex-col gap-2.5 sm:flex-row sm:items-center sm:justify-between">
                    <div class="relative w-full sm:max-w-xs">
                        <Search class="pointer-events-none absolute left-2.5 top-2.5 size-4 text-muted-foreground" />
                        <Input v-model="filterForm.search" placeholder="Cari nama grup USP..." class="pl-8" />
                    </div>
                    <div class="w-full sm:w-56">
                        <Select v-model="filterForm.model_id" :options="modelFilterOptions" placeholder="Semua model" @change="applyFilters" />
                    </div>
                </div>
            </template>

            <template #cell-name="{ row }">
                <span class="font-medium text-foreground">{{ row.name }}</span>
            </template>

            <template #cell-model_name="{ row }">
                <Badge variant="info">{{ row.model_name }}</Badge>
            </template>

            <template #cell-processes_count="{ row }">
                <Badge
                    :variant="row.processes_count > 0 ? 'default' : 'secondary'"
                    class="tabular-nums"
                    :title="row.process_names?.length ? row.process_names.join(', ') : undefined"
                >
                    {{ row.processes_count }} proses
                </Badge>
            </template>

            <template #cell-tqc_defects="{ row }">
                <div v-if="row.tqc_defects.length" class="flex flex-wrap gap-1">
                    <Badge v-for="d in row.tqc_defects.slice(0, 3)" :key="d.defect_name" variant="warning" class="text-[11px]">
                        {{ d.defect_name }}
                    </Badge>
                    <Badge v-if="row.tqc_defects.length > 3" variant="secondary" class="text-[11px]">
                        +{{ row.tqc_defects.length - 3 }}
                    </Badge>
                </div>
                <span v-else class="text-xs text-muted-foreground">Belum dipetakan</span>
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
                        { key: 'edit', label: 'Edit grup USP', icon: Pencil },
                        { separator: true },
                        { key: 'delete', label: 'Hapus grup USP', icon: Trash2, destructive: true },
                    ]"
                    @select="(item) => handleMenu(row, item)"
                >
                    <template #trigger>
                        <Button variant="ghost" size="icon"><MoreHorizontal class="size-4" /></Button>
                    </template>
                </DropdownMenu>
            </template>
        </DataTable>

        <Sheet v-model:open="sheetOpen" :title="editing ? `Edit Grup USP — ${editing.name}` : 'Tambah Grup USP'">
            <form id="usp-form" class="space-y-4" @submit.prevent="submit">
                <div class="space-y-1.5">
                    <Label required>Model</Label>
                    <Select v-model="form.model_id" :options="modelSelectOptions" placeholder="Pilih model" />
                    <p v-if="form.errors.model_id" class="text-xs text-destructive">{{ form.errors.model_id }}</p>
                </div>
                <div class="grid grid-cols-3 gap-3">
                    <div class="col-span-2 space-y-1.5">
                        <Label for-id="usp-name" required>Nama Grup</Label>
                        <Input id="usp-name" v-model="form.name" placeholder="mis. Shoes Weight" />
                        <p v-if="form.errors.name" class="text-xs text-destructive">{{ form.errors.name }}</p>
                    </div>
                    <div class="space-y-1.5">
                        <Label for-id="usp-sort">Urutan</Label>
                        <Input id="usp-sort" v-model="form.sort_order" type="number" min="0" />
                    </div>
                </div>
                <div class="flex items-center justify-between rounded-lg border border-border bg-muted/20 px-3.5 py-2.5">
                    <div>
                        <div class="text-sm font-medium text-foreground">Status aktif</div>
                        <div class="text-xs text-muted-foreground">Tampilkan sebagai tab pada halaman Defect CTQ.</div>
                    </div>
                    <Switch v-model="form.is_active" />
                </div>

                <div class="space-y-2 rounded-lg border border-border p-3.5">
                    <div class="flex items-center justify-between gap-2">
                        <div>
                            <div class="text-xs font-semibold text-foreground">Proses RQC</div>
                            <div class="text-xs text-muted-foreground">Pilih proses aktif model ini yang masuk ke grup USP.</div>
                        </div>
                        <Badge v-if="form.model_id" variant="secondary" class="shrink-0 tabular-nums">
                            {{ form.process_ids.length }} dipilih
                        </Badge>
                    </div>

                    <p v-if="!form.model_id" class="text-xs text-muted-foreground">
                        Pilih model terlebih dahulu untuk menampilkan daftar proses.
                    </p>
                    <p v-else-if="availableProcesses.length === 0" class="text-xs text-muted-foreground">
                        Model ini belum memiliki proses CTQ aktif.
                    </p>
                    <div v-else class="max-h-56 space-y-1.5 overflow-y-auto pr-1">
                        <label
                            v-for="proc in availableProcesses"
                            :key="proc.id"
                            class="flex cursor-pointer items-center justify-between gap-2 rounded-md border px-2.5 py-2 text-xs transition"
                            :class="
                                form.process_ids.includes(proc.id)
                                    ? 'border-primary/40 bg-primary/5'
                                    : 'border-border bg-background hover:bg-muted/30'
                            "
                        >
                            <span class="flex min-w-0 items-center gap-2">
                                <input
                                    type="checkbox"
                                    class="size-3.5 rounded border-input text-primary focus:ring-primary"
                                    :checked="form.process_ids.includes(proc.id)"
                                    @change="toggleProcess(proc.id)"
                                />
                                <span class="truncate font-medium text-foreground">{{ proc.name }}</span>
                            </span>
                            <span class="flex shrink-0 items-center gap-1.5">
                                <Badge variant="secondary" class="text-[10px]">{{ proc.area_name }}</Badge>
                                <Badge
                                    v-if="proc.usp_group_id && (!editing || Number(proc.usp_group_id) !== Number(editing.id))"
                                    variant="warning"
                                    class="text-[10px]"
                                    :title="`Saat ini di grup ${proc.usp_group_name}`"
                                >
                                    {{ proc.usp_group_name }}
                                </Badge>
                            </span>
                        </label>
                    </div>
                </div>

                <div class="space-y-2 rounded-lg border border-border p-3.5">
                    <div>
                        <div class="text-xs font-semibold text-foreground">Pemetaan Defect TQC</div>
                        <div class="text-xs text-muted-foreground">Pilih atau ketik nama defect TQC yang masuk ke grup ini.</div>
                    </div>
                    <div class="flex gap-2">
                        <Input
                            v-model="defectDraft"
                            list="tqc-defect-list"
                            placeholder="Nama defect TQC..."
                            @keydown.enter.prevent="addTqcDefect"
                        />
                        <Button type="button" variant="outline" size="sm" @click="addTqcDefect">Tambah</Button>
                    </div>
                    <datalist id="tqc-defect-list">
                        <option v-for="s in tqcDefectSuggestions" :key="s.defect_name" :value="s.defect_name" />
                    </datalist>

                    <div v-if="form.tqc_defects.length" class="flex flex-wrap gap-1.5 pt-1">
                        <span
                            v-for="(d, idx) in form.tqc_defects"
                            :key="d.defect_name"
                            class="inline-flex items-center gap-1 rounded-md border border-border bg-muted/40 px-2 py-1 text-xs text-foreground"
                        >
                            <span>{{ d.defect_name }}</span>
                            <button type="button" class="text-muted-foreground hover:text-destructive" @click="removeTqcDefect(idx)">
                                <X class="size-3" />
                            </button>
                        </span>
                    </div>
                </div>
            </form>
            <template #footer>
                <Button variant="outline" :disabled="form.processing" @click="sheetOpen = false">Batal</Button>
                <Button type="submit" form="usp-form" :disabled="form.processing">
                    {{ form.processing ? 'Menyimpan...' : 'Simpan' }}
                </Button>
            </template>
        </Sheet>

        <ConfirmDialog
            v-model:open="deleteOpen"
            title="Hapus grup USP?"
            :description="deleteTarget ? `Grup USP ${deleteTarget.name} akan dihapus dan tautan prosesnya dilepas.` : ''"
            confirm-label="Ya, hapus"
            :processing="deleting"
            @confirm="confirmDelete"
        />
    </AdminLayout>
</template>
