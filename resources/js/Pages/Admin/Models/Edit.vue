<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Boxes,
    Copy,
    ImageIcon,
    Pencil,
    Plus,
    Power,
    Save,
    Trash2,
    X,
} from 'lucide-vue-next';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import ConfirmDialog from '@/Components/Admin/ConfirmDialog.vue';
import Badge from '@/Components/ui/Badge.vue';
import Button from '@/Components/ui/Button.vue';
import Card from '@/Components/ui/Card.vue';
import Checkbox from '@/Components/ui/Checkbox.vue';
import Dialog from '@/Components/ui/Dialog.vue';
import Input from '@/Components/ui/Input.vue';
import Label from '@/Components/ui/Label.vue';
import Select from '@/Components/ui/Select.vue';
import Sheet from '@/Components/ui/Sheet.vue';
import Switch from '@/Components/ui/Switch.vue';

const props = defineProps({
    model: { type: Object, required: true },
    processes: { type: Array, required: true },
    cells: { type: Array, required: true },
    articles: { type: Array, required: true },
    uspGroups: { type: Array, required: true },
    options: { type: Object, required: true },
});

function ctqTypeVariant(name) {
    const val = (name || '').toLowerCase();
    if (val.includes('appearance')) return 'success';
    if (val.includes('function')) return 'warning';
    return 'destructive';
}

const activeTab = ref('processes');

// --- Tab 1: Profil & Artikel ---
const profileForm = useForm({
    _method: 'PUT',
    name: props.model.name,
    is_active: Boolean(props.model.is_active),
    photo: null,
    remove_photo: false,
    article_ids: [...(props.model.article_ids ?? [])],
});

function toggleArticle(id) {
    if (profileForm.article_ids.includes(id)) {
        profileForm.article_ids = profileForm.article_ids.filter((a) => a !== id);
    } else {
        profileForm.article_ids = [...profileForm.article_ids, id];
    }
}

function submitProfile() {
    profileForm.post(`/admin/models/${props.model.id}`, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            profileForm.photo = null;
            profileForm.remove_photo = false;
        },
    });
}

// --- Tab 2: Proses & Defect dikelompokkan per Area ---
const processesByArea = computed(() => {
    const groups = new Map();
    for (const p of props.processes) {
        if (!groups.has(p.area_id)) {
            groups.set(p.area_id, {
                area_id: p.area_id,
                area_name: p.area_name,
                items: [],
            });
        }
        groups.get(p.area_id).items.push(p);
    }
    return Array.from(groups.values());
});

const processSheetOpen = ref(false);
const editingProcess = ref(null);
const processForm = useForm({
    model_id: props.model.id,
    area_id: '',
    ctq_type_id: '',
    usp_group_id: '',
    name: '',
    qty_check_default: 20,
    is_usp: false,
    sort_order: 0,
    is_active: true,
});

function openCreateProcess(areaId = '') {
    editingProcess.value = null;
    processForm.reset();
    processForm.clearErrors();
    processForm.model_id = props.model.id;
    processForm.area_id = areaId ? String(areaId) : '';
    processForm.qty_check_default = 20;
    processForm.is_active = true;
    processSheetOpen.value = true;
}

function openEditProcess(p) {
    editingProcess.value = p;
    processForm.clearErrors();
    processForm.model_id = props.model.id;
    processForm.area_id = String(p.area_id);
    processForm.ctq_type_id = String(p.ctq_type_id);
    processForm.usp_group_id = p.usp_group_id ? String(p.usp_group_id) : '';
    processForm.name = p.name;
    processForm.qty_check_default = p.qty_check_default;
    processForm.is_usp = Boolean(p.is_usp);
    processForm.sort_order = p.sort_order ?? 0;
    processForm.is_active = Boolean(p.is_active);
    processSheetOpen.value = true;
}

function submitProcess() {
    processForm.clearErrors();

    let hasError = false;
    if (!processForm.area_id) {
        processForm.setError('area_id', 'Area wajib dipilih terlebih dahulu.');
        hasError = true;
    }
    if (!String(processForm.name ?? '').trim()) {
        processForm.setError('name', 'Nama proses wajib diisi.');
        hasError = true;
    }
    if (!processForm.ctq_type_id) {
        processForm.setError('ctq_type_id', 'Tipe CTQ wajib dipilih.');
        hasError = true;
    }
    if (hasError) return;

    if (editingProcess.value) {
        processForm.put(`/admin/model-processes/${editingProcess.value.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                processSheetOpen.value = false;
            },
        });
    } else {
        processForm.post('/admin/model-processes', {
            preserveScroll: true,
            onSuccess: () => {
                processSheetOpen.value = false;
            },
        });
    }
}

function toggleAreaStatus(areaId, active) {
    router.post(
        `/admin/models/${props.model.id}/toggle-area`,
        { area_id: areaId, is_active: active },
        { preserveScroll: true },
    );
}

function isAreaActive(group) {
    return group.items.some((p) => p.is_active);
}

// Inline tambah defect per proses
const defectDrafts = ref({});
function addDefect(processId) {
    const name = (defectDrafts.value[processId] ?? '').trim();
    if (!name) return;
    router.post(
        `/admin/model-processes/${processId}/defects`,
        { name, is_active: true },
        {
            preserveScroll: true,
            onSuccess: () => {
                defectDrafts.value[processId] = '';
            },
        },
    );
}

function removeDefect(defectId) {
    router.delete(`/admin/process-defects/${defectId}`, { preserveScroll: true });
}

// --- Tab 3: Visibilitas Cell ---
const cellState = ref(
    props.cells.map((c) => ({
        id: c.id,
        name: c.name,
        factory: c.factory,
        is_active: Boolean(c.is_active),
    })),
);

const cellsByFactory = computed(() => {
    const map = new Map();
    for (const c of cellState.value) {
        if (!map.has(c.factory)) map.set(c.factory, []);
        map.get(c.factory).push(c);
    }
    return Array.from(map.entries());
});

const savingCells = ref(false);
function saveCells() {
    savingCells.value = true;
    router.post(
        `/admin/models/${props.model.id}/sync-cells`,
        {
            cells: cellState.value.map((c) => ({
                cell_id: c.id,
                is_active: c.is_active,
            })),
        },
        {
            preserveScroll: true,
            onFinish: () => {
                savingCells.value = false;
            },
        },
    );
}

// Duplikat setup & Hapus model
const dupOpen = ref(false);
const dupForm = useForm({ source_model_id: '' });
function submitDuplicate() {
    dupForm.post(`/admin/models/${props.model.id}/duplicate`, {
        preserveScroll: true,
        onSuccess: () => {
            dupOpen.value = false;
        },
    });
}

const deleteTarget = ref(null);
const deleteType = ref('model');
const deleteOpen = ref(false);
const deleting = ref(false);

function askDeleteModel() {
    deleteType.value = 'model';
    deleteTarget.value = props.model;
    deleteOpen.value = true;
}

function askDeleteProcess(p) {
    deleteType.value = 'process';
    deleteTarget.value = p;
    deleteOpen.value = true;
}

function confirmDelete() {
    if (!deleteTarget.value) return;
    deleting.value = true;
    const url =
        deleteType.value === 'model'
            ? `/admin/models/${deleteTarget.value.id}`
            : `/admin/model-processes/${deleteTarget.value.id}`;

    router.delete(url, {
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
    <Head :title="`${model.name} — Setup CTQ`" />

    <AdminLayout :title="`Setup Model · ${model.name}`">
        <!-- Header -->
        <div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-center gap-3">
                <Link
                    href="/admin/models"
                    class="inline-flex size-9 items-center justify-center rounded-md border border-border bg-card text-muted-foreground hover:bg-accent hover:text-foreground"
                >
                    <ArrowLeft class="size-4" />
                </Link>
                <div>
                    <div class="flex items-center gap-2">
                        <Boxes class="size-5 shrink-0 text-primary" />
                        <h1 class="text-2xl font-semibold tracking-tight text-foreground">{{ model.name }}</h1>
                        <Badge :variant="model.is_active ? 'success' : 'secondary'">
                            {{ model.is_active ? 'Aktif' : 'Nonaktif' }}
                        </Badge>
                    </div>
                    <p class="mt-0.5 text-sm text-muted-foreground">
                        Workspace terpadu untuk profil, proses &amp; defect CTQ, visibilitas cell, dan grup USP.
                    </p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <Button variant="outline" size="sm" @click="dupOpen = true">
                    <Copy class="size-4" />
                    Duplikat dari Model Lain
                </Button>
                <Button variant="outline" size="sm" class="text-destructive hover:bg-destructive/10" @click="askDeleteModel">
                    <Trash2 class="size-4" />
                    Hapus Model
                </Button>
            </div>
        </div>

        <!-- Blue-accented shadcn Tabs -->
        <div class="mb-6 inline-flex flex-wrap gap-1 rounded-lg border border-border bg-card p-1 shadow-sm">
            <button
                v-for="tab in [
                    { key: 'processes', label: `Proses & Defect (${processes.length})` },
                    { key: 'profile', label: 'Profil & Artikel' },
                    { key: 'cells', label: 'Visibilitas Cell' },
                    { key: 'usp', label: `Grup USP (${uspGroups.length})` },
                ]"
                :key="tab.key"
                type="button"
                class="rounded-md px-3.5 py-1.5 text-xs font-medium transition-colors"
                :class="
                    activeTab === tab.key
                        ? 'bg-primary text-primary-foreground shadow-sm'
                        : 'text-muted-foreground hover:bg-accent hover:text-foreground'
                "
                @click="activeTab = tab.key"
            >
                {{ tab.label }}
            </button>
        </div>

        <!-- TAB 1: PROSES & DEFECT -->
        <div v-if="activeTab === 'processes'" class="space-y-5">
            <div class="flex items-center justify-between">
                <p class="text-sm text-muted-foreground">
                    Proses dikelompokkan per Area. Tambah defect langsung di dalam kartu proses.
                </p>
                <Button size="sm" @click="openCreateProcess()">
                    <Plus class="size-4" />
                    Tambah Proses
                </Button>
            </div>

            <div v-if="processesByArea.length" class="space-y-5">
                <Card v-for="group in processesByArea" :key="group.area_id" class="overflow-hidden">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-border bg-muted/30 px-5 py-3">
                        <div class="flex items-center gap-2">
                            <h2 class="text-base font-semibold text-foreground">{{ group.area_name }}</h2>
                            <Badge variant="info">{{ group.items.length }} proses</Badge>
                        </div>
                        <label class="inline-flex cursor-pointer items-center gap-2 text-xs font-medium text-muted-foreground">
                            <Switch
                                :model-value="isAreaActive(group)"
                                @update:model-value="(val) => toggleAreaStatus(group.area_id, val)"
                            />
                            <span :class="isAreaActive(group) ? 'text-foreground' : 'text-muted-foreground'">
                                {{ isAreaActive(group) ? 'Area Aktif' : 'Area Nonaktif' }}
                            </span>
                        </label>
                    </div>

                    <div class="divide-y divide-border/70">
                        <div v-for="proc in group.items" :key="proc.id" class="p-4">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="space-y-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-medium text-foreground" :class="!proc.is_active && 'line-through opacity-60'">
                                            {{ proc.name }}
                                        </span>
                                        <Badge :variant="ctqTypeVariant(proc.ctq_type_name)">{{ proc.ctq_type_name }}</Badge>
                                        <Badge variant="secondary" class="font-mono text-[11px]">{{ proc.qty_check_default }} pcs</Badge>
                                        <Badge v-if="proc.is_usp" variant="destructive">USP</Badge>
                                        <Badge v-if="proc.usp_group_name" variant="warning">{{ proc.usp_group_name }}</Badge>
                                        <Badge v-if="!proc.is_active" variant="secondary">Nonaktif</Badge>
                                    </div>
                                </div>

                                <div class="flex items-center gap-1">
                                    <Button variant="ghost" size="icon" title="Edit proses" @click="openEditProcess(proc)">
                                        <Pencil class="size-4" />
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        class="text-destructive hover:bg-destructive/10"
                                        title="Hapus proses"
                                        @click="askDeleteProcess(proc)"
                                    >
                                        <Trash2 class="size-4" />
                                    </Button>
                                </div>
                            </div>

                            <!-- Inline Defects List -->
                            <div class="mt-3 flex flex-wrap items-center gap-1.5">
                                <span
                                    v-for="defect in proc.defects"
                                    :key="defect.id"
                                    class="inline-flex items-center gap-1.5 rounded-md border border-border bg-muted/40 px-2.5 py-1 text-xs text-foreground"
                                >
                                    <span>{{ defect.name }}</span>
                                    <button
                                        type="button"
                                        class="text-muted-foreground hover:text-destructive"
                                        title="Hapus defect"
                                        @click="removeDefect(defect.id)"
                                    >
                                        <X class="size-3" />
                                    </button>
                                </span>

                                <form class="inline-flex items-center gap-1" @submit.prevent="addDefect(proc.id)">
                                    <input
                                        v-model="defectDrafts[proc.id]"
                                        type="text"
                                        placeholder="+ Tambah defect..."
                                        class="h-7 w-40 rounded-md border border-dashed border-input bg-transparent px-2 text-xs text-foreground placeholder:text-muted-foreground focus:border-primary focus:outline-none"
                                    />
                                    <Button v-if="(defectDrafts[proc.id] ?? '').trim()" type="submit" size="sm" class="h-7 px-2 text-xs">
                                        Simpan
                                    </Button>
                                </form>
                            </div>
                        </div>
                    </div>
                </Card>
            </div>

            <Card v-else class="p-10 text-center">
                <p class="text-sm text-muted-foreground">
                    Belum ada proses CTQ pada model ini. Tambah proses manual atau gunakan tombol <strong>Duplikat dari Model Lain</strong>.
                </p>
            </Card>
        </div>

        <!-- TAB 2: PROFIL & ARTIKEL -->
        <div v-else-if="activeTab === 'profile'" class="grid gap-6 lg:grid-cols-12">
            <Card class="p-5 lg:col-span-5">
                <h2 class="text-base font-semibold text-foreground">Identitas &amp; Foto Model</h2>
                <p class="mt-0.5 text-sm text-muted-foreground">Foto tampil di pemilih model &amp; header Dashboard Auditor.</p>

                <form class="mt-4 space-y-4" @submit.prevent="submitProfile">
                    <div class="flex h-40 items-center justify-center overflow-hidden rounded-lg border border-border bg-muted/20">
                        <img v-if="model.photo_url && !profileForm.remove_photo" :src="model.photo_url" :alt="model.name" class="h-full w-full object-contain p-3" />
                        <ImageIcon v-else class="size-10 text-muted-foreground/40" />
                    </div>

                    <div class="space-y-1.5">
                        <Label for-id="edit-m-name" required>Nama Model</Label>
                        <Input id="edit-m-name" v-model="profileForm.name" />
                        <p v-if="profileForm.errors.name" class="text-xs text-destructive">{{ profileForm.errors.name }}</p>
                    </div>

                    <div class="space-y-1.5">
                        <Label for-id="edit-m-photo">Ganti Foto</Label>
                        <input
                            id="edit-m-photo"
                            type="file"
                            accept="image/*"
                            class="block w-full rounded-md border border-input bg-transparent px-3 py-1.5 text-xs text-foreground file:mr-3 file:rounded file:border-0 file:bg-primary file:px-2.5 file:py-1 file:text-xs file:font-medium file:text-primary-foreground"
                            @change="(e) => (profileForm.photo = e.target.files?.[0] ?? null)"
                        />
                        <label v-if="model.photo_url" class="mt-2 inline-flex cursor-pointer items-center gap-2 text-xs text-muted-foreground">
                            <Checkbox v-model="profileForm.remove_photo" />
                            <span>Hapus foto saat ini</span>
                        </label>
                    </div>

                    <div class="flex items-center justify-between rounded-lg border border-border bg-muted/20 px-3.5 py-2.5">
                        <div>
                            <div class="text-sm font-medium text-foreground">Model aktif</div>
                            <div class="text-xs text-muted-foreground">Model nonaktif disembunyikan dari form input RQC.</div>
                        </div>
                        <Switch v-model="profileForm.is_active" />
                    </div>

                    <Button type="submit" :disabled="profileForm.processing" class="w-full">
                        <Save class="size-4" />
                        {{ profileForm.processing ? 'Menyimpan...' : 'Simpan Profil & Artikel' }}
                    </Button>
                </form>
            </Card>

            <Card class="p-5 lg:col-span-7">
                <h2 class="text-base font-semibold text-foreground">Artikel / SKU Milik Model</h2>
                <p class="mt-0.5 text-sm text-muted-foreground">
                    Pilih artikel yang dipetakan ke model ini untuk mencocokkan data impor TQC.
                </p>

                <div v-if="articles.length" class="mt-4 flex flex-wrap gap-2">
                    <button
                        v-for="art in articles"
                        :key="art.id"
                        type="button"
                        class="rounded-md border px-3 py-1.5 text-xs font-medium transition-colors"
                        :class="
                            profileForm.article_ids.includes(art.id)
                                ? 'border-primary bg-primary text-primary-foreground shadow-sm'
                                : art.available
                                    ? 'border-border bg-card text-foreground hover:bg-accent'
                                    : 'border-border/60 bg-muted/30 text-muted-foreground hover:border-amber-500/60'
                        "
                        @click="toggleArticle(art.id)"
                    >
                        <span class="font-mono">{{ art.code }}</span>
                        <span v-if="!art.available && !profileForm.article_ids.includes(art.id)" class="ml-1 opacity-70">
                            ({{ art.owner_model_name }})
                        </span>
                    </button>
                </div>
                <p v-else class="mt-4 text-sm text-muted-foreground">
                    Belum ada master artikel. Tambahkan lewat menu <Link href="/admin/articles" class="text-primary underline">Artikel</Link>.
                </p>
            </Card>
        </div>

        <!-- TAB 3: VISIBILITAS CELL -->
        <div v-else-if="activeTab === 'cells'" class="space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="text-sm text-muted-foreground">
                    Cell yang aktif akan tampil dan dihitung di Dashboard Auditor model ini. Cell nonaktif disembunyikan tanpa menghapus riwayat.
                </p>
                <Button size="sm" :disabled="savingCells" @click="saveCells">
                    <Save class="size-4" />
                    {{ savingCells ? 'Menyimpan...' : 'Simpan Visibilitas Cell' }}
                </Button>
            </div>

            <div class="grid gap-4 md:grid-cols-2">
                <Card v-for="[factory, list] in cellsByFactory" :key="factory" class="p-4">
                    <h3 class="mb-3 text-sm font-semibold text-foreground">{{ factory }}</h3>
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                        <label
                            v-for="c in list"
                            :key="c.id"
                            class="flex cursor-pointer items-center justify-between rounded-md border px-3 py-2 text-xs transition-colors"
                            :class="c.is_active ? 'border-primary/60 bg-primary/10 text-foreground' : 'border-border bg-card text-muted-foreground'"
                        >
                            <span class="font-mono font-medium">{{ c.name }}</span>
                            <Switch v-model="c.is_active" />
                        </label>
                    </div>
                </Card>
            </div>
        </div>

        <!-- TAB 4: GRUP USP -->
        <div v-else-if="activeTab === 'usp'" class="space-y-4">
            <div class="flex items-center justify-between">
                <p class="text-sm text-muted-foreground">
                    Grup USP menentukan tab pada halaman Defect CTQ untuk model ini.
                </p>
                <Link
                    :href="`/admin/usp-groups?model_id=${model.id}`"
                    class="inline-flex h-8 items-center gap-1.5 rounded-md bg-primary px-3 text-xs font-medium text-primary-foreground shadow-sm hover:bg-primary/90"
                >
                    Kelola Grup USP &amp; Pemetaan TQC
                </Link>
            </div>

            <div v-if="uspGroups.length" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <Card v-for="g in uspGroups" :key="g.id" class="p-4">
                    <div class="flex items-center justify-between">
                        <span class="font-semibold text-foreground">{{ g.name }}</span>
                        <Badge :variant="g.is_active ? 'success' : 'secondary'">{{ g.is_active ? 'Aktif' : 'Nonaktif' }}</Badge>
                    </div>
                    <p class="mt-2 text-xs text-muted-foreground">
                        {{ g.tqc_defects_count }} defect TQC dipetakan
                    </p>
                </Card>
            </div>
            <Card v-else class="p-8 text-center text-sm text-muted-foreground">
                Belum ada grup USP untuk model ini.
            </Card>
        </div>

        <!-- Sheet Tambah / Edit Proses -->
        <Sheet v-model:open="processSheetOpen" :title="editingProcess ? `Edit Proses — ${editingProcess.name}` : 'Tambah Proses CTQ'">
            <form id="proc-form" class="space-y-4" @submit.prevent="submitProcess">
                <div class="space-y-1.5">
                    <Label required>Area</Label>
                    <Select
                        v-model="processForm.area_id"
                        :options="options.areas.map((a) => ({ value: String(a.id), label: a.name }))"
                        placeholder="Pilih area"
                        :class="processForm.errors.area_id ? 'border-destructive focus:ring-destructive' : ''"
                        @change="processForm.clearErrors('area_id')"
                    />
                    <p v-if="processForm.errors.area_id" class="text-xs text-destructive">{{ processForm.errors.area_id }}</p>
                </div>
                <div class="space-y-1.5">
                    <Label for-id="p-name" required>Nama Proses</Label>
                    <Input
                        id="p-name"
                        v-model="processForm.name"
                        placeholder="mis. Cementing"
                        :class="processForm.errors.name ? 'border-destructive focus-visible:ring-destructive' : ''"
                        @input="processForm.clearErrors('name')"
                    />
                    <p v-if="processForm.errors.name" class="text-xs text-destructive">{{ processForm.errors.name }}</p>
                </div>
                <div class="space-y-1.5">
                    <Label required>Tipe CTQ</Label>
                    <Select
                        v-model="processForm.ctq_type_id"
                        :options="options.ctqTypes.map((t) => ({ value: String(t.id), label: t.name }))"
                        placeholder="Pilih tipe CTQ"
                        :class="processForm.errors.ctq_type_id ? 'border-destructive focus:ring-destructive' : ''"
                        @change="processForm.clearErrors('ctq_type_id')"
                    />
                    <p v-if="processForm.errors.ctq_type_id" class="text-xs text-destructive">{{ processForm.errors.ctq_type_id }}</p>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div class="space-y-1.5">
                        <Label for-id="p-qty" required>Qty Check (pcs)</Label>
                        <Input id="p-qty" v-model="processForm.qty_check_default" type="number" min="1" max="500" />
                        <p v-if="processForm.errors.qty_check_default" class="text-xs text-destructive">
                            {{ processForm.errors.qty_check_default }}
                        </p>
                    </div>
                    <div class="space-y-1.5">
                        <Label for-id="p-sort">Urutan</Label>
                        <Input id="p-sort" v-model="processForm.sort_order" type="number" min="0" />
                        <p v-if="processForm.errors.sort_order" class="text-xs text-destructive">
                            {{ processForm.errors.sort_order }}
                        </p>
                    </div>
                </div>
                <div v-if="uspGroups.length" class="space-y-1.5">
                    <Label>Grup USP (opsional)</Label>
                    <Select
                        v-model="processForm.usp_group_id"
                        :options="[
                            { value: '', label: 'Tanpa grup USP' },
                            ...uspGroups.map((g) => ({ value: String(g.id), label: g.name })),
                        ]"
                        placeholder="Tanpa grup USP"
                    />
                    <p v-if="processForm.errors.usp_group_id" class="text-xs text-destructive">
                        {{ processForm.errors.usp_group_id }}
                    </p>
                </div>
                <div class="flex items-center justify-between rounded-lg border border-border bg-muted/20 px-3.5 py-2.5">
                    <div>
                        <div class="text-sm font-medium text-foreground">Tandai USP</div>
                        <div class="text-xs text-muted-foreground">Menampilkan badge USP saat roving menginput.</div>
                    </div>
                    <Switch v-model="processForm.is_usp" />
                </div>
                <div class="flex items-center justify-between rounded-lg border border-border bg-muted/20 px-3.5 py-2.5">
                    <div>
                        <div class="text-sm font-medium text-foreground">Proses aktif</div>
                        <div class="text-xs text-muted-foreground">Proses nonaktif tidak muncul di input &amp; dashboard.</div>
                    </div>
                    <Switch v-model="processForm.is_active" />
                </div>
            </form>
            <template #footer>
                <Button variant="outline" :disabled="processForm.processing" @click="processSheetOpen = false">Batal</Button>
                <Button type="submit" form="proc-form" :disabled="processForm.processing">
                    {{ processForm.processing ? 'Menyimpan...' : 'Simpan Proses' }}
                </Button>
            </template>
        </Sheet>

        <!-- Dialog Duplikat Setup -->
        <Dialog v-model:open="dupOpen" title="Duplikat Setup dari Model Lain" description="Menyalin proses & defect yang belum ada ke model ini.">
            <form id="dup-here-form" class="space-y-4" @submit.prevent="submitDuplicate">
                <div class="space-y-1.5">
                    <Label required>Model Sumber</Label>
                    <Select
                        v-model="dupForm.source_model_id"
                        :options="options.otherModels.map((m) => ({ value: String(m.id), label: m.name }))"
                        placeholder="Pilih model sumber..."
                    />
                </div>
            </form>
            <template #footer>
                <Button variant="outline" :disabled="dupForm.processing" @click="dupOpen = false">Batal</Button>
                <Button type="submit" form="dup-here-form" :disabled="dupForm.processing || !dupForm.source_model_id">
                    {{ dupForm.processing ? 'Menyalin...' : 'Salin Setup' }}
                </Button>
            </template>
        </Dialog>

        <ConfirmDialog
            v-model:open="deleteOpen"
            :title="deleteType === 'model' ? 'Hapus model?' : 'Hapus proses?'"
            :description="deleteTarget ? `${deleteTarget.name} akan dihapus bila tidak lagi dipakai riwayat RQC/TQC.` : ''"
            confirm-label="Ya, hapus"
            :processing="deleting"
            @confirm="confirmDelete"
        />
    </AdminLayout>
</template>
