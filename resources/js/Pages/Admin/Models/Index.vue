<script setup>
import { reactive, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ArrowRight, Boxes, Copy, ImageIcon, Layers, Plus, Power, Search, Tag } from 'lucide-vue-next';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/Admin/PageHeader.vue';
import Badge from '@/Components/ui/Badge.vue';
import Button from '@/Components/ui/Button.vue';
import Card from '@/Components/ui/Card.vue';
import Checkbox from '@/Components/ui/Checkbox.vue';
import Dialog from '@/Components/ui/Dialog.vue';
import Input from '@/Components/ui/Input.vue';
import Label from '@/Components/ui/Label.vue';
import Select from '@/Components/ui/Select.vue';
import Switch from '@/Components/ui/Switch.vue';

const props = defineProps({
    models: { type: Array, required: true },
    allModels: { type: Array, required: true },
    counts: { type: Object, required: true },
    filters: { type: Object, required: true },
});

const filterForm = reactive({
    search: props.filters.search ?? '',
    status: props.filters.status ?? '',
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
    if (filterForm.status) q.status = filterForm.status;
    router.get('/admin-v2/models', q, { preserveState: true, preserveScroll: true, replace: true });
}

const createOpen = ref(false);
const createForm = useForm({
    name: '',
    is_active: true,
    photo: null,
});

function submitCreate() {
    createForm.post('/admin-v2/models', {
        forceFormData: true,
        onSuccess: () => {
            createOpen.value = false;
            createForm.reset();
        },
    });
}

// Duplikat setup antar model
const dupOpen = ref(false);
const dupTarget = ref(null);
const dupForm = useForm({ source_model_id: '' });

function openDuplicate(model) {
    dupTarget.value = model;
    dupForm.reset();
    dupForm.clearErrors();
    dupOpen.value = true;
}

function submitDuplicate() {
    if (!dupTarget.value) return;
    dupForm.post(`/admin-v2/models/${dupTarget.value.id}/duplicate`, {
        preserveScroll: true,
        onSuccess: () => {
            dupOpen.value = false;
        },
    });
}

// Bulk aktif / nonaktif model
const selectedIds = ref([]);

function toggleSelect(id) {
    if (selectedIds.value.includes(id)) {
        selectedIds.value = selectedIds.value.filter((item) => item !== id);
    } else {
        selectedIds.value = [...selectedIds.value, id];
    }
}

function bulkSetStatus(isActive) {
    if (!selectedIds.value.length) return;
    router.post(
        '/admin-v2/models/bulk-status',
        { ids: selectedIds.value, is_active: isActive },
        {
            preserveScroll: true,
            onSuccess: () => {
                selectedIds.value = [];
            },
        },
    );
}
</script>

<template>
    <Head title="Model & Setup CTQ — Admin Panel" />

    <AdminLayout title="Model & Setup CTQ">
        <PageHeader
            title="Model & Setup CTQ"
            description="Kelola katalog model sepatu, foto produk, proses & defect CTQ, visibilitas cell, serta artikel."
        >
            <template #actions>
                <Button size="sm" @click="createOpen = true">
                    <Plus class="size-4" />
                    Tambah Model
                </Button>
            </template>
        </PageHeader>

        <!-- Filter Bar -->
        <div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="inline-flex rounded-lg border border-border bg-card p-1 shadow-sm">
                <button
                    v-for="tab in [
                        { key: '', label: 'Semua', count: counts.all },
                        { key: 'active', label: 'Aktif', count: counts.active },
                        { key: 'inactive', label: 'Nonaktif', count: counts.inactive },
                    ]"
                    :key="tab.key"
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-md px-3 py-1 text-xs font-medium transition-colors"
                    :class="
                        filterForm.status === tab.key
                            ? 'bg-primary text-primary-foreground shadow-sm'
                            : 'text-muted-foreground hover:bg-accent hover:text-foreground'
                    "
                    @click="
                        filterForm.status = tab.key;
                        applyFilters();
                    "
                >
                    <span>{{ tab.label }}</span>
                    <span class="rounded bg-black/10 px-1.5 py-0.5 text-[10px] tabular-nums dark:bg-white/15">
                        {{ tab.count }}
                    </span>
                </button>
            </div>

            <div class="relative w-full sm:max-w-xs">
                <Search class="pointer-events-none absolute left-2.5 top-2.5 size-4 text-muted-foreground" />
                <Input v-model="filterForm.search" placeholder="Cari nama model..." class="pl-8" />
            </div>
        </div>

        <!-- Bulk Action Bar -->
        <div
            v-if="selectedIds.length"
            class="mb-4 flex flex-wrap items-center justify-between gap-2 rounded-lg border border-primary/30 bg-primary/10 px-4 py-2.5 text-xs"
        >
            <span class="font-medium text-foreground">{{ selectedIds.length }} model dipilih</span>
            <div class="flex items-center gap-2">
                <Button variant="outline" size="sm" @click="bulkSetStatus(true)">
                    <Power class="size-3.5 text-emerald-500" />
                    Aktifkan
                </Button>
                <Button variant="outline" size="sm" @click="bulkSetStatus(false)">
                    <Power class="size-3.5 text-muted-foreground" />
                    Nonaktifkan
                </Button>
                <Button variant="ghost" size="sm" @click="selectedIds = []">Batal</Button>
            </div>
        </div>

        <!-- Visual Card Grid -->
        <div v-if="models.length" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <Card
                v-for="model in models"
                :key="model.id"
                class="group flex flex-col overflow-hidden transition-colors hover:border-primary/50"
                :class="selectedIds.includes(model.id) && 'border-primary ring-1 ring-primary/40'"
            >
                <div class="relative flex h-36 items-center justify-center overflow-hidden border-b border-border bg-muted/30">
                    <div class="absolute left-3 top-3 z-10">
                        <Checkbox
                            :model-value="selectedIds.includes(model.id)"
                            :aria-label="`Pilih ${model.name}`"
                            @update:model-value="() => toggleSelect(model.id)"
                        />
                    </div>
                    <img
                        v-if="model.photo_url"
                        :src="model.photo_url"
                        :alt="model.name"
                        class="h-full w-full object-contain p-3 transition-transform duration-200 group-hover:scale-[1.03]"
                    />
                    <div v-else class="flex flex-col items-center gap-1 text-muted-foreground/50">
                        <ImageIcon class="size-8" />
                        <span class="text-xs">Belum ada foto</span>
                    </div>

                    <Badge
                        :variant="model.is_active ? 'success' : 'secondary'"
                        class="absolute right-3 top-3"
                    >
                        {{ model.is_active ? 'Aktif' : 'Nonaktif' }}
                    </Badge>
                </div>

                <div class="flex flex-1 flex-col p-4">
                    <h2 class="truncate text-base font-semibold tracking-tight text-foreground">
                        {{ model.name }}
                    </h2>

                    <div class="mt-3 grid grid-cols-3 divide-x divide-border border-y border-border/70 py-2 text-center">
                        <div class="px-2">
                            <div class="text-sm font-bold tabular-nums text-foreground">
                                {{ model.active_processes_count }}
                            </div>
                            <div class="text-[11px] text-muted-foreground">Proses Aktif</div>
                        </div>
                        <div class="px-2">
                            <div class="text-sm font-bold tabular-nums text-foreground">
                                {{ model.articles_count }}
                            </div>
                            <div class="text-[11px] text-muted-foreground">Artikel</div>
                        </div>
                        <div class="px-2">
                            <div class="text-sm font-bold tabular-nums text-foreground">
                                {{ model.usp_groups_count }}
                            </div>
                            <div class="text-[11px] text-muted-foreground">Grup USP</div>
                        </div>
                    </div>

                    <div class="mt-4 flex items-center justify-between gap-2 border-t border-border pt-3">
                        <Button variant="ghost" size="sm" @click="openDuplicate(model)">
                            <Copy class="size-3.5" />
                            Duplikat
                        </Button>

                        <Link
                            :href="`/admin-v2/models/${model.id}`"
                            class="inline-flex h-8 items-center gap-1.5 rounded-md bg-primary px-3 text-xs font-medium text-primary-foreground shadow-sm transition-colors hover:bg-primary/90"
                        >
                            Kelola Setup
                            <ArrowRight class="size-3.5" />
                        </Link>
                    </div>
                </div>
            </Card>
        </div>

        <Card v-else class="flex flex-col items-center justify-center gap-2 p-12 text-center">
            <Boxes class="size-8 text-muted-foreground/50" />
            <p class="text-sm text-muted-foreground">Tidak ada model yang cocok dengan filter.</p>
        </Card>

        <!-- Dialog Tambah Model -->
        <Dialog v-model:open="createOpen" title="Tambah Model Baru" description="Setelah dibuat, Anda akan langsung diarahkan ke workspace Setup CTQ.">
            <form id="create-model-form" class="space-y-4" @submit.prevent="submitCreate">
                <div class="space-y-1.5">
                    <Label for-id="m-name" required>Nama Model</Label>
                    <Input id="m-name" v-model="createForm.name" placeholder="mis. DURAMO SL2 M" />
                    <p v-if="createForm.errors.name" class="text-xs text-destructive">{{ createForm.errors.name }}</p>
                </div>
                <div class="space-y-1.5">
                    <Label for-id="m-photo">Foto Model (opsional)</Label>
                    <input
                        id="m-photo"
                        type="file"
                        accept="image/*"
                        class="block w-full rounded-md border border-input bg-transparent px-3 py-1.5 text-xs text-foreground file:mr-3 file:rounded file:border-0 file:bg-primary file:px-2.5 file:py-1 file:text-xs file:font-medium file:text-primary-foreground"
                        @change="(e) => (createForm.photo = e.target.files?.[0] ?? null)"
                    />
                </div>
                <div class="flex items-center justify-between rounded-lg border border-border bg-muted/20 px-3.5 py-2.5">
                    <div>
                        <div class="text-sm font-medium text-foreground">Status aktif</div>
                        <div class="text-xs text-muted-foreground">Model aktif muncul di input roving &amp; dashboard.</div>
                    </div>
                    <Switch v-model="createForm.is_active" />
                </div>
            </form>
            <template #footer>
                <Button variant="outline" :disabled="createForm.processing" @click="createOpen = false">Batal</Button>
                <Button type="submit" form="create-model-form" :disabled="createForm.processing">
                    {{ createForm.processing ? 'Membuat...' : 'Buat & Lanjut Setup' }}
                </Button>
            </template>
        </Dialog>

        <!-- Dialog Duplikat Setup -->
        <Dialog
            v-model:open="dupOpen"
            :title="dupTarget ? `Duplikat Setup ke ${dupTarget.name}` : 'Duplikat Setup'"
            description="Menyalin proses dan daftar defect dari model lain. Proses yang sudah ada tidak akan ditimpa."
        >
            <form id="dup-model-form" class="space-y-4" @submit.prevent="submitDuplicate">
                <div class="space-y-1.5">
                    <Label required>Salin dari Model Sumber</Label>
                    <Select
                        v-model="dupForm.source_model_id"
                        :options="
                            allModels
                                .filter((m) => m.id !== dupTarget?.id)
                                .map((m) => ({ value: String(m.id), label: m.name }))
                        "
                        placeholder="Pilih model sumber..."
                    />
                </div>
            </form>
            <template #footer>
                <Button variant="outline" :disabled="dupForm.processing" @click="dupOpen = false">Batal</Button>
                <Button type="submit" form="dup-model-form" :disabled="dupForm.processing || !dupForm.source_model_id">
                    {{ dupForm.processing ? 'Menyalin...' : 'Salin Setup' }}
                </Button>
            </template>
        </Dialog>
    </AdminLayout>
</template>
