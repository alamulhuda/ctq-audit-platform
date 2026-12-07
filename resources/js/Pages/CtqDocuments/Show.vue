<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    ArrowLeft,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    Download,
    FileSpreadsheet,
    FileText,
    Image as ImageIcon,
    MinusCircle,
    Paperclip,
    Pencil,
    Printer,
    QrCode,
    Search,
    X,
    XCircle,
} from 'lucide-vue-next';
import QrCodeModal from '@/Components/CtqDocument/QrCodeModal.vue';
import UserProfileBadge from '@/Components/UserProfileBadge.vue';

const props = defineProps({
    document: { type: Object, required: true },
});

const page = usePage();
const user = computed(() => page.props.auth?.user);

// Bawaan langsung masuk ke Point pertama (mode 1 point = 1 layar penuh).
// User tetap bisa klik "All Assessments" untuk melihat semua point sekaligus.
const activeTab = ref(props.document.points[0]?.id ?? 'all');
const search = ref('');

const isSingleSlideMode = computed(() => activeTab.value !== 'all' && search.value.trim() === '');

const activePointIndex = computed(() =>
    props.document.points.findIndex((p) => p.id === activeTab.value),
);

function goPrevPoint() {
    if (props.document.points.length === 0) return;
    if (activeTab.value === 'all') {
        activeTab.value = props.document.points[0].id;
        return;
    }
    const idx = activePointIndex.value;
    if (idx > 0) {
        activeTab.value = props.document.points[idx - 1].id;
    }
}

function goNextPoint() {
    if (props.document.points.length === 0) return;
    if (activeTab.value === 'all') {
        activeTab.value = props.document.points[0].id;
        return;
    }
    const idx = activePointIndex.value;
    if (idx >= 0 && idx < props.document.points.length - 1) {
        activeTab.value = props.document.points[idx + 1].id;
    }
}

function handleKeydown(event) {
    if (lightbox.value || qrModal.open) {
        if (event.key === 'Escape') {
            lightbox.value = null;
            qrModal.open = false;
        }
        return;
    }
    const tag = event.target?.tagName;
    if (tag === 'INPUT' || tag === 'TEXTAREA') return;

    if (event.key === 'ArrowRight') goNextPoint();
    else if (event.key === 'ArrowLeft') goPrevPoint();
}

onMounted(() => {
    window.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', handleKeydown);
});

const filteredPoints = computed(() => {
    const q = search.value.trim().toLowerCase();

    return props.document.points.filter((point) => {
        if (!q && activeTab.value !== 'all' && activeTab.value !== point.id) {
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

function groupAttachments(point) {
    const map = new Map();
    for (const att of point.attachments) {
        const key = (att.label || '').trim().toLowerCase();
        if (!map.has(key)) {
            map.set(key, {
                key,
                label: att.label,
                document_code: att.document_code || null,
                description: att.description || null,
                images: [],
                files: [],
            });
        }
        const group = map.get(key);
        if (!group.document_code && att.document_code) group.document_code = att.document_code;
        if (!group.description && att.description) group.description = att.description;
        if (att.is_image) group.images.push(att);
        else group.files.push(att);
    }
    return Array.from(map.values());
}

function groupGridColsClass(count) {
    if (count <= 1) return 'grid-cols-1';
    if (count === 2) return 'grid-cols-1 lg:grid-cols-2';
    return 'grid-cols-1 lg:grid-cols-3';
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

// Lightbox untuk gambar
const lightbox = ref(null);

function exportPdf() {
    window.print();
}
</script>

<template>
    <Head :title="`CTQ Document — ${document.model_name}`" />

    <div
        class="ctq-doc-shell flex flex-col bg-[#f4f7fb] text-slate-900"
        :class="isSingleSlideMode ? 'min-h-screen lg:h-screen lg:overflow-hidden' : 'min-h-screen'"
    >
        <!-- Top Brand Bar -->
        <header class="flex-none border-b border-slate-200 bg-white print:border-b-2">
            <div class="flex w-full flex-wrap items-center justify-between gap-3 px-4 py-2.5 sm:px-6">
                <div class="flex items-center gap-3">
                    <Link
                        href="/ctq-documents"
                        class="flex size-8 items-center justify-center rounded-lg border border-slate-200 text-slate-600 transition hover:bg-slate-50 hover:text-slate-900 print:hidden"
                        title="Kembali ke daftar model"
                    >
                        <ArrowLeft class="size-4" />
                    </Link>
                    <div class="flex size-8 items-center justify-center rounded-lg bg-[#0d1f33] text-xs font-extrabold tracking-tight text-white">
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
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 shadow-xs transition hover:bg-slate-50"
                    >
                        <Pencil class="size-3.5" />
                        <span>Edit di Admin</span>
                    </Link>

                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 shadow-xs transition hover:bg-slate-50"
                        @click="exportPdf"
                    >
                        <Printer class="size-3.5 text-rose-600" />
                        <span>Export PDF</span>
                    </button>

                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-[#0d1f33] px-3 py-1.5 text-xs font-semibold text-white shadow-xs transition hover:bg-[#173657]"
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
        <section class="flex-none bg-[#0d1f33] text-white">
            <div class="flex w-full flex-wrap items-center gap-x-8 gap-y-1.5 px-4 py-2.5 sm:px-6">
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
        <section class="flex-none border-b border-slate-200 bg-white print:hidden">
            <div class="flex w-full flex-col gap-2 px-4 py-2 sm:px-6 lg:flex-row lg:items-center lg:justify-between">
                <div class="flex items-center gap-1.5 overflow-x-auto pb-0.5 lg:pb-0">
                    <button
                        v-for="point in document.points"
                        :key="point.id"
                        type="button"
                        class="max-w-[230px] shrink-0 truncate rounded-lg px-3 py-1.5 text-xs font-semibold transition"
                        :class="
                            activeTab === point.id && !search
                                ? 'bg-[#102a43] text-white shadow-xs'
                                : 'bg-slate-100 text-slate-600 hover:bg-slate-200/80 hover:text-slate-900'
                        "
                        @click="
                            search = '';
                            activeTab = point.id;
                        "
                    >
                        Point {{ point.point_number }}: {{ point.title }}
                    </button>

                    <button
                        type="button"
                        class="shrink-0 rounded-lg px-3 py-1.5 text-xs font-semibold transition"
                        :class="
                            activeTab === 'all' && !search
                                ? 'bg-[#102a43] text-white shadow-xs'
                                : 'bg-slate-100 text-slate-600 hover:bg-slate-200/80 hover:text-slate-900'
                        "
                        @click="
                            search = '';
                            activeTab = 'all';
                        "
                    >
                        All Assessments
                    </button>
                </div>

                <div class="flex items-center gap-2">
                    <div class="relative flex-1 sm:w-56">
                        <Search class="pointer-events-none absolute left-2.5 top-2 size-3.5 text-slate-400" />
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Search checklist or document..."
                            class="w-full rounded-lg border border-slate-200 bg-slate-50/70 py-1.5 pl-8 pr-3 text-xs text-slate-900 placeholder:text-slate-400 focus:border-[#164b77] focus:bg-white focus:outline-none"
                        />
                    </div>

                    <div v-if="document.points.length > 1" class="flex shrink-0 items-center gap-1">
                        <button
                            type="button"
                            :disabled="activePointIndex <= 0"
                            class="inline-flex items-center gap-0.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                            title="Point sebelumnya (←)"
                            @click="goPrevPoint"
                        >
                            <ChevronLeft class="size-3.5" />
                            <span>Prev</span>
                        </button>
                        <button
                            type="button"
                            :disabled="activeTab !== 'all' && activePointIndex >= document.points.length - 1"
                            class="inline-flex items-center gap-0.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                            title="Point berikutnya (→)"
                            @click="goNextPoint"
                        >
                            <span>Next</span>
                            <ChevronRight class="size-3.5" />
                        </button>
                    </div>
                </div>
            </div>
        </section>

        <!-- Assessment Points Content -->
        <main
            class="w-full flex-1 px-4 py-3 sm:px-6"
            :class="isSingleSlideMode ? 'flex min-h-0 flex-col lg:overflow-hidden' : 'space-y-5 py-5'"
        >
            <div
                v-if="filteredPoints.length === 0"
                class="flex flex-1 items-center justify-center rounded-2xl border border-dashed border-slate-300 bg-white p-12 text-center text-sm text-slate-500"
            >
                Tidak ada Assessment Point yang cocok dengan filter pencarian.
            </div>

            <article
                v-for="point in filteredPoints"
                :key="point.id"
                class="ctq-point-card flex flex-col overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200/90"
                :class="isSingleSlideMode ? 'min-h-0 flex-1' : ''"
            >
                <!-- Point Header (Navy) -->
                <div class="flex flex-none flex-wrap items-start justify-between gap-4 bg-[#164b77] px-5 py-3 text-white">
                    <div class="flex min-w-0 flex-1 items-start gap-3">
                        <div class="flex size-10 shrink-0 flex-col items-center justify-center rounded-xl bg-white text-[#164b77] shadow-sm">
                            <span class="text-[8px] font-bold uppercase leading-none opacity-75">NO</span>
                            <span class="text-base font-extrabold leading-tight tabular-nums">
                                {{ String(point.point_number).padStart(2, '0') }}
                            </span>
                        </div>
                        <div class="min-w-0 flex-1">
                            <h2 class="text-sm font-bold leading-snug text-white sm:text-base">
                                Assessment Point {{ point.point_number }}: {{ point.title }}
                            </h2>
                            <p
                                v-if="point.criteria"
                                class="mt-0.5 whitespace-pre-line text-xs leading-snug text-sky-100/90"
                            >
                                {{ point.criteria }}
                            </p>
                        </div>
                    </div>

                    <div class="shrink-0 text-right">
                        <div class="text-[9px] font-semibold uppercase tracking-wider text-sky-200/80">
                            ASSESSMENT RESULT
                        </div>
                        <div
                            class="mt-0.5 inline-flex items-center gap-1.5 rounded-md px-3 py-1 text-xs font-bold shadow-xs"
                            :class="resultBadge(point.result).cls"
                        >
                            <component :is="resultBadge(point.result).icon" class="size-3.5" />
                            <span>{{ resultBadge(point.result).label }}</span>
                        </div>
                    </div>
                </div>

                <!-- Point Body (scales cleanly inside remaining viewport height) -->
                <div
                    class="flex flex-col gap-3 p-4"
                    :class="isSingleSlideMode ? 'min-h-0 flex-1 overflow-hidden' : 'p-5 sm:p-6'"
                >
                    <!-- Section Subheader -->
                    <div class="flex flex-none flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2 text-[11px] font-bold uppercase tracking-wider text-[#164b77]">
                            <span class="size-2 rounded-full bg-sky-500" />
                            <Paperclip class="size-3.5" />
                            <span>DOCUMENT ATTACHMENTS &amp; VERIFICATION ARTIFACTS</span>
                        </div>
                        <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold text-slate-600 tabular-nums">
                            {{ point.attachments.length }} Attachment{{ point.attachments.length === 1 ? '' : 's' }} Recorded
                        </span>
                    </div>

                    <div
                        v-if="point.attachments.length === 0"
                        class="flex flex-1 items-center justify-center rounded-xl border border-dashed border-slate-200 bg-slate-50/70 p-8 text-center text-xs text-slate-500"
                    >
                        Belum ada dokumen yang diunggah untuk Assessment Point ini.
                    </div>

                    <!-- Grouped by Label (auto-fits viewport columns in single-slide mode) -->
                    <div
                        v-else
                        class="grid gap-4"
                        :class="[
                            groupGridColsClass(groupAttachments(point).length),
                            isSingleSlideMode ? 'min-h-0 flex-1' : '',
                        ]"
                    >
                        <div
                            v-for="group in groupAttachments(point)"
                            :key="group.key"
                            class="flex flex-col overflow-hidden rounded-xl border border-slate-200 bg-slate-50/40"
                            :class="isSingleSlideMode ? 'min-h-0' : ''"
                        >
                            <!-- Label Header -->
                            <div class="flex flex-none flex-wrap items-center justify-between gap-2 border-b border-slate-200 bg-white px-3.5 py-2">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="rounded-md bg-[#0ea5e9]/10 px-2.5 py-0.5 text-xs font-bold text-[#0369a1]">
                                            {{ group.label }}
                                        </span>
                                        <span
                                            v-if="group.document_code"
                                            class="rounded bg-slate-100 px-2 py-0.5 font-mono text-[10px] font-semibold text-slate-700"
                                        >
                                            ID: {{ group.document_code }}
                                        </span>
                                    </div>
                                    <p v-if="group.description" class="mt-0.5 truncate text-[11px] text-slate-500">
                                        {{ group.description }}
                                    </p>
                                </div>
                                <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-600 tabular-nums">
                                    {{ group.images.length + group.files.length }} File
                                </span>
                            </div>

                            <!-- Group Content -->
                            <div
                                class="flex flex-col gap-2.5 p-3"
                                :class="isSingleSlideMode ? 'min-h-0 flex-1 overflow-hidden' : ''"
                            >
                                <!-- Images in this Label (auto-scales to available height without clipping footer) -->
                                <div
                                    v-if="group.images.length > 0"
                                    class="grid gap-2.5"
                                    :class="[
                                        group.images.length > 1 ? 'grid-cols-1 sm:grid-cols-2' : 'grid-cols-1',
                                        isSingleSlideMode ? 'min-h-0 flex-1 auto-rows-fr' : '',
                                    ]"
                                >
                                    <div
                                        v-for="img in group.images"
                                        :key="img.id"
                                        class="flex flex-col overflow-hidden rounded-xl border border-slate-200 bg-white"
                                        :class="isSingleSlideMode ? 'h-full min-h-0' : ''"
                                    >
                                        <div
                                            class="group relative flex cursor-zoom-in items-center justify-center overflow-hidden bg-slate-50 p-1.5"
                                            :class="isSingleSlideMode ? 'min-h-0 flex-1' : 'aspect-[16/10]'"
                                            @click="lightbox = img"
                                        >
                                            <img
                                                :src="img.preview_url"
                                                :alt="img.original_name"
                                                class="h-full w-full object-contain transition duration-300 group-hover:scale-[1.02]"
                                            />
                                        </div>

                                        <div class="flex flex-none items-center justify-between gap-2 border-t border-slate-200 bg-white px-2.5 py-1.5">
                                            <div class="min-w-0 flex-1">
                                                <div class="flex items-center gap-1 text-[11px] font-semibold text-slate-800">
                                                    <ImageIcon class="size-3 shrink-0 text-sky-600" />
                                                    <span class="truncate">{{ img.original_name }}</span>
                                                </div>
                                                <div class="text-[10px] leading-tight text-slate-400">
                                                    {{ img.extension }} &middot; {{ img.human_size }}
                                                </div>
                                            </div>

                                            <div class="flex shrink-0 items-center gap-1 print:hidden">
                                                <button
                                                    type="button"
                                                    class="inline-flex items-center gap-1 rounded-md border border-sky-200 bg-sky-50 px-2 py-1 text-[10px] font-semibold text-[#164b77] transition hover:bg-sky-100"
                                                    @click="openFileQr(img)"
                                                >
                                                    <QrCode class="size-3" />
                                                    <span>QR</span>
                                                </button>
                                                <a
                                                    :href="img.download_url"
                                                    target="_blank"
                                                    rel="noopener"
                                                    class="inline-flex items-center gap-1 rounded-md bg-[#0d1f33] px-2 py-1 text-[10px] font-semibold text-white transition hover:bg-[#193d60]"
                                                >
                                                    <Download class="size-3" />
                                                    <span>Direct</span>
                                                </a>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Document Files in this Label -->
                                <div
                                    v-if="group.files.length > 0"
                                    class="grid flex-none gap-2.5"
                                    :class="group.files.length > 1 ? 'grid-cols-1 sm:grid-cols-2' : 'grid-cols-1'"
                                >
                                    <div
                                        v-for="docFile in group.files"
                                        :key="docFile.id"
                                        class="flex flex-col justify-between rounded-xl border bg-white p-3 shadow-2xs transition"
                                        :class="extAccentClass(docFile.extension)"
                                    >
                                        <div>
                                            <div class="flex items-center justify-between gap-2">
                                                <span class="inline-flex items-center gap-1 text-[10px] font-semibold uppercase tracking-wide text-slate-500">
                                                    <FileSpreadsheet
                                                        v-if="['XLSX', 'XLS', 'CSV'].includes(docFile.extension)"
                                                        class="size-3.5 text-emerald-600"
                                                    />
                                                    <FileText v-else class="size-3.5 text-rose-500" />
                                                    {{ docFile.extension }}
                                                </span>
                                                <span class="font-mono text-[10px] font-bold" :class="extPillClass(docFile.extension)">
                                                    {{ docFile.human_size }}
                                                </span>
                                            </div>

                                            <div class="mt-1.5 break-words font-mono text-xs font-semibold text-slate-900">
                                                {{ docFile.original_name }}
                                            </div>
                                        </div>

                                        <div class="mt-2.5 flex items-center justify-end gap-1.5 border-t border-slate-100 pt-2 print:hidden">
                                            <a
                                                :href="docFile.download_url"
                                                target="_blank"
                                                rel="noopener"
                                                class="inline-flex items-center gap-1 rounded-md bg-[#0d1f33] px-2.5 py-1 text-[11px] font-semibold text-white transition hover:bg-[#193d60]"
                                            >
                                                <Download class="size-3" />
                                                <span>Direct</span>
                                            </a>
                                            <button
                                                type="button"
                                                class="inline-flex items-center gap-1 rounded-md border border-sky-200 bg-sky-50 px-2.5 py-1 text-[11px] font-semibold text-[#164b77] transition hover:bg-sky-100"
                                                @click="openFileQr(docFile)"
                                            >
                                                <QrCode class="size-3" />
                                                <span>Scan QR</span>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </article>
        </main>

        <!-- Footer (Dark Navy) -->
        <footer class="flex-none bg-[#0d1f33] text-slate-300">
            <div class="flex w-full flex-wrap items-center justify-between gap-3 px-4 py-2.5 text-xs sm:px-6">
                <div class="flex items-center gap-2.5">
                    <div class="flex size-6 items-center justify-center rounded bg-white text-[10px] font-extrabold text-[#0d1f33]">
                        P
                    </div>
                    <div class="leading-tight">
                        <div class="text-xs font-bold text-white">PT. PARKLAND WORLD INDONESIA</div>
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
        height: auto !important;
        overflow: visible !important;
        background: #ffffff !important;
    }
    .ctq-point-card {
        break-inside: avoid;
        box-shadow: none !important;
    }
}
</style>
