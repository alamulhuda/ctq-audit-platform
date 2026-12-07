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
} from 'lucide-vue-next';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/Admin/PageHeader.vue';
import ConfirmDialog from '@/Components/Admin/ConfirmDialog.vue';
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
    development_season: props.document.development_season ?? '',
    audit_reference_id: props.document.audit_reference_id ?? '',
    standard_code: props.document.standard_code ?? '',
    audit_gate: props.document.audit_gate ?? '',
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

// Attachment Upload Sheet
const uploadSheetOpen = ref(false);
const uploadTargetPoint = ref(null);
const fileInputRef = ref(null);
const uploadForm = useForm({
    label: '',
    document_code: '',
    description: '',
    file: null,
});

function openUploadAttachment(point) {
    uploadTargetPoint.value = point;
    uploadForm.reset();
    uploadForm.clearErrors();
    uploadForm.file = null;
    if (fileInputRef.value) fileInputRef.value.value = '';
    uploadSheetOpen.value = true;
}

function onFileChange(event) {
    const file = event.target?.files?.[0] ?? null;
    uploadForm.file = file;
    if (file && !uploadForm.label) {
        uploadForm.label = file.name.replace(/\.[^/.]+$/, '').replace(/[_-]+/g, ' ');
    }
}

function submitAttachment() {
    if (!uploadTargetPoint.value) return;
    uploadForm.post(`/admin/ctq-document-points/${uploadTargetPoint.value.id}/attachments`, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            uploadSheetOpen.value = false;
            uploadForm.reset();
            uploadForm.file = null;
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
        description: `Point "${point.title}" beserta seluruh file evidence di dalamnya akan dihapus permanen.`,
        url: `/admin/ctq-document-points/${point.id}`,
    };
}

function askDeleteAttachment(att) {
    deleteDialog.value = {
        open: true,
        title: 'Hapus Evidence?',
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
            description="Atur metadata audit, Assessment Point, Result, serta unggah gambar & file evidence berlabel."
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
                <Button size="sm" @click="openCreatePoint">
                    <Plus class="size-4" />
                    Tambah Point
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

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">
                    <div class="space-y-1.5">
                        <Label for-id="meta-season">Development Season</Label>
                        <Input id="meta-season" v-model="metaForm.development_season" placeholder="SS27 / FW27" />
                    </div>
                    <div class="space-y-1.5">
                        <Label for-id="meta-ref">Audit Reference ID</Label>
                        <Input id="meta-ref" v-model="metaForm.audit_reference_id" placeholder="PWI-CTQ-2026-0884" />
                    </div>
                    <div class="space-y-1.5">
                        <Label for-id="meta-std">Standard</Label>
                        <Input id="meta-std" v-model="metaForm.standard_code" placeholder="PW/QPP-13/F-01 Rev.A" />
                    </div>
                    <div class="space-y-1.5">
                        <Label for-id="meta-gate">Audit Gate</Label>
                        <Input id="meta-gate" v-model="metaForm.audit_gate" placeholder="CS3 Pre-Production" />
                    </div>
                    <div class="space-y-1.5">
                        <Label for-id="meta-status">Status Keseluruhan</Label>
                        <Select id="meta-status" v-model="metaForm.overall_status" :options="statusOptions" />
                    </div>
                </div>
            </form>
        </Card>

        <!-- Assessment Points List -->
        <div class="space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="text-base font-semibold text-foreground">
                    Daftar Assessment Point ({{ document.points.length }})
                </h2>
                <Button size="sm" variant="outline" @click="openCreatePoint">
                    <Plus class="size-4" />
                    Tambah Assessment Point
                </Button>
            </div>

            <Card v-if="document.points.length === 0" class="p-10 text-center">
                <p class="text-sm font-medium text-foreground">Belum ada Assessment Point untuk model ini.</p>
                <p class="mt-1 text-xs text-muted-foreground">
                    Klik tombol "Tambah Point" untuk menambahkan Point 1, Result, dan mengunggah evidence.
                </p>
                <div class="mt-4">
                    <Button size="sm" @click="openCreatePoint">
                        <Plus class="size-4" />
                        Tambah Point Pertama
                    </Button>
                </div>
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
                            Upload Evidence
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

                <!-- Attachments List -->
                <div class="p-5">
                    <div v-if="point.attachments.length === 0" class="rounded-lg border border-dashed border-border p-6 text-center text-xs text-muted-foreground">
                        Belum ada gambar atau file evidence pada Point ini. Klik <strong>Upload Evidence</strong> untuk menambahkan.
                    </div>

                    <div v-else class="grid grid-cols-1 gap-3 md:grid-cols-2 lg:grid-cols-3">
                        <div
                            v-for="att in point.attachments"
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

                                <div class="p-3.5">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="flex items-center gap-1.5 text-[11px] font-medium text-muted-foreground">
                                            <ImageIcon v-if="att.is_image" class="size-3.5 text-sky-600" />
                                            <FileText v-else class="size-3.5 text-emerald-600" />
                                            <span v-if="att.document_code" class="font-mono text-foreground">
                                                {{ att.document_code }}
                                            </span>
                                            <span v-else>{{ att.is_image ? 'Gambar Bukti' : 'Dokumen Lampiran' }}</span>
                                        </div>
                                        <Badge v-if="!att.is_image" variant="secondary" class="text-[10px]">
                                            {{ att.extension }} &middot; {{ att.human_size }}
                                        </Badge>
                                    </div>

                                    <div class="mt-1.5 text-sm font-semibold text-foreground">{{ att.label }}</div>
                                    <p v-if="att.description" class="mt-0.5 text-xs text-muted-foreground">
                                        {{ att.description }}
                                    </p>
                                    <div class="mt-1.5 truncate font-mono text-[11px] text-muted-foreground">
                                        {{ att.original_name }}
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
                                        title="Hapus Evidence"
                                        @click="askDeleteAttachment(att)"
                                    >
                                        <Trash2 class="size-3.5" />
                                    </Button>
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

        <!-- Sheet Upload Evidence -->
        <Sheet
            v-model:open="uploadSheetOpen"
            :title="uploadTargetPoint ? `Upload Evidence — Point ${uploadTargetPoint.point_number}` : 'Upload Evidence'"
            description="Unggah gambar bukti (JPG/PNG/WebP) atau file dokumen (PDF/XLSX/DOCX/PPTX, maks. 20 MB)."
        >
            <form id="upload-evidence-form" class="space-y-4" @submit.prevent="submitAttachment">
                <div class="space-y-1.5">
                    <Label for-id="ev-file" required>Pilih File</Label>
                    <input
                        id="ev-file"
                        ref="fileInputRef"
                        type="file"
                        accept=".jpg,.jpeg,.png,.webp,.gif,.pdf,.xlsx,.xls,.csv,.doc,.docx,.ppt,.pptx"
                        class="block w-full rounded-md border border-input bg-background px-3 py-2 text-sm file:mr-3 file:rounded file:border-0 file:bg-primary/10 file:px-2.5 file:py-1 file:text-xs file:font-medium file:text-primary"
                        @change="onFileChange"
                    />
                    <p v-if="uploadForm.errors.file" class="text-xs text-destructive">{{ uploadForm.errors.file }}</p>
                </div>

                <div class="space-y-1.5">
                    <Label for-id="ev-label" required>Label Dokumen / Evidence</Label>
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
            </form>

            <template #footer>
                <Button variant="outline" :disabled="uploadForm.processing" @click="uploadSheetOpen = false">
                    Batal
                </Button>
                <Button type="submit" form="upload-evidence-form" :disabled="uploadForm.processing || !uploadForm.file">
                    {{ uploadForm.processing ? 'Mengunggah...' : 'Unggah Evidence' }}
                </Button>
            </template>
        </Sheet>

        <!-- Sheet Edit Label Evidence -->
        <Sheet
            v-model:open="editAttSheetOpen"
            title="Edit Label Evidence"
            description="Perbarui label, nomor dokumen, atau deskripsi evidence."
        >
            <form id="edit-att-form" class="space-y-4" @submit.prevent="submitEditAttachment">
                <div class="space-y-1.5">
                    <Label for-id="edit-ev-label" required>Label Dokumen / Evidence</Label>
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
