<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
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
    models: { type: Array, default: () => [] },
});

const fileInput = ref(null);
const previewForm = useForm({ file: null });
const importing = ref(false);
const selectedTemplateModelId = ref('');

const templateHref = computed(() =>
    selectedTemplateModelId.value
        ? `/admin/rqc-import/template?model_id=${selectedTemplateModelId.value}`
        : '/admin/rqc-import/template'
);

function handleFileChange(event) {
    previewForm.file = event.target.files?.[0] ?? null;
}

function runPreview() {
    if (!previewForm.file) return;
    previewForm.post('/admin/rqc-import/preview', {
        forceFormData: true,
        preserveScroll: true,
    });
}

function runImport() {
    importing.value = true;
    const payload = previewForm.file
        ? { file: previewForm.file }
        : { token: props.uploadedToken, file_name: props.uploadedName };

    router.post('/admin/rqc-import/import', payload, {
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
    <Head title="Unggah RQC — Admin Panel" />

    <AdminLayout title="Unggah RQC">
        <PageHeader
            title="Unggah Data RQC (XLSX / XLS / CSV)"
            description="Impor massal tanpa kolom foto defect & foto action plan. Sesi duplikat otomatis di-skip dan PO baru dibuat otomatis."
        >
            <template #actions>
                <div class="flex flex-wrap items-center gap-2">
                    <select
                        v-if="models.length > 0"
                        v-model="selectedTemplateModelId"
                        aria-label="Pilih model untuk template RQC"
                        class="h-9 rounded-md border border-input bg-background px-3 text-xs text-foreground shadow-sm focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
                    >
                        <option value="">Template otomatis (model pertama)</option>
                        <option v-for="m in models" :key="m.id" :value="String(m.id)">
                            {{ m.name }} ({{ m.processes_count }} proses)
                        </option>
                    </select>
                    <Button as="a" :href="templateHref" variant="outline" size="sm">
                        <Download class="size-4" />
                        Unduh Template XLSX
                    </Button>
                </div>
            </template>
        </PageHeader>

        <!-- Upload Card -->
        <Card class="p-5">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                <div class="flex-1 space-y-2">
                    <div class="flex items-center gap-2 text-sm font-medium text-foreground">
                        <FileSpreadsheet class="size-4 text-primary" />
                        <span>Pilih Berkas RQC</span>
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
                    <p class="text-xs text-muted-foreground">
                        Tips: pilih model sebelum mengunduh template agar seluruh proses &amp; dropdown terisi otomatis. Pada baris proses lanjutan dalam 1 sesi, kolom Tanggal, Waktu, Cell, Model, PO, Article, dan Roving boleh dikosongkan (otomatis mengikuti baris atas).
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <Button
                        variant="outline"
                        :disabled="!previewForm.file || previewForm.processing"
                        @click="runPreview"
                    >
                        <Eye class="size-4" />
                        {{ previewForm.processing ? 'Memproses...' : 'Pratinjau' }}
                    </Button>
                    <Button
                        :disabled="(!previewForm.file && !uploadedToken) || importing"
                        @click="runImport"
                    >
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
                        <p class="text-xs text-muted-foreground">Data yang lolos sudah tersimpan di Riwayat Input RQC.</p>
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
                    <div class="text-xs text-muted-foreground">Sesi Baru</div>
                    <div class="mt-1 text-xl font-bold tabular-nums text-primary">{{ result.sessions_created }}</div>
                </div>
                <div class="rounded-lg border border-border bg-muted/20 p-3">
                    <div class="text-xs text-muted-foreground">Sesi Skip</div>
                    <div class="mt-1 text-xl font-bold tabular-nums text-muted-foreground">{{ result.sessions_skipped }}</div>
                </div>
                <div class="rounded-lg border border-border bg-muted/20 p-3">
                    <div class="text-xs text-muted-foreground">PO Baru</div>
                    <div class="mt-1 text-xl font-bold tabular-nums">{{ result.pos_created }}</div>
                </div>
                <div class="rounded-lg border border-border bg-muted/20 p-3">
                    <div class="text-xs text-muted-foreground">Qty Defect</div>
                    <div class="mt-1 text-xl font-bold tabular-nums text-amber-500">{{ result.defect_qty }}</div>
                </div>
                <div class="rounded-lg border border-border bg-muted/20 p-3">
                    <div class="text-xs text-muted-foreground">Baris Gagal</div>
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
                        <h2 class="text-base font-semibold text-foreground">Ringkasan Pratinjau</h2>
                        <p class="text-sm text-muted-foreground">
                            <template v-if="preview.dates">
                                Rentang <strong>{{ preview.dates.from }}</strong> s/d <strong>{{ preview.dates.to }}</strong>.
                            </template>
                            Pratinjau tidak menulis apa pun ke database.
                        </p>
                    </div>
                    <Badge :variant="preview.rows_failed > 0 ? 'warning' : 'success'">
                        {{ preview.sessions_ready }} sesi siap diimpor
                    </Badge>
                </div>

                <div class="mt-4 grid gap-3 sm:grid-cols-3 lg:grid-cols-6">
                    <div class="rounded-lg border border-border bg-muted/20 p-3">
                        <div class="text-xs text-muted-foreground">Baris Dibaca</div>
                        <div class="mt-1 text-xl font-bold tabular-nums">{{ preview.rows_read }}</div>
                    </div>
                    <div class="rounded-lg border border-border bg-muted/20 p-3">
                        <div class="text-xs text-muted-foreground">Sesi Siap</div>
                        <div class="mt-1 text-xl font-bold tabular-nums text-primary">{{ preview.sessions_ready }}</div>
                    </div>
                    <div class="rounded-lg border border-border bg-muted/20 p-3">
                        <div class="text-xs text-muted-foreground">Sesi Skip</div>
                        <div class="mt-1 text-xl font-bold tabular-nums text-muted-foreground">{{ preview.sessions_skipped }}</div>
                    </div>
                    <div class="rounded-lg border border-border bg-muted/20 p-3">
                        <div class="text-xs text-muted-foreground">PO Baru</div>
                        <div class="mt-1 text-xl font-bold tabular-nums">{{ preview.new_pos?.length ?? 0 }}</div>
                    </div>
                    <div class="rounded-lg border border-border bg-muted/20 p-3">
                        <div class="text-xs text-muted-foreground">Qty Defect</div>
                        <div class="mt-1 text-xl font-bold tabular-nums text-amber-500">{{ preview.defect_qty }}</div>
                    </div>
                    <div class="rounded-lg border border-border bg-muted/20 p-3">
                        <div class="text-xs text-muted-foreground">Baris Gagal</div>
                        <div class="mt-1 text-xl font-bold tabular-nums" :class="preview.rows_failed > 0 ? 'text-destructive' : ''">
                            {{ preview.rows_failed }}
                        </div>
                    </div>
                </div>

                <div v-if="preview.new_pos?.length" class="mt-4 text-xs text-muted-foreground">
                    PO baru otomatis: <span class="font-mono font-medium text-foreground">{{ preview.new_pos.join(', ') }}</span>
                </div>
            </Card>

            <!-- Contoh Sesi -->
            <Card v-if="preview.sample?.length" class="overflow-hidden">
                <div class="border-b border-border px-5 py-3">
                    <h3 class="text-base font-semibold text-foreground">Contoh Sesi Siap Diimpor</h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-border bg-muted/30 text-xs uppercase text-muted-foreground">
                                <th class="px-4 py-2">Tanggal</th>
                                <th class="px-4 py-2">Waktu</th>
                                <th class="px-4 py-2">Cell</th>
                                <th class="px-4 py-2">Model</th>
                                <th class="px-4 py-2">PO</th>
                                <th class="px-4 py-2">Roving</th>
                                <th class="px-4 py-2 text-right">Defect</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border/70">
                            <tr v-for="(s, idx) in preview.sample" :key="idx">
                                <td class="px-4 py-2.5 font-medium">{{ s.inspected_date }}</td>
                                <td class="px-4 py-2.5"><Badge variant="info">{{ s.checking_time_label }}</Badge></td>
                                <td class="px-4 py-2.5 font-mono text-xs">{{ s.cell }}</td>
                                <td class="px-4 py-2.5">{{ s.model }}</td>
                                <td class="px-4 py-2.5 font-mono text-xs">
                                    {{ s.po_number }}
                                    <Badge v-if="s.po_is_new" variant="default" class="ml-1">Baru</Badge>
                                </td>
                                <td class="px-4 py-2.5">{{ s.roving }}</td>
                                <td class="px-4 py-2.5 text-right font-semibold tabular-nums">{{ s.defect_qty }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </Card>

            <!-- Peringatan -->
            <Card v-if="preview.warnings?.length" class="border-amber-500/40 p-5">
                <div class="mb-2 flex items-center gap-2 text-sm font-semibold text-amber-500">
                    <AlertTriangle class="size-4" />
                    <span>Peringatan ({{ preview.warnings.length }})</span>
                </div>
                <ul class="space-y-1 text-xs text-muted-foreground">
                    <li v-for="(w, i) in preview.warnings" :key="i">
                        <span class="font-mono text-foreground">Baris {{ w.row }}:</span> {{ w.reason }}
                    </li>
                </ul>
            </Card>

            <!-- Baris Gagal -->
            <Card v-if="preview.failures?.length" class="border-destructive/40 p-5">
                <div class="mb-2 flex items-center gap-2 text-sm font-semibold text-destructive">
                    <XCircle class="size-4" />
                    <span>Baris Gagal ({{ preview.failures.length }})</span>
                </div>
                <ul class="space-y-1 text-xs text-muted-foreground">
                    <li v-for="(f, i) in preview.failures" :key="i">
                        <span class="font-mono text-destructive">Baris {{ f.row }}:</span> {{ f.reason }}
                    </li>
                </ul>
            </Card>
        </div>
    </AdminLayout>
</template>
