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
    users: { type: Object, required: true },
    counts: { type: Object, required: true },
    filters: { type: Object, required: true },
    roles: { type: Array, required: true },
    models: { type: Array, required: true },
});

const filterForm = reactive({
    search: props.filters.search ?? '',
    role: props.filters.role ?? '',
    model_id: props.filters.model_id ? String(props.filters.model_id) : '',
});

const modelFilterOptions = computed(() => [
    { value: '', label: 'Model roving: Semua' },
    ...props.models.map((m) => ({ value: String(m.id), label: m.name })),
]);

function rowMenuItems(row) {
    const items = [{ key: 'edit', label: 'Edit pengguna', icon: Pencil }];
    if (!row.is_self) {
        items.push({ separator: true });
        items.push({ key: 'delete', label: 'Hapus pengguna', icon: Trash2, destructive: true });
    }
    return items;
}

function handleRowMenu(row, item) {
    if (item.key === 'edit') openEdit(row);
    else if (item.key === 'delete') askDelete(row);
}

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
    if (filterForm.role) query.role = filterForm.role;
    if (filterForm.model_id) query.model_id = filterForm.model_id;

    router.get('/admin/users', query, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

function setRoleFilter(role) {
    filterForm.role = role;
    applyFilters();
}

const columns = [
    { key: 'name', label: 'Pengguna' },
    { key: 'role', label: 'Peran' },
    { key: 'models', label: 'Akses Modul & Model' },
    { key: 'status', label: 'Status' },
    { key: 'actions', label: '', align: 'right' },
];

// Slide-over Sheet untuk Tambah / Edit
const sheetOpen = ref(false);
const editingUser = ref(null);

const form = useForm({
    name: '',
    nik: '',
    email: '',
    password: '',
    role: 'roving',
    is_active: true,
    can_access_dashboard: true,
    can_access_documents: true,
    model_ids: [],
});

function openCreate() {
    editingUser.value = null;
    form.reset();
    form.clearErrors();
    form.role = 'roving';
    form.is_active = true;
    form.can_access_dashboard = true;
    form.can_access_documents = true;
    form.model_ids = [];
    sheetOpen.value = true;
}

function openEdit(user) {
    editingUser.value = user;
    form.clearErrors();
    form.name = user.name;
    form.nik = user.nik ?? '';
    form.email = user.email;
    form.password = '';
    form.role = user.role;
    form.is_active = Boolean(user.is_active);
    form.can_access_dashboard = Boolean(user.can_access_dashboard ?? true);
    form.can_access_documents = Boolean(user.can_access_documents ?? true);
    form.model_ids = [...(user.model_ids ?? [])];
    sheetOpen.value = true;
}

function toggleModelAssignment(id) {
    if (form.model_ids.includes(id)) {
        form.model_ids = form.model_ids.filter((item) => item !== id);
    } else {
        form.model_ids = [...form.model_ids, id];
    }
}

function submitUser() {
    if (editingUser.value) {
        form.put(`/admin/users/${editingUser.value.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                sheetOpen.value = false;
            },
        });
    } else {
        form.post('/admin/users', {
            preserveScroll: true,
            onSuccess: () => {
                sheetOpen.value = false;
            },
        });
    }
}

// Konfirmasi Hapus
const deleteTarget = ref(null);
const deleteOpen = ref(false);
const deleting = ref(false);

function askDelete(user) {
    deleteTarget.value = user;
    deleteOpen.value = true;
}

function confirmDelete() {
    if (!deleteTarget.value) return;
    deleting.value = true;
    router.delete(`/admin/users/${deleteTarget.value.id}`, {
        preserveScroll: true,
        onFinish: () => {
            deleting.value = false;
            deleteOpen.value = false;
            deleteTarget.value = null;
        },
    });
}

function initials(name) {
    return (name || '?')
        .split(/\s+/)
        .slice(0, 2)
        .map((p) => p[0]?.toUpperCase() ?? '')
        .join('');
}

const roleTabs = [
    { key: '', label: 'Semua', countKey: 'all' },
    { key: 'admin', label: 'Admin', countKey: 'admin' },
    { key: 'document', label: 'Document', countKey: 'document' },
    { key: 'roving', label: 'Roving', countKey: 'roving' },
    { key: 'auditor', label: 'Auditor', countKey: 'auditor' },
];
</script>

<template>
    <Head title="Pengguna — Admin Panel" />

    <AdminLayout title="Pengguna">
        <PageHeader
            title="Manajemen Pengguna"
            description="Kelola akun admin, roving (beserta penugasan model RQC), dan auditor."
        >
            <template #actions>
                <Button size="sm" @click="openCreate">
                    <Plus class="size-4" />
                    Tambah Pengguna
                </Button>
            </template>
        </PageHeader>

        <!-- Segmented Role Tabs -->
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div class="inline-flex rounded-lg border border-border bg-card p-1 shadow-sm">
                <button
                    v-for="tab in roleTabs"
                    :key="tab.key"
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-md px-3 py-1 text-xs font-medium transition-colors"
                    :class="
                        filterForm.role === tab.key
                            ? 'bg-primary text-primary-foreground shadow-sm'
                            : 'text-muted-foreground hover:bg-accent hover:text-foreground'
                    "
                    @click="setRoleFilter(tab.key)"
                >
                    <span>{{ tab.label }}</span>
                    <span class="rounded bg-black/10 px-1.5 py-0.5 text-[10px] tabular-nums dark:bg-white/15">
                        {{ counts[tab.countKey] }}
                    </span>
                </button>
            </div>
        </div>

        <DataTable
            :columns="columns"
            :rows="users.data"
            :pagination="users"
            empty-text="Tidak ada pengguna yang cocok dengan filter."
        >
            <template #toolbar>
                <div class="flex flex-col gap-2.5 sm:flex-row sm:items-center sm:justify-between">
                    <div class="relative w-full sm:max-w-xs">
                        <Search class="pointer-events-none absolute left-2.5 top-2.5 size-4 text-muted-foreground" />
                        <Input
                            v-model="filterForm.search"
                            placeholder="Cari nama, NIK, atau email..."
                            class="pl-8"
                        />
                    </div>

                    <div class="w-full sm:w-56">
                        <Select
                            v-model="filterForm.model_id"
                            :options="modelFilterOptions"
                            placeholder="Model roving: Semua"
                            @change="applyFilters"
                        />
                    </div>
                </div>
            </template>

            <template #cell-name="{ row }">
                <div class="flex items-center gap-3">
                    <div class="flex size-8 shrink-0 items-center justify-center rounded-full bg-muted text-xs font-semibold text-foreground">
                        {{ initials(row.name) }}
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-1.5 font-medium text-foreground">
                            <span class="truncate">{{ row.name }}</span>
                            <Badge v-if="row.is_self" variant="secondary" class="text-[10px]">Anda</Badge>
                        </div>
                        <div class="truncate text-xs text-muted-foreground">
                            <span v-if="row.nik" class="font-mono">{{ row.nik }}</span>
                            <span v-if="row.nik && row.email"> &middot; </span>
                            <span>{{ row.email }}</span>
                        </div>
                    </div>
                </div>
            </template>

            <template #cell-role="{ row }">
                <Badge
                    :variant="row.role === 'admin' ? 'default' : row.role === 'roving' ? 'secondary' : 'outline'"
                >
                    {{ row.role_label }}
                </Badge>
            </template>

            <template #cell-models="{ row }">
                <div v-if="row.role === 'roving'" class="flex flex-wrap gap-1">
                    <Badge
                        v-for="m in row.models.slice(0, 3)"
                        :key="m.id"
                        variant="outline"
                        class="text-[11px]"
                    >
                        {{ m.name }}
                    </Badge>
                    <Badge v-if="row.models.length > 3" variant="secondary" class="text-[11px]">
                        +{{ row.models.length - 3 }}
                    </Badge>
                    <span v-if="!row.models.length" class="text-xs text-amber-600 dark:text-amber-400">
                        Belum ditugaskan
                    </span>
                </div>
                <div v-else-if="row.role === 'auditor'" class="space-y-1">
                    <div class="flex flex-wrap gap-1">
                        <Badge v-if="row.can_access_dashboard" variant="secondary" class="text-[10px]">
                            Dashboard
                        </Badge>
                        <Badge v-if="row.can_access_documents" variant="secondary" class="text-[10px]">
                            CTQ Document
                        </Badge>
                    </div>
                    <div class="flex flex-wrap gap-1">
                        <Badge
                            v-for="m in row.models.slice(0, 3)"
                            :key="m.id"
                            variant="outline"
                            class="text-[10px]"
                        >
                            {{ m.name }}
                        </Badge>
                        <Badge v-if="row.models.length > 3" variant="secondary" class="text-[10px]">
                            +{{ row.models.length - 3 }}
                        </Badge>
                        <span v-if="!row.models.length" class="text-[11px] text-muted-foreground">
                            Semua model aktif
                        </span>
                    </div>
                </div>
                <span v-else-if="row.role === 'document'" class="text-xs text-muted-foreground">
                    Kelola &amp; Portal CTQ Document
                </span>
                <span v-else class="text-xs text-muted-foreground">—</span>
            </template>

            <template #cell-status="{ row }">
                <span class="inline-flex items-center gap-1.5 text-xs font-medium">
                    <span
                        class="size-2 rounded-full"
                        :class="row.is_active ? 'bg-emerald-500' : 'bg-slate-300 dark:bg-slate-600'"
                    />
                    <span :class="row.is_active ? 'text-foreground' : 'text-muted-foreground'">
                        {{ row.is_active ? 'Aktif' : 'Nonaktif' }}
                    </span>
                </span>
            </template>

            <template #cell-actions="{ row }">
                <DropdownMenu :items="rowMenuItems(row)" @select="(item) => handleRowMenu(row, item)">
                    <template #trigger>
                        <Button variant="ghost" size="icon" aria-label="Menu aksi">
                            <MoreHorizontal class="size-4" />
                        </Button>
                    </template>
                </DropdownMenu>
            </template>
        </DataTable>

        <!-- Slide-over Sheet untuk Tambah / Edit Pengguna -->
        <Sheet
            v-model:open="sheetOpen"
            :title="editingUser ? `Edit Pengguna — ${editingUser.name}` : 'Tambah Pengguna Baru'"
            description="Login mendukung NIK atau email. Penugasan model RQC berlaku untuk peran Roving."
        >
            <form id="user-sheet-form" class="space-y-4" @submit.prevent="submitUser">
                <div class="space-y-1.5">
                    <Label for-id="user-name" required>Nama lengkap</Label>
                    <Input id="user-name" v-model="form.name" placeholder="Nama lengkap pengguna" />
                    <p v-if="form.errors.name" class="text-xs text-destructive">{{ form.errors.name }}</p>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div class="space-y-1.5">
                        <Label for-id="user-nik">NIK</Label>
                        <Input id="user-nik" v-model="form.nik" placeholder="Opsional, unik" />
                        <p v-if="form.errors.nik" class="text-xs text-destructive">{{ form.errors.nik }}</p>
                    </div>
                    <div class="space-y-1.5">
                        <Label for-id="user-email" required>Email</Label>
                        <Input id="user-email" v-model="form.email" type="email" placeholder="nama@perusahaan.com" />
                        <p v-if="form.errors.email" class="text-xs text-destructive">{{ form.errors.email }}</p>
                    </div>
                </div>

                <div class="space-y-1.5">
                    <Label for-id="user-password" :required="!editingUser">
                        Kata sandi {{ editingUser ? '(kosongkan bila tidak diubah)' : '' }}
                    </Label>
                    <Input id="user-password" v-model="form.password" type="password" placeholder="Minimal 6 karakter" />
                    <p v-if="form.errors.password" class="text-xs text-destructive">{{ form.errors.password }}</p>
                </div>

                <div class="space-y-1.5">
                    <Label required>Peran</Label>
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                        <button
                            v-for="r in roles"
                            :key="r.value"
                            type="button"
                            :disabled="editingUser?.is_self && r.value !== 'admin'"
                            class="rounded-md border px-3 py-2 text-xs font-medium transition-colors disabled:cursor-not-allowed disabled:opacity-45"
                            :class="
                                form.role === r.value
                                    ? 'border-primary bg-primary/10 text-primary'
                                    : 'border-border bg-card text-muted-foreground hover:bg-accent hover:text-foreground'
                            "
                            @click="form.role = r.value"
                        >
                            {{ r.label }}
                        </button>
                    </div>
                    <p v-if="form.errors.role" class="text-xs text-destructive">{{ form.errors.role }}</p>
                </div>

                <div class="flex items-center justify-between rounded-lg border border-border bg-muted/20 px-3.5 py-2.5">
                    <div>
                        <div class="text-sm font-medium text-foreground">Status aktif</div>
                        <div class="text-xs text-muted-foreground">Akun nonaktif tidak bisa masuk ke aplikasi.</div>
                    </div>
                    <Switch v-model="form.is_active" :disabled="Boolean(editingUser?.is_self)" />
                </div>

                <div v-if="form.role === 'roving'" class="space-y-2 rounded-lg border border-border p-3.5">
                    <div>
                        <div class="text-xs font-semibold text-foreground">Penugasan Model RQC</div>
                        <div class="text-[11px] text-muted-foreground">
                            Roving hanya dapat memilih dan menginput model yang ditugaskan di sini.
                        </div>
                    </div>

                    <div v-if="models.length" class="flex flex-wrap gap-1.5 pt-1">
                        <button
                            v-for="m in models"
                            :key="m.id"
                            type="button"
                            class="rounded-md border px-2.5 py-1 text-xs font-medium transition-colors"
                            :class="
                                form.model_ids.includes(m.id)
                                    ? 'border-primary bg-primary text-primary-foreground shadow-sm'
                                    : 'border-border bg-card text-muted-foreground hover:bg-accent hover:text-foreground'
                            "
                            @click="toggleModelAssignment(m.id)"
                        >
                            {{ m.name }}
                        </button>
                    </div>
                    <p v-else class="text-xs text-muted-foreground">Belum ada model aktif.</p>
                </div>

                <div v-if="form.role === 'auditor'" class="space-y-3 rounded-lg border border-border p-3.5">
                    <div>
                        <div class="text-xs font-semibold text-foreground">Pembatasan Akses Auditor</div>
                        <div class="text-[11px] text-muted-foreground">
                            Pilih modul yang boleh dilihat auditor ini (minimal satu).
                        </div>
                    </div>

                    <div class="space-y-2">
                        <div class="flex items-center justify-between rounded-md border border-border/70 bg-muted/20 px-3 py-2">
                            <div>
                                <div class="text-xs font-medium text-foreground">CTQ Audit Dashboard</div>
                                <div class="text-[11px] text-muted-foreground">Dashboard pass rate RQC &amp; TQC (/).</div>
                            </div>
                            <Switch v-model="form.can_access_dashboard" />
                        </div>

                        <div class="flex items-center justify-between rounded-md border border-border/70 bg-muted/20 px-3 py-2">
                            <div>
                                <div class="text-xs font-medium text-foreground">CTQ Document</div>
                                <div class="text-[11px] text-muted-foreground">Portal dokumen audit &amp; QR (/ctq-documents).</div>
                            </div>
                            <Switch v-model="form.can_access_documents" />
                        </div>

                        <p v-if="form.errors.can_access_dashboard" class="text-xs text-destructive">
                            {{ form.errors.can_access_dashboard }}
                        </p>
                    </div>

                    <div class="space-y-1.5 border-t border-border pt-2.5">
                        <div class="text-xs font-semibold text-foreground">Batasi Model (Opsional)</div>
                        <div class="text-[11px] text-muted-foreground">
                            Pilih model tertentu untuk membatasi akses auditor. Kosongkan agar dapat melihat semua model aktif.
                        </div>

                        <div v-if="models.length" class="flex flex-wrap gap-1.5 pt-1">
                            <button
                                v-for="m in models"
                                :key="m.id"
                                type="button"
                                class="rounded-md border px-2.5 py-1 text-xs font-medium transition-colors"
                                :class="
                                    form.model_ids.includes(m.id)
                                        ? 'border-primary bg-primary text-primary-foreground shadow-sm'
                                        : 'border-border bg-card text-muted-foreground hover:bg-accent hover:text-foreground'
                                "
                                @click="toggleModelAssignment(m.id)"
                            >
                                {{ m.name }}
                            </button>
                        </div>
                        <p v-else class="text-xs text-muted-foreground">Belum ada model aktif.</p>
                    </div>
                </div>
            </form>

            <template #footer>
                <Button variant="outline" :disabled="form.processing" @click="sheetOpen = false">
                    Batal
                </Button>
                <Button type="submit" form="user-sheet-form" :disabled="form.processing">
                    {{ form.processing ? 'Menyimpan...' : editingUser ? 'Simpan perubahan' : 'Buat pengguna' }}
                </Button>
            </template>
        </Sheet>

        <ConfirmDialog
            v-model:open="deleteOpen"
            title="Hapus pengguna?"
            :description="deleteTarget ? `Pengguna ${deleteTarget.name} akan dihapus permanen bila belum memiliki riwayat RQC.` : ''"
            confirm-label="Ya, hapus"
            :processing="deleting"
            @confirm="confirmDelete"
        />
    </AdminLayout>
</template>
