<script setup>
import { ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { AlertTriangle, CheckCircle2, Download, Eye, FileSpreadsheet, Upload, XCircle } from 'lucide-vue-next';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/Admin/PageHeader.vue';
import Badge from '@/Components/ui/Badge.vue';
import Button from '@/Components/ui/Button.vue';
import Card from '@/Components/ui/Card.vue';

const props = defineProps({
    preview: { type: Object, default: null },
    result: { type: Object, default: null },
    uploadedToken: { type: String, default: null },
    uploadedName: { type: String, default: null },
    unmappedArticles: { type: Array, default: () => [] },
    pendingCalendar: { type: Number, default: 0 },
});

const fileInput = ref(null);
const previewForm = useForm({ file: null });
const importing = ref(false);

function handleFileChange(event) {
    previewForm.file = event.target.files?.[0] ?? null;
}

function runPreview() {
    if (!previewForm.file) return;
    previewForm.post('/admin-v2/tqc-import/preview', {
        forceFormData: true,
        preserveScroll: true,
    });
}

function runImport() {
    importing.value = true;
    const payload = previewForm.file
        ? { file: previewForm.file }
        : { token: props.uploadedToken, file_name: props.uploadedName };

    router.post('/admin-v2/tqc-import/import', payload, {
        forceFormData: Boolean(previewForm.file),
        preserveScroll: true,
        onFinish: () => {
            importing.value = false;
            previewForm.file = null;
            if (fileInput.value) fileInput.value.value = '';
        },
    });
}
</script>

<template>
    <Head title="Unggah TQC — Admin Panel" />

    <AdminLayout title="Unggah TQC">
        <PageHeader
            title="Unggah Data TQC (CSV / XLSX / XLS)"
            description="Mendukung format export ERP Defect Analysis maupun template XLSX. Impor bersifat idempoten dan tidak mengubah kalender secara otomatis."
        >
            <template #actions>
                <Button as="a" href="/admin-v2/tqc-import/template" variant="outline" size="sm">
                    <Download class="size-4" />
                    Unduh Template XLSX
                </Button>
            </template>
        </PageHeader>

        <!-- Reminder banner -->
        <Card v-if="unmappedArticles.length || pendingCalendar > 0" class="mb-5 border-amber-500/40 p-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="space-y-1 text-xs">
                    <div class="flex items-center gap-1.5 font-semibold text-amber-500">
                        <AlertTriangle class="size-4" />
                        <span>Tindak Lanjut Pemetaan &amp; Kalender TQC</span>
                    </div>
                    <p v-if="unmappedArticles.length" class="text-muted-foreground">
                        Artikel belum dipetakan: <span class="font-mono font-medium text-foreground">{{ unmappedArticles.join(', ') }}</span>
                    </p>
                    <p v-if="pendingCalendar > 0" class="text-muted-foreground">
                        <strong class="text-foreground">{{ pendingCalendar }}</strong> kombinasi tanggal/cell/model siap disinkronkan ke kalender produksi.
                    </p>
                </div>
                <div class="flex gap-2">
                    <Link
                        v-if="unmappedArticles.length"
                        href="/admin-v2/articles?mapping=unmapped"
                        class="inline-flex h-8 items-center rounded-md border border-input bg-card px-3 text-xs font-medium text-foreground hover:bg-accent"
                    >
                        Petakan Artikel
                    </Link>
                    <Link
                        href="/admin-v2/tqc-daily-checks"
                        class="inline-flex h-8 items-center rounded-md bg-primary px-3 text-xs font-medium text-primary-foreground hover:bg-primary/90"
                    >
                        Buka Kalender TQC
                    </Link>
                </div>
            </div>
        </Card>

        <!-- Upload Card -->
        <Card class="p-5">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                <div class="flex-1 space-y-2">
                    <div class="flex items-center gap-2 text-sm font-medium text-foreground">
                        <FileSpreadsheet class="size-4 text-primary" />
                        <span>Pilih Berkas TQC</span>
                    </div>
                    <input
                        ref="fileInput"
                        type="file"
                        accept=".xlsx,.xls,.csv"
                        class="block w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm text-foreground file:mr-3 file:rounded-md file:border-0 file:bg-primary file:px-3 file:py-1.5 file:text-xs file:font-medium file:text-primary-foreground"
                        @change="handleFileChange"
                    />
                    <p v-if="previewForm.errors.file" class="text-xs text-destructive">{{ previewForm.errors.file }}</p>
                    <p v-else-if="uploadedName && !previewForm.file" class="text-xs text-muted-foreground">
                        Berkas pratinjau aktif: <span class="font-medium text-foreground">{{ uploadedName }}</span>
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <Button variant="outline" :disabled="!previewForm.file || previewForm.processing" @click="runPreview">
                        <Eye class="size-4" />
                        {{ previewForm.processing ? 'Memproses...' : 'Pratinjau' }}
                    </Button>
                    <Button :disabled="(!previewForm.file && !uploadedToken) || importing" @click="runImport">
                        <Upload class="size-4" />
                        {{ importing ? 'Mengimpor...' : 'Impor Sekarang' }}
                    </Button>
                </div>
            </div>
        </Card>

        <!-- Hasil Impor -->
        <Card v-if="result" class="mt-6 p-5">
            <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <CheckCircle2 class="size-5 text-emerald-500" />
                    <div>
                        <h2 class="text-base font-semibold text-foreground">Hasil Impor — {{ result.file_name }}</h2>
                        <p class="text-xs text-muted-foreground">Kalender produksi TQC tidak diubah otomatis; sinkronkan setelah artikel dipetakan.</p>
                    </div>
                </div>
                <Badge variant="success">Selesai</Badge>
            </div>

            <div class="mt-4 grid gap-3 sm:grid-cols-3 lg:grid-cols-6">
                <div class="rounded-lg border border-border bg-muted/20 p-3">
                    <div class="text-xs text-muted-foreground">Baris Dibaca</div>
                    <div class="mt-1 text-xl font-bold tabular-nums">{{ result.rows_read }}</div>
                </div>
                <div class="rounded-lg border border-border bg-muted/20 p-3">
                    <div class="text-xs text-muted-foreground">Baris Diproses</div>
                    <div class="mt-1 text-xl font-bold tabular-nums text-emerald-500">{{ result.rows_imported }}</div>
                </div>
                <div class="rounded-lg border border-border bg-muted/20 p-3">
                    <div class="text-xs text-muted-foreground">Pemeriksaan Baru</div>
                    <div class="mt-1 text-xl font-bold tabular-nums text-primary">{{ result.rows_created }}</div>
                </div>
                <div class="rounded-lg border border-border bg-muted/20 p-3">
                    <div class="text-xs text-muted-foreground">Qty Defect</div>
                    <div class="mt-1 text-xl font-bold tabular-nums text-amber-500">{{ result.defect_qty }}</div>
                </div>
                <div class="rounded-lg border border-border bg-muted/20 p-3">
                    <div class="text-xs text-muted-foreground">Dilewati</div>
                    <div class="mt-1 text-xl font-bold tabular-nums text-muted-foreground">{{ result.rows_skipped }}</div>
                </div>
                <div class="rounded-lg border border-border bg-muted/20 p-3">
                    <div class="text-xs text-muted-foreground">Gagal</div>
                    <div class="mt-1 text-xl font-bold tabular-nums" :class="result.rows_failed > 0 ? 'text-destructive' : ''">
                        {{ result.rows_failed }}
                    </div>
                </div>
            </div>
        </Card>

        <!-- Pratinjau -->
        <div v-if="preview" class="mt-6 space-y-5">
            <Card class="p-5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="text-base font-semibold text-foreground">Ringkasan Pratinjau TQC</h2>
                        <p class="text-sm text-muted-foreground">
                            <template v-if="preview.dates">
                                Rentang <strong>{{ preview.dates.from }}</strong> s/d <strong>{{ preview.dates.to }}</strong>.
                            </template>
                            Pratinjau tidak menulis apa pun ke database.
                        </p>
                    </div>
                    <Badge :variant="preview.rows_failed > 0 ? 'warning' : 'success'">
                        {{ preview.inspections }} pemeriksaan siap diproses
                    </Badge>
                </div>

                <div class="mt-4 grid gap-3 sm:grid-cols-3 lg:grid-cols-6">
                    <div class="rounded-lg border border-border bg-muted/20 p-3">
                        <div class="text-xs text-muted-foreground">Baris Dibaca</div>
                        <div class="mt-1 text-xl font-bold tabular-nums">{{ preview.rows_read }}</div>
                    </div>
                    <div class="rounded-lg border border-border bg-muted/20 p-3">
                        <div class="text-xs text-muted-foreground">Siap Diimpor</div>
                        <div class="mt-1 text-xl font-bold tabular-nums text-emerald-500">{{ preview.rows_imported }}</div>
                    </div>
                    <div class="rounded-lg border border-border bg-muted/20 p-3">
                        <div class="text-xs text-muted-foreground">Pemeriksaan</div>
                        <div class="mt-1 text-xl font-bold tabular-nums text-primary">{{ preview.inspections }}</div>
                    </div>
                    <div class="rounded-lg border border-border bg-muted/20 p-3">
                        <div class="text-xs text-muted-foreground">Qty Defect</div>
                        <div class="mt-1 text-xl font-bold tabular-nums text-amber-500">{{ preview.defect_qty }}</div>
                    </div>
                    <div class="rounded-lg border border-border bg-muted/20 p-3">
                        <div class="text-xs text-muted-foreground">Dilewati</div>
                        <div class="mt-1 text-xl font-bold tabular-nums text-muted-foreground">{{ preview.rows_skipped }}</div>
                    </div>
                    <div class="rounded-lg border border-border bg-muted/20 p-3">
                        <div class="text-xs text-muted-foreground">Gagal</div>
                        <div class="mt-1 text-xl font-bold tabular-nums" :class="preview.rows_failed > 0 ? 'text-destructive' : ''">
                            {{ preview.rows_failed }}
                        </div>
                    </div>
                </div>
            </Card>

            <!-- Baris Gagal -->
            <Card v-if="preview.failures?.length" class="border-destructive/40 p-5">
                <div class="mb-2 flex items-center gap-2 text-sm font-semibold text-destructive">
                    <XCircle class="size-4" />
                    <span>Baris Gagal ({{ preview.failures.length }})</span>
                </div>
                <ul class="space-y-1 text-xs text-muted-foreground">
                    <li v-for="(f, i) in preview.failures.slice(0, 30)" :key="i">
                        <span class="font-mono text-destructive">Baris {{ f.row }}:</span> {{ f.reason }}
                    </li>
                </ul>
            </Card>
        </div>
    </AdminLayout>
</template>
