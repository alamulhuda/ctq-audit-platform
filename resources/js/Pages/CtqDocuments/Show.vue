<script setup>
import { computed, reactive, ref } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    ArrowLeft,
    CheckCircle2,
    ChevronDown,
    ChevronsUpDown,
    Download,
    FileSpreadsheet,
    FileText,
    Image as ImageIcon,
    Paperclip,
    Pencil,
    Printer,
    QrCode,
    Search,
    X,
    XCircle,
    MinusCircle,
} from 'lucide-vue-next';
import QrCodeModal from '@/Components/CtqDocument/QrCodeModal.vue';
import UserProfileBadge from '@/Components/UserProfileBadge.vue';

const props = defineProps({
    document: { type: Object, required: true },
});

const page = usePage();
const user = computed(() => page.props.auth?.user);

const activeTab = ref('all');
const search = ref('');
const collapsedMap = reactive({});

const allCollapsed = computed(() => {
    if (props.document.points.length === 0) return false;
    return props.document.points.every((p) => Boolean(collapsedMap[p.id]));
});

function toggleAll() {
    const next = !allCollapsed.value;
    for (const point of props.document.points) {
        collapsedMap[point.id] = next;
    }
}

function togglePoint(id) {
    collapsedMap[id] = !collapsedMap[id];
}

const filteredPoints = computed(() => {
    const q = search.value.trim().toLowerCase();

    return props.document.points.filter((point) => {
        if (activeTab.value !== 'all' && activeTab.value !== point.id) {
            return false;
        }
        if (!q) return true;

        const matchPoint =
            point.title.toLowerCase().includes(q) ||
            (point.criteria || '').toLowerCase().includes(q) ||
            String(point.point_number).includes(q);

        const matchAttachment = point.attachments.some(
            (a) =>
                a.label.toLowerCase().includes(q) ||
                (a.document_code || '').toLowerCase().includes(q) ||
                (a.description || '').toLowerCase().includes(q) ||
                a.original_name.toLowerCase().includes(q),
        );

        return matchPoint || matchAttachment;
    });
});

function imageAttachments(point) {
    return point.attachments.filter((a) => a.is_image);
}

function fileAttachments(point) {
    return point.attachments.filter((a) => !a.is_image);
}

function resultBadge(result) {
    if (result === 'YES') {
        return {
            label: 'YES / COMPLIANT',
            cls: 'bg-[#16a34a] text-white',
            icon: CheckCircle2,
        };
    }
    if (result === 'NO') {
        return {
            label: 'NO / NON-COMPLIANT',
            cls: 'bg-rose-600 text-white',
            icon: XCircle,
        };
    }
    return {
        label: 'N/A',
        cls: 'bg-slate-500 text-white',
        icon: MinusCircle,
    };
}

function extAccentClass(ext) {
    if (['PDF'].includes(ext)) return 'border-rose-200/90 hover:border-rose-300';
    if (['XLSX', 'XLS', 'CSV'].includes(ext)) return 'border-emerald-200/90 hover:border-emerald-300';
    if (['DOC', 'DOCX'].includes(ext)) return 'border-sky-200/90 hover:border-sky-300';
    return 'border-slate-200 hover:border-slate-300';
}

function extPillClass(ext) {
    if (['PDF'].includes(ext)) return 'text-rose-600';
    if (['XLSX', 'XLS', 'CSV'].includes(ext)) return 'text-emerald-600';
    if (['DOC', 'DOCX'].includes(ext)) return 'text-sky-600';
    return 'text-slate-600';
}

// QR Modal
const qrModal = reactive({
    open: false,
    title: '',
    subtitle: '',
    url: '',
    directDownloadUrl: '',
    directLabel: 'Unduh Langsung',
});

function openGlobalQr() {
    qrModal.title = `Scan All Barcodes — ${props.document.model_name}`;
    qrModal.subtitle = 'Membuka halaman daftar semua dokumen model ini + tombol Unduh Semua (.zip)';
    qrModal.url = props.document.public_url;
    qrModal.directDownloadUrl = props.document.zip_url;
    qrModal.directLabel = 'Unduh Semua (.zip)';
    qrModal.open = true;
}

function openFileQr(att) {
    qrModal.title = att.label;
    qrModal.subtitle = `${att.original_name} (${att.extension} · ${att.human_size})`;
    qrModal.url = att.download_url;
    qrModal.directDownloadUrl = att.download_url;
    qrModal.directLabel = 'Unduh File';
    qrModal.open = true;
}

// Lightbox untuk gambar bukti
const lightbox = ref(null);

function exportPdf() {
    window.print();
}
</script>

<template>
    <Head :title="`CTQ Document — ${document.model_name}`" />

    <div class="ctq-doc-shell flex min-h-screen flex-col bg-[#f4f7fb] text-slate-900">
        <!-- Top Brand Bar -->
        <header class="border-b border-slate-200 bg-white print:border-b-2">
            <div class="flex w-full flex-wrap items-center justify-between gap-3 px-4 py-3 sm:px-6">
                <div class="flex items-center gap-3">
                    <Link
                        href="/ctq-documents"
                        class="flex size-8 items-center justify-center rounded-lg border border-slate-200 text-slate-600 transition hover:bg-slate-50 hover:text-slate-900 print:hidden"
                        title="Kembali ke daftar model"
                    >
                        <ArrowLeft class="size-4" />
                    </Link>
                    <div class="flex size-9 items-center justify-center rounded-lg bg-[#0d1f33] text-xs font-extrabold tracking-tight text-white">
                        PWI
                    </div>
                    <div class="text-sm font-extrabold tracking-wide text-[#0d1f33] sm:text-base">
                        PT. PARKLAND WORLD INDONESIA
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 print:hidden">
                    <Link
                        v-if="user?.can_manage_documents"
                        :href="`/admin/ctq-documents/${document.id}/edit`"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 shadow-xs transition hover:bg-slate-50"
                    >
                        <Pencil class="size-3.5" />
                        <span>Edit di Admin</span>
                    </Link>

                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 shadow-xs transition hover:bg-slate-50"
                        @click="exportPdf"
                    >
                        <Printer class="size-3.5 text-rose-600" />
                        <span>Export PDF</span>
                    </button>

                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-[#0d1f33] px-3.5 py-2 text-xs font-semibold text-white shadow-xs transition hover:bg-[#173657]"
                        @click="openGlobalQr"
                    >
                        <QrCode class="size-3.5" />
                        <span>Scan All Barcodes</span>
                    </button>

                    <UserProfileBadge />
                </div>
            </div>
        </header>

        <!-- Context Banner (Dark Navy) -->
        <section class="bg-[#0d1f33] text-white">
            <div class="flex w-full flex-wrap items-center gap-x-8 gap-y-2.5 px-4 py-3.5 sm:px-6">
                <div class="flex items-center gap-2">
                    <span class="text-[10px] font-semibold uppercase tracking-wider text-sky-300/80">
                        ARTICLE / MODEL
                    </span>
                    <span class="text-sm font-bold uppercase tracking-wide text-white">
                        {{ document.model_name }}
                    </span>
                </div>

                <div class="hidden h-4 w-px bg-white/20 sm:block" />

                <div class="flex items-center gap-2">
                    <span class="text-[10px] font-semibold uppercase tracking-wider text-sky-300/80">
                        DEVELOPMENT SEASON
                    </span>
                    <span class="text-sm font-semibold text-white">
                        {{ document.development_season }}
                    </span>
                </div>

                <div class="hidden h-4 w-px bg-white/20 sm:block" />

                <div class="flex items-center gap-2">
                    <span class="text-[10px] font-semibold uppercase tracking-wider text-sky-300/80">
                        AUDIT REFERENCE ID
                    </span>
                    <span class="rounded-md bg-white/10 px-2.5 py-0.5 font-mono text-xs font-semibold text-sky-100 ring-1 ring-white/15">
                        AUDIT ID: {{ document.audit_reference_id }}
                    </span>
                </div>
            </div>
        </section>

        <!-- Filter & Point Navigation Bar -->
        <section class="border-b border-slate-200 bg-white print:hidden">
            <div class="flex w-full flex-col gap-3 px-4 py-3 sm:px-6 lg:flex-row lg:items-center lg:justify-between">
                <div class="flex items-center gap-1.5 overflow-x-auto pb-1 lg:pb-0">
                    <button
                        type="button"
                        class="shrink-0 rounded-lg px-3 py-1.5 text-xs font-semibold transition"
                        :class="
                            activeTab === 'all'
                                ? 'bg-[#102a43] text-white shadow-xs'
                                : 'bg-slate-100 text-slate-600 hover:bg-slate-200/80 hover:text-slate-900'
                        "
                        @click="activeTab = 'all'"
                    >
                        All Assessments
                    </button>
                    <button
                        v-for="point in document.points"
                        :key="point.id"
                        type="button"
                        class="max-w-[220px] shrink-0 truncate rounded-lg px-3 py-1.5 text-xs font-semibold transition"
                        :class="
                            activeTab === point.id
                                ? 'bg-[#102a43] text-white shadow-xs'
                                : 'bg-slate-100 text-slate-600 hover:bg-slate-200/80 hover:text-slate-900'
                        "
                        @click="activeTab = point.id"
                    >
                        Point {{ point.point_number }}: {{ point.title }}
                    </button>
                </div>

                <div class="flex items-center gap-2">
                    <div class="relative flex-1 sm:w-64">
                        <Search class="pointer-events-none absolute left-2.5 top-2 size-3.5 text-slate-400" />
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Search checklist or evidence..."
                            class="w-full rounded-lg border border-slate-200 bg-slate-50/70 py-1.5 pl-8 pr-3 text-xs text-slate-900 placeholder:text-slate-400 focus:border-[#164b77] focus:bg-white focus:outline-none"
                        />
                    </div>
                    <button
                        type="button"
                        class="inline-flex shrink-0 items-center gap-1 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                        @click="toggleAll"
                    >
                        <ChevronsUpDown class="size-3.5" />
                        <span>{{ allCollapsed ? 'Expand All' : 'Toggle All' }}</span>
                    </button>
                </div>
            </div>
        </section>

        <!-- Assessment Points Content -->
        <main class="w-full flex-1 space-y-5 px-4 py-6 sm:px-6">
            <div
                v-if="filteredPoints.length === 0"
                class="rounded-2xl border border-dashed border-slate-300 bg-white p-12 text-center text-sm text-slate-500"
            >
                Tidak ada Assessment Point yang cocok dengan filter pencarian.
            </div>

            <article
                v-for="point in filteredPoints"
                :key="point.id"
                class="ctq-point-card overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200/90"
            >
                <!-- Point Header (Navy) -->
                <div
                    class="flex cursor-pointer flex-wrap items-start justify-between gap-4 bg-[#164b77] px-5 py-4 text-white"
                    @click="togglePoint(point.id)"
                >
                    <div class="flex min-w-0 flex-1 items-start gap-3.5">
                        <div class="flex size-11 shrink-0 flex-col items-center justify-center rounded-xl bg-white text-[#164b77] shadow-sm">
                            <span class="text-[9px] font-bold uppercase leading-none opacity-75">NO</span>
                            <span class="text-base font-extrabold leading-tight tabular-nums">
                                {{ String(point.point_number).padStart(2, '0') }}
                            </span>
                        </div>
                        <div class="min-w-0 flex-1">
                            <h2 class="text-base font-bold leading-snug text-white">
                                Assessment Point {{ point.point_number }}: {{ point.title }}
                            </h2>
                            <p
                                v-if="point.criteria"
                                class="mt-1 whitespace-pre-line text-xs leading-relaxed text-sky-100/90"
                            >
                                {{ point.criteria }}
                            </p>
                        </div>
                    </div>

                    <div class="flex shrink-0 items-center gap-3">
                        <div class="text-right">
                            <div class="text-[9px] font-semibold uppercase tracking-wider text-sky-200/80">
                                ASSESSMENT RESULT
                            </div>
                            <div
                                class="mt-1 inline-flex items-center gap-1.5 rounded-md px-3 py-1 text-xs font-bold shadow-xs"
                                :class="resultBadge(point.result).cls"
                            >
                                <component :is="resultBadge(point.result).icon" class="size-3.5" />
                                <span>{{ resultBadge(point.result).label }}</span>
                            </div>
                        </div>
                        <ChevronDown
                            class="size-4 text-sky-200 transition-transform print:hidden"
                            :class="collapsedMap[point.id] ? '-rotate-90' : ''"
                        />
                    </div>
                </div>

                <!-- Point Body -->
                <div v-show="!collapsedMap[point.id]" class="space-y-6 p-5 sm:p-6">
                    <!-- Section Subheader -->
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-[#164b77]">
                            <span class="size-2 rounded-full bg-sky-500" />
                            <Paperclip class="size-3.5" />
                            <span>EVIDENCE ATTACHMENTS &amp; VERIFICATION ARTIFACTS</span>
                        </div>
                        <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold text-slate-600 tabular-nums">
                            {{ point.attachments.length }} Attachment{{ point.attachments.length === 1 ? '' : 's' }} Recorded
                        </span>
                    </div>

                    <div
                        v-if="point.attachments.length === 0"
                        class="rounded-xl border border-dashed border-slate-200 bg-slate-50/70 p-6 text-center text-xs text-slate-500"
                    >
                        Belum ada evidence yang diunggah untuk Assessment Point ini.
                    </div>

                    <!-- Visual Evidence / Screenshots -->
                    <div v-if="imageAttachments(point).length > 0" class="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <div
                            v-for="img in imageAttachments(point)"
                            :key="img.id"
                            class="flex flex-col overflow-hidden rounded-xl border border-slate-200 bg-slate-50/50"
                        >
                            <div
                                class="group relative flex aspect-[16/10] cursor-zoom-in items-center justify-center overflow-hidden bg-white p-2"
                                @click="lightbox = img"
                            >
                                <img
                                    :src="img.preview_url"
                                    :alt="img.label"
                                    class="max-h-full max-w-full object-contain transition duration-300 group-hover:scale-[1.02]"
                                />
                                <span
                                    v-if="img.document_code"
                                    class="absolute left-2.5 top-2.5 rounded bg-[#0d1f33]/85 px-2 py-0.5 font-mono text-[10px] font-semibold text-white"
                                >
                                    {{ img.document_code }}
                                </span>
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 bg-white px-4 py-3">
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center gap-1.5 text-xs font-bold text-slate-900">
                                        <ImageIcon class="size-3.5 shrink-0 text-sky-600" />
                                        <span class="truncate">{{ img.label }}</span>
                                    </div>
                                    <p v-if="img.description" class="mt-0.5 text-[11px] text-slate-500">
                                        {{ img.description }}
                                    </p>
                                    <div class="mt-0.5 text-[10px] text-slate-400">
                                        {{ img.original_name }} &middot; {{ img.human_size }}
                                    </div>
                                </div>

                                <div class="flex shrink-0 items-center gap-1.5 print:hidden">
                                    <button
                                        type="button"
                                        class="inline-flex items-center gap-1.5 rounded-lg border border-sky-200 bg-sky-50 px-2.5 py-1.5 text-[11px] font-semibold text-[#164b77] transition hover:bg-sky-100"
                                        @click="openFileQr(img)"
                                    >
                                        <QrCode class="size-3.5" />
                                        <span>Download via QR</span>
                                    </button>
                                    <a
                                        :href="img.download_url"
                                        target="_blank"
                                        rel="noopener"
                                        class="inline-flex items-center gap-1 rounded-lg bg-[#0d1f33] px-2.5 py-1.5 text-[11px] font-semibold text-white transition hover:bg-[#193d60]"
                                    >
                                        <Download class="size-3" />
                                        <span>Direct</span>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Supporting Documents (PDF, XLSX, DOCX, etc.) -->
                    <div v-if="fileAttachments(point).length > 0" class="space-y-3">
                        <div class="flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-wider text-slate-600">
                            <FileText class="size-3.5 text-amber-500" />
                            <span>SUPPORTING REGULATORY STANDARDS &amp; MATRIX DOCUMENTS</span>
                        </div>

                        <div class="grid grid-cols-1 gap-3.5 md:grid-cols-2">
                            <div
                                v-for="docFile in fileAttachments(point)"
                                :key="docFile.id"
                                class="flex flex-col justify-between rounded-xl border bg-white p-4 shadow-2xs transition"
                                :class="extAccentClass(docFile.extension)"
                            >
                                <div>
                                    <div class="flex items-center justify-between gap-2">
                                        <span
                                            v-if="docFile.document_code"
                                            class="rounded bg-slate-100 px-2 py-0.5 font-mono text-[10px] font-semibold text-slate-700"
                                        >
                                            ID NUMBER: {{ docFile.document_code }}
                                        </span>
                                        <span
                                            v-else
                                            class="inline-flex items-center gap-1 text-[10px] font-semibold uppercase tracking-wide text-slate-400"
                                        >
                                            <FileSpreadsheet
                                                v-if="['XLSX', 'XLS', 'CSV'].includes(docFile.extension)"
                                                class="size-3 text-emerald-600"
                                            />
                                            <FileText v-else class="size-3 text-slate-500" />
                                            DOCUMENT FILE
                                        </span>

                                        <span class="font-mono text-[11px] font-bold" :class="extPillClass(docFile.extension)">
                                            {{ docFile.extension }} &middot; {{ docFile.human_size }}
                                        </span>
                                    </div>

                                    <h3 class="mt-2.5 text-sm font-bold text-slate-900">{{ docFile.label }}</h3>
                                    <p v-if="docFile.description" class="mt-0.5 text-xs text-slate-500">
                                        {{ docFile.description }}
                                    </p>
                                    <div class="mt-1.5 truncate font-mono text-[11px] text-slate-400">
                                        {{ docFile.original_name }}
                                    </div>
                                </div>

                                <div class="mt-4 flex items-center justify-end gap-2 border-t border-slate-100 pt-3 print:hidden">
                                    <a
                                        :href="docFile.download_url"
                                        target="_blank"
                                        rel="noopener"
                                        class="inline-flex items-center gap-1 rounded-lg bg-[#0d1f33] px-3 py-1.5 text-[11px] font-semibold text-white transition hover:bg-[#193d60]"
                                    >
                                        <Download class="size-3" />
                                        <span>Direct</span>
                                    </a>
                                    <button
                                        type="button"
                                        class="inline-flex items-center gap-1.5 rounded-lg border border-sky-200 bg-sky-50 px-3 py-1.5 text-[11px] font-semibold text-[#164b77] transition hover:bg-sky-100"
                                        @click="openFileQr(docFile)"
                                    >
                                        <QrCode class="size-3.5" />
                                        <span>Scan QR</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </article>
        </main>

        <!-- Footer (Dark Navy) -->
        <footer class="mt-auto bg-[#0d1f33] text-slate-300">
            <div class="flex w-full flex-wrap items-center justify-between gap-4 px-4 py-4 text-xs sm:px-6">
                <div class="flex items-center gap-2.5">
                    <div class="flex size-7 items-center justify-center rounded bg-white text-[11px] font-extrabold text-[#0d1f33]">
                        P
                    </div>
                    <div class="leading-tight">
                        <div class="font-bold text-white">PT. PARKLAND WORLD INDONESIA</div>
                        <div class="text-[10px] text-slate-400">Quality Management System Division &middot; Footwear Commercialization</div>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-[11px]">
                    <span>Standard: <strong class="text-white">{{ document.standard_code }}</strong></span>
                    <span>Audit Gate: <strong class="text-white">{{ document.audit_gate }}</strong></span>
                    <span>
                        Status:
                        <strong
                            :class="
                                document.overall_status === 'PASSED'
                                    ? 'text-emerald-400'
                                    : document.overall_status === 'FAILED'
                                      ? 'text-rose-400'
                                      : 'text-amber-300'
                            "
                        >
                            {{ document.overall_status }}
                        </strong>
                    </span>
                </div>
            </div>
        </footer>

        <!-- QR Code Modal -->
        <QrCodeModal
            v-model:open="qrModal.open"
            :title="qrModal.title"
            :subtitle="qrModal.subtitle"
            :url="qrModal.url"
            :direct-download-url="qrModal.directDownloadUrl"
            :direct-label="qrModal.directLabel"
        />

        <!-- Image Lightbox -->
        <Teleport to="body">
            <div
                v-if="lightbox"
                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/85 p-4"
                @click.self="lightbox = null"
            >
                <div class="relative max-h-[90vh] max-w-5xl overflow-hidden rounded-2xl bg-white shadow-2xl">
                    <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-4 py-3">
                        <div class="min-w-0">
                            <div class="truncate text-sm font-bold text-slate-900">{{ lightbox.label }}</div>
                            <div class="truncate text-xs text-slate-500">{{ lightbox.original_name }}</div>
                        </div>
                        <div class="flex items-center gap-2">
                            <a
                                :href="lightbox.download_url"
                                target="_blank"
                                rel="noopener"
                                class="inline-flex items-center gap-1 rounded-lg bg-[#0d1f33] px-3 py-1.5 text-xs font-semibold text-white"
                            >
                                <Download class="size-3.5" />
                                Unduh
                            </a>
                            <button
                                type="button"
                                class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 hover:text-slate-900"
                                @click="lightbox = null"
                            >
                                <X class="size-4" />
                            </button>
                        </div>
                    </div>
                    <div class="flex max-h-[78vh] items-center justify-center bg-slate-100 p-4">
                        <img
                            :src="lightbox.preview_url"
                            :alt="lightbox.label"
                            class="max-h-[72vh] max-w-full object-contain"
                        />
                    </div>
                </div>
            </div>
        </Teleport>
    </div>
</template>

<style scoped>
@media print {
    .ctq-doc-shell {
        background: #ffffff !important;
    }
    .ctq-point-card {
        break-inside: avoid;
        box-shadow: none !important;
    }
}
</style>
