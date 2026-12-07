<script setup>
import { ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Download,
    ExternalLink,
    FileText,
    Image as ImageIcon,
    Pencil,
    Plus,
    RefreshCw,
    Save,
    Trash2,
    Upload,
    X,
} from 'lucide-vue-next';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/Admin/PageHeader.vue';
import ConfirmDialog from '@/Components/Admin/ConfirmDialog.vue';
import ArticleTagInput from '@/Components/Admin/ArticleTagInput.vue';
import Badge from '@/Components/ui/Badge.vue';
import Button from '@/Components/ui/Button.vue';
import Card from '@/Components/ui/Card.vue';
import Input from '@/Components/ui/Input.vue';
import Label from '@/Components/ui/Label.vue';
import Select from '@/Components/ui/Select.vue';
import Sheet from '@/Components/ui/Sheet.vue';
import Textarea from '@/Components/ui/Textarea.vue';

const props = defineProps({
    document: { type: Object, required: true },
});

const statusOptions = [
    { value: 'DRAFT', label: 'DRAFT' },
    { value: 'PASSED', label: 'PASSED' },
    { value: 'FAILED', label: 'FAILED' },
];

const resultOptions = [
    { value: 'YES', label: 'YES (Compliant)' },
    { value: 'NO', label: 'NO (Non-Compliant)' },
    { value: 'N/A', label: 'N/A' },
];

// Metadata Form
const metaForm = useForm({
    articles: [...(props.document.articles ?? [])],
    development_season: props.document.development_season ?? '',
    audit_reference_id: props.document.audit_reference_id ?? '',
    overall_status: props.document.overall_status ?? 'DRAFT',
});

function saveMeta() {
    metaForm.put(`/admin/ctq-documents/${props.document.id}`, {
        preserveScroll: true,
    });
}

function regenerateToken() {
    router.post(`/admin/ctq-documents/${props.document.id}/regenerate-token`, {}, {
        preserveScroll: true,
    });
}

// Point Sheet (Tambah / Edit)
const pointSheetOpen = ref(false);
const editingPoint = ref(null);
const pointForm = useForm({
    point_number: props.document.next_point_number ?? 1,
    title: '',
    criteria: '',
    result: 'YES',
});

function openCreatePoint() {
    editingPoint.value = null;
    pointForm.reset();
    pointForm.clearErrors();
    pointForm.point_number = props.document.next_point_number ?? 1;
    pointForm.result = 'YES';
    pointSheetOpen.value = true;
}

function openEditPoint(point) {
    editingPoint.value = point;
    pointForm.clearErrors();
    pointForm.point_number = point.point_number;
    pointForm.title = point.title;
    pointForm.criteria = point.criteria ?? '';
    pointForm.result = point.result;
    pointSheetOpen.value = true;
}

function submitPoint() {
    if (editingPoint.value) {
        pointForm.put(`/admin/ctq-document-points/${editingPoint.value.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                pointSheetOpen.value = false;
            },
        });
    } else {
        pointForm.post(`/admin/ctq-documents/${props.document.id}/points`, {
            preserveScroll: true,
            onSuccess: () => {
                pointSheetOpen.value = false;
            },
        });
    }
}

// Attachment Upload Sheet (supports multiple files under 1 label)
const uploadSheetOpen = ref(false);
const uploadTargetPoint = ref(null);
const uploadPresetGroup = ref(null);
const fileInputRef = ref(null);
const uploadForm = useForm({
    label: '',
    document_code: '',
    description: '',
    files: [],
});

function openUploadAttachment(point, preset = null) {
    uploadTargetPoint.value = point;
    uploadPresetGroup.value = preset;
    uploadForm.reset();
    uploadForm.clearErrors();
    uploadForm.label = preset?.label ?? '';
    uploadForm.document_code = preset?.document_code ?? '';
    uploadForm.description = preset?.description ?? '';
    uploadForm.files = [];
    if (fileInputRef.value) fileInputRef.value.value = '';
    uploadSheetOpen.value = true;
}

function onFileChange(event) {
    const picked = Array.from(event.target?.files ?? []);
    if (picked.length === 0) return;
    uploadForm.files = [...uploadForm.files, ...picked];
    if (!uploadPresetGroup.value && !uploadForm.label && picked[0]) {
        uploadForm.label = picked[0].name.replace(/\.[^/.]+$/, '').replace(/[_-]+/g, ' ');
    }
    if (fileInputRef.value) fileInputRef.value.value = '';
}

function removePickedFile(index) {
    uploadForm.files = uploadForm.files.filter((_, i) => i !== index);
}

function submitAttachment() {
    if (!uploadTargetPoint.value) return;
    uploadForm.post(`/admin/ctq-document-points/${uploadTargetPoint.value.id}/attachments`, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            uploadSheetOpen.value = false;
            uploadForm.reset();
            uploadForm.files = [];
        },
    });
}

function groupAttachmentsByLabel(attachments) {
    const map = new Map();
    for (const att of attachments) {
        const key = (att.label || '').trim().toLowerCase();
        if (!map.has(key)) {
            map.set(key, {
                key,
                label: att.label,
                document_code: att.document_code || '',
                description: att.description || '',
                items: [],
            });
        }
        const group = map.get(key);
        if (!group.document_code && att.document_code) group.document_code = att.document_code;
        if (!group.description && att.description) group.description = att.description;
        group.items.push(att);
    }
    return Array.from(map.values());
}

function formatBytes(bytes) {
    if (!bytes) return '0 B';
    if (bytes >= 1048576) return `${(bytes / 1048576).toFixed(2)} MB`;
    if (bytes >= 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${bytes} B`;
}

// Edit Label Group Sheet (renames all files under a label at once)
const editGroupSheetOpen = ref(false);
const editGroupTargetPoint = ref(null);
const editGroupForm = useForm({
    old_label: '',
    label: '',
    document_code: '',
    description: '',
});

function openEditLabelGroup(point, group) {
    editGroupTargetPoint.value = point;
    editGroupForm.clearErrors();
    editGroupForm.old_label = group.label;
    editGroupForm.label = group.label;
    editGroupForm.document_code = group.document_code ?? '';
    editGroupForm.description = group.description ?? '';
    editGroupSheetOpen.value = true;
}

function submitEditLabelGroup() {
    if (!editGroupTargetPoint.value) return;
    editGroupForm.put(`/admin/ctq-document-points/${editGroupTargetPoint.value.id}/labels`, {
        preserveScroll: true,
        onSuccess: () => {
            editGroupSheetOpen.value = false;
        },
    });
}

// Edit Attachment Label Sheet
const editAttSheetOpen = ref(false);
const editingAttachment = ref(null);
const editAttForm = useForm({
    label: '',
    document_code: '',
    description: '',
});

function openEditAttachment(att) {
    editingAttachment.value = att;
    editAttForm.clearErrors();
    editAttForm.label = att.label;
    editAttForm.document_code = att.document_code ?? '';
    editAttForm.description = att.description ?? '';
    editAttSheetOpen.value = true;
}

function submitEditAttachment() {
    if (!editingAttachment.value) return;
    editAttForm.put(`/admin/ctq-document-attachments/${editingAttachment.value.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            editAttSheetOpen.value = false;
        },
    });
}

// Delete confirm (Point or Attachment)
const deleteDialog = ref({
    open: false,
    title: '',
    description: '',
    url: '',
});
const deleting = ref(false);

function askDeletePoint(point) {
    deleteDialog.value = {
        open: true,
        title: `Hapus Point ${point.point_number}?`,
        description: `Point "${point.title}" beserta seluruh dokumen di dalamnya akan dihapus permanen.`,
        url: `/admin/ctq-document-points/${point.id}`,
    };
}

function askDeleteAttachment(att) {
    deleteDialog.value = {
        open: true,
        title: 'Hapus Dokumen?',
        description: `File "${att.label}" (${att.original_name}) akan dihapus permanen dari penyimpanan.`,
        url: `/admin/ctq-document-attachments/${att.id}`,
    };
}

function confirmDelete() {
    if (!deleteDialog.value.url) return;
    deleting.value = true;
    router.delete(deleteDialog.value.url, {
        preserveScroll: true,
        onFinish: () => {
            deleting.value = false;
            deleteDialog.value.open = false;
        },
    });
}

function resultBadgeClass(result) {
    if (result === 'YES') return 'bg-emerald-600 text-white hover:bg-emerald-600';
    if (result === 'NO') return 'bg-rose-600 text-white hover:bg-rose-600';
    return 'bg-slate-500 text-white hover:bg-slate-500';
}
</script>

<template>
    <Head :title="`Kelola CTQ Document — ${document.model_name}`" />

    <AdminLayout :title="`CTQ Document — ${document.model_name}`">
        <PageHeader
            :title="document.model_name"
            description="Atur metadata audit, Assessment Point, Result, serta unggah gambar & file dokumen berlabel."
        >
            <template #actions>
                <Button :as="Link" href="/admin/ctq-documents" variant="outline" size="sm">
                    <ArrowLeft class="size-4" />
                    Kembali
                </Button>
                <Button as="a" :href="document.portal_url" target="_blank" rel="noopener" variant="outline" size="sm">
                    <ExternalLink class="size-4" />
                    Lihat Tampilan Portal
                </Button>
            </template>
        </PageHeader>

        <!-- Metadata Header Card -->
        <Card class="mb-6 p-5">
            <form class="space-y-4" @submit.prevent="saveMeta">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-border pb-3">
                    <div>
                        <h2 class="text-sm font-semibold text-foreground">Informasi Header &amp; Footer Dokumen</h2>
                        <p class="text-xs text-muted-foreground">Ditampilkan pada banner atas dan footer portal CTQ Document.</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <Button type="button" variant="outline" size="sm" @click="regenerateToken">
                            <RefreshCw class="size-3.5" />
                            Reset Token QR Global
                        </Button>
                        <Button type="submit" size="sm" :disabled="metaForm.processing">
                            <Save class="size-3.5" />
                            {{ metaForm.processing ? 'Menyimpan...' : 'Simpan Info' }}
                        </Button>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div class="space-y-1.5">
                        <Label for-id="meta-season">Development Season</Label>
                        <Input id="meta-season" v-model="metaForm.development_season" placeholder="SS27 / FW27" />
                    </div>
                    <div class="space-y-1.5">
                        <Label for-id="meta-ref">Audit Reference ID</Label>
                        <Input id="meta-ref" v-model="metaForm.audit_reference_id" placeholder="PWI-CTQ-2026-0884" />
                    </div>
                    <div class="space-y-1.5">
                        <Label for-id="meta-status">Status Keseluruhan</Label>
                        <Select id="meta-status" v-model="metaForm.overall_status" :options="statusOptions" />
                    </div>
                </div>

                <div class="space-y-1.5">
                    <Label for-id="meta-articles">Article (Tag)</Label>
                    <ArticleTagInput
                        id="meta-articles"
                        v-model="metaForm.articles"
                        placeholder="Ketik kode artikel lalu tekan Enter (mis. IH8912, IH8913)"
                    />
                    <p class="text-[11px] text-muted-foreground">
                        Ketik kode artikel lalu tekan Enter atau koma (,) untuk menambah tag. Klik ikon × pada tag untuk menghapus.
                    </p>
                </div>
            </form>
        </Card>

        <!-- Assessment Points List -->
        <div class="space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="text-base font-semibold text-foreground">
                    Daftar Assessment Point ({{ document.points.length }})
                </h2>
                <Button size="sm" @click="openCreatePoint">
                    <Plus class="size-4" />
                    Tambah Assessment Point
                </Button>
            </div>

            <Card v-if="document.points.length === 0" class="p-10 text-center">
                <p class="text-sm font-medium text-foreground">Belum ada Assessment Point untuk model ini.</p>
                <p class="mt-1 text-xs text-muted-foreground">
                    Klik tombol "Tambah Assessment Point" untuk menambahkan Point 1, Result, dan mengunggah dokumen.
                </p>
            </Card>

            <Card v-for="point in document.points" :key="point.id" class="overflow-hidden">
                <!-- Point Header -->
                <div class="flex flex-wrap items-start justify-between gap-3 border-b border-border bg-muted/30 px-5 py-4">
                    <div class="flex min-w-0 flex-1 items-start gap-3">
                        <div class="flex size-10 shrink-0 flex-col items-center justify-center rounded-lg bg-[#164b77] text-white shadow-sm">
                            <span class="text-[9px] font-medium uppercase leading-none opacity-80">NO</span>
                            <span class="text-sm font-bold leading-tight tabular-nums">
                                {{ String(point.point_number).padStart(2, '0') }}
                            </span>
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 class="text-sm font-semibold text-foreground">{{ point.title }}</h3>
                                <Badge :class="resultBadgeClass(point.result)">
                                    RESULT: {{ point.result }}
                                </Badge>
                            </div>
                            <p v-if="point.criteria" class="mt-1 whitespace-pre-line text-xs text-muted-foreground">
                                {{ point.criteria }}
                            </p>
                        </div>
                    </div>

                    <div class="flex shrink-0 items-center gap-1.5">
                        <Button size="sm" variant="outline" @click="openUploadAttachment(point)">
                            <Upload class="size-3.5" />
                            Upload Document
                        </Button>
                        <Button size="icon" variant="ghost" title="Edit Point" @click="openEditPoint(point)">
                            <Pencil class="size-4" />
                        </Button>
                        <Button
                            size="icon"
                            variant="ghost"
                            class="text-destructive hover:text-destructive"
                            title="Hapus Point"
                            @click="askDeletePoint(point)"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </div>
                </div>

                <!-- Attachments List (grouped by Label) -->
                <div class="p-5">
                    <div v-if="point.attachments.length === 0" class="rounded-lg border border-dashed border-border p-6 text-center text-xs text-muted-foreground">
                        Belum ada dokumen pada Point ini. Klik <strong>Upload Document</strong> untuk menambahkan.
                    </div>

                    <div v-else class="space-y-4">
                        <div
                            v-for="group in groupAttachmentsByLabel(point.attachments)"
                            :key="group.key"
                            class="overflow-hidden rounded-xl border border-border bg-muted/15"
                        >
                            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-border bg-muted/35 px-4 py-2.5">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="text-sm font-semibold text-foreground">{{ group.label }}</span>
                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            class="size-6 text-muted-foreground hover:text-foreground"
                                            title="Edit Label Dokumen"
                                            @click="openEditLabelGroup(point, group)"
                                        >
                                            <Pencil class="size-3.5" />
                                        </Button>
                                        <Badge variant="secondary" class="text-[10px] tabular-nums">
                                            {{ group.items.length }} File
                                        </Badge>
                                        <span v-if="group.document_code" class="rounded bg-background px-1.5 py-0.5 font-mono text-[10px] text-muted-foreground ring-1 ring-border">
                                            {{ group.document_code }}
                                        </span>
                                    </div>
                                    <p v-if="group.description" class="mt-0.5 text-xs text-muted-foreground">
                                        {{ group.description }}
                                    </p>
                                </div>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    @click="openUploadAttachment(point, group)"
                                >
                                    <Plus class="size-3.5" />
                                    Tambah File
                                </Button>
                            </div>

                            <div class="grid grid-cols-1 gap-3 p-3.5 md:grid-cols-2 lg:grid-cols-3">
                                <div
                                    v-for="att in group.items"
                                    :key="att.id"
                                    class="flex flex-col justify-between overflow-hidden rounded-lg border border-border bg-card"
                                >
                                    <div>
                                        <div
                                            v-if="att.is_image && att.preview_url"
                                            class="relative aspect-[16/9] overflow-hidden border-b border-border bg-muted/40"
                                        >
                                            <img
                                                :src="att.preview_url"
                                                :alt="att.label"
                                                class="h-full w-full object-cover"
                                            />
                                            <span class="absolute right-2 top-2 rounded bg-black/65 px-1.5 py-0.5 text-[10px] font-semibold text-white">
                                                {{ att.extension }} &middot; {{ att.human_size }}
                                            </span>
                                        </div>

                                        <div class="p-3">
                                            <div class="flex items-center justify-between gap-2">
                                                <div class="flex min-w-0 items-center gap-1.5 text-xs font-medium text-foreground">
                                                    <ImageIcon v-if="att.is_image" class="size-3.5 shrink-0 text-sky-600" />
                                                    <FileText v-else class="size-3.5 shrink-0 text-emerald-600" />
                                                    <span class="truncate font-mono text-[11px]">{{ att.original_name }}</span>
                                                </div>
                                                <Badge v-if="!att.is_image" variant="secondary" class="shrink-0 text-[10px]">
                                                    {{ att.extension }} &middot; {{ att.human_size }}
                                                </Badge>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="flex items-center justify-between gap-1 border-t border-border bg-muted/20 px-3 py-2">
                                        <a
                                            :href="att.download_url"
                                            target="_blank"
                                            rel="noopener"
                                            class="inline-flex items-center gap-1 text-xs font-medium text-primary hover:underline"
                                        >
                                            <Download class="size-3.5" />
                                            Unduh
                                        </a>
                                        <div class="flex items-center gap-1">
                                            <Button
                                                size="icon"
                                                variant="ghost"
                                                class="size-7"
                                                title="Edit Label"
                                                @click="openEditAttachment(att)"
                                            >
                                                <Pencil class="size-3.5" />
                                            </Button>
                                            <Button
                                                size="icon"
                                                variant="ghost"
                                                class="size-7 text-destructive hover:text-destructive"
                                                title="Hapus Dokumen"
                                                @click="askDeleteAttachment(att)"
                                            >
                                                <Trash2 class="size-3.5" />
                                            </Button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </Card>
        </div>

        <!-- Sheet Tambah / Edit Point -->
        <Sheet
            v-model:open="pointSheetOpen"
            :title="editingPoint ? `Edit Assessment Point ${editingPoint.point_number}` : 'Tambah Assessment Point'"
            description="Isi nomor point, judul, kriteria pertanyaan, dan hasil penilaian (YES / NO / N/A)."
        >
            <form id="point-sheet-form" class="space-y-4" @submit.prevent="submitPoint">
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div class="space-y-1.5">
                        <Label for-id="point-num" required>Nomor Point</Label>
                        <Input id="point-num" v-model="pointForm.point_number" type="number" min="1" />
                        <p v-if="pointForm.errors.point_number" class="text-xs text-destructive">
                            {{ pointForm.errors.point_number }}
                        </p>
                    </div>
                    <div class="space-y-1.5">
                        <Label for-id="point-result" required>Result</Label>
                        <Select id="point-result" v-model="pointForm.result" :options="resultOptions" />
                        <p v-if="pointForm.errors.result" class="text-xs text-destructive">
                            {{ pointForm.errors.result }}
                        </p>
                    </div>
                </div>

                <div class="space-y-1.5">
                    <Label for-id="point-title" required>Judul Assessment Point</Label>
                    <Input
                        id="point-title"
                        v-model="pointForm.title"
                        placeholder="mis. CTQ Process Adherence (from Early Creation) incl. SCPR model flagging"
                    />
                    <p v-if="pointForm.errors.title" class="text-xs text-destructive">
                        {{ pointForm.errors.title }}
                    </p>
                </div>

                <div class="space-y-1.5">
                    <Label for-id="point-criteria">Deskripsi / Kriteria Pertanyaan</Label>
                    <Textarea
                        id="point-criteria"
                        v-model="pointForm.criteria"
                        rows="5"
                        placeholder="Tuliskan pertanyaan atau kriteria audit untuk point ini..."
                    />
                    <p v-if="pointForm.errors.criteria" class="text-xs text-destructive">
                        {{ pointForm.errors.criteria }}
                    </p>
                </div>
            </form>

            <template #footer>
                <Button variant="outline" :disabled="pointForm.processing" @click="pointSheetOpen = false">
                    Batal
                </Button>
                <Button type="submit" form="point-sheet-form" :disabled="pointForm.processing">
                    {{ pointForm.processing ? 'Menyimpan...' : editingPoint ? 'Simpan Point' : 'Tambah Point' }}
                </Button>
            </template>
        </Sheet>

        <!-- Sheet Upload Document -->
        <Sheet
            v-model:open="uploadSheetOpen"
            :title="
                uploadPresetGroup
                    ? `Tambah File — ${uploadPresetGroup.label}`
                    : uploadTargetPoint
                      ? `Upload Document — Point ${uploadTargetPoint.point_number}`
                      : 'Upload Document'
            "
            :description="
                uploadPresetGroup
                    ? 'Pilih satu atau beberapa file tambahan untuk dimasukkan ke label dokumen ini.'
                    : 'Unggah gambar (JPG/PNG/WebP) atau file dokumen (PDF/XLSX/DOCX/PPTX, maks. 20 MB).'
            "
        >
            <form id="upload-document-form" class="space-y-4" @submit.prevent="submitAttachment">
                <div
                    v-if="uploadPresetGroup"
                    class="rounded-lg border border-border bg-muted/30 px-3.5 py-2.5 text-xs"
                >
                    <div class="text-[11px] text-muted-foreground">Target Label Dokumen</div>
                    <div class="mt-0.5 font-semibold text-foreground">{{ uploadPresetGroup.label }}</div>
                </div>
                <div class="space-y-1.5">
                    <Label for-id="ev-file" required>Pilih File (bisa lebih dari satu)</Label>
                    <input
                        id="ev-file"
                        ref="fileInputRef"
                        type="file"
                        multiple
                        accept=".jpg,.jpeg,.png,.webp,.gif,.pdf,.xlsx,.xls,.csv,.doc,.docx,.ppt,.pptx"
                        class="sr-only"
                        @change="onFileChange"
                    />
                    <div
                        class="flex items-center justify-between gap-3 rounded-lg border border-dashed border-input bg-muted/20 px-3 py-2.5"
                    >
                        <div class="min-w-0 flex-1 text-xs text-muted-foreground">
                            <span v-if="uploadForm.files.length === 0">Belum ada file dipilih</span>
                            <span v-else class="font-medium text-foreground">
                                {{ uploadForm.files.length }} file dipilih
                            </span>
                        </div>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            @click="fileInputRef?.click()"
                        >
                            <Upload class="size-3.5" />
                            {{ uploadForm.files.length > 0 ? 'Tambah File Lagi' : 'Pilih File' }}
                        </Button>
                    </div>
                    <p class="text-[11px] text-muted-foreground">
                        Anda bisa memilih beberapa file sekaligus (mis. 2 file Excel atau gambar + PDF) dalam satu label yang sama.
                    </p>
                    <div v-if="uploadForm.files.length > 0" class="space-y-1.5 pt-1">
                        <div
                            v-for="(f, idx) in uploadForm.files"
                            :key="`${f.name}-${idx}`"
                            class="flex items-center justify-between gap-2 rounded-md border border-border bg-muted/30 px-2.5 py-1.5 text-xs"
                        >
                            <div class="min-w-0 flex-1">
                                <div class="truncate font-medium text-foreground">{{ f.name }}</div>
                                <div class="text-[10px] text-muted-foreground">{{ formatBytes(f.size) }}</div>
                            </div>
                            <button
                                type="button"
                                class="rounded p-1 text-muted-foreground hover:bg-muted hover:text-foreground"
                                @click="removePickedFile(idx)"
                            >
                                <X class="size-3.5" />
                            </button>
                        </div>
                    </div>
                    <p v-if="uploadForm.errors.files || uploadForm.errors.file || uploadForm.errors['files.0']" class="text-xs text-destructive">
                        {{ uploadForm.errors.files || uploadForm.errors.file || uploadForm.errors['files.0'] }}
                    </p>
                </div>

                <template v-if="!uploadPresetGroup">
                    <div class="space-y-1.5">
                        <Label for-id="ev-label" required>Label Dokumen</Label>
                        <Input
                            id="ev-label"
                            v-model="uploadForm.label"
                            placeholder="mis. Historical & Tracking Plan SCPR"
                        />
                        <p v-if="uploadForm.errors.label" class="text-xs text-destructive">{{ uploadForm.errors.label }}</p>
                    </div>

                    <div class="space-y-1.5">
                        <Label for-id="ev-code">No. Dokumen (Opsional)</Label>
                        <Input
                            id="ev-code"
                            v-model="uploadForm.document_code"
                            placeholder="mis. SOP-QPP-13-F01-A"
                        />
                    </div>

                    <div class="space-y-1.5">
                        <Label for-id="ev-desc">Catatan Singkat (Opsional)</Label>
                        <Textarea
                            id="ev-desc"
                            v-model="uploadForm.description"
                            rows="3"
                            placeholder="Keterangan singkat tentang isi file atau bukti ini..."
                        />
                    </div>
                </template>
            </form>

            <template #footer>
                <Button variant="outline" :disabled="uploadForm.processing" @click="uploadSheetOpen = false">
                    Batal
                </Button>
                <Button type="submit" form="upload-document-form" :disabled="uploadForm.processing || uploadForm.files.length === 0">
                    {{
                        uploadForm.processing
                            ? 'Mengunggah...'
                            : uploadForm.files.length > 1
                              ? `Unggah ${uploadForm.files.length} Dokumen`
                              : 'Unggah Dokumen'
                    }}
                </Button>
            </template>
        </Sheet>

        <!-- Sheet Edit Label Group -->
        <Sheet
            v-model:open="editGroupSheetOpen"
            title="Edit Label Dokumen"
            description="Perubahan ini akan memperbarui label, nomor dokumen, dan catatan untuk seluruh file dalam grup label ini."
        >
            <form id="edit-group-form" class="space-y-4" @submit.prevent="submitEditLabelGroup">
                <div class="space-y-1.5">
                    <Label for-id="edit-group-label" required>Label Dokumen</Label>
                    <Input id="edit-group-label" v-model="editGroupForm.label" />
                    <p v-if="editGroupForm.errors.label" class="text-xs text-destructive">
                        {{ editGroupForm.errors.label }}
                    </p>
                </div>

                <div class="space-y-1.5">
                    <Label for-id="edit-group-code">No. Dokumen (Opsional)</Label>
                    <Input id="edit-group-code" v-model="editGroupForm.document_code" />
                </div>

                <div class="space-y-1.5">
                    <Label for-id="edit-group-desc">Catatan Singkat (Opsional)</Label>
                    <Textarea id="edit-group-desc" v-model="editGroupForm.description" rows="3" />
                </div>
            </form>

            <template #footer>
                <Button variant="outline" :disabled="editGroupForm.processing" @click="editGroupSheetOpen = false">
                    Batal
                </Button>
                <Button type="submit" form="edit-group-form" :disabled="editGroupForm.processing">
                    {{ editGroupForm.processing ? 'Menyimpan...' : 'Simpan Perubahan' }}
                </Button>
            </template>
        </Sheet>

        <!-- Sheet Edit Label Dokumen -->
        <Sheet
            v-model:open="editAttSheetOpen"
            title="Edit Label Dokumen"
            description="Perbarui label, nomor dokumen, atau deskripsi dokumen."
        >
            <form id="edit-att-form" class="space-y-4" @submit.prevent="submitEditAttachment">
                <div class="space-y-1.5">
                    <Label for-id="edit-ev-label" required>Label Dokumen</Label>
                    <Input id="edit-ev-label" v-model="editAttForm.label" />
                    <p v-if="editAttForm.errors.label" class="text-xs text-destructive">{{ editAttForm.errors.label }}</p>
                </div>

                <div class="space-y-1.5">
                    <Label for-id="edit-ev-code">No. Dokumen (Opsional)</Label>
                    <Input id="edit-ev-code" v-model="editAttForm.document_code" />
                </div>

                <div class="space-y-1.5">
                    <Label for-id="edit-ev-desc">Catatan Singkat (Opsional)</Label>
                    <Textarea id="edit-ev-desc" v-model="editAttForm.description" rows="3" />
                </div>
            </form>

            <template #footer>
                <Button variant="outline" :disabled="editAttForm.processing" @click="editAttSheetOpen = false">
                    Batal
                </Button>
                <Button type="submit" form="edit-att-form" :disabled="editAttForm.processing">
                    {{ editAttForm.processing ? 'Menyimpan...' : 'Simpan Perubahan' }}
                </Button>
            </template>
        </Sheet>

        <ConfirmDialog
            v-model:open="deleteDialog.open"
            :title="deleteDialog.title"
            :description="deleteDialog.description"
            confirm-label="Ya, hapus"
            :processing="deleting"
            @confirm="confirmDelete"
        />
    </AdminLayout>
</template>
