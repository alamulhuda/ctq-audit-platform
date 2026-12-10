<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowLeft,
    ChevronLeft,
    ChevronRight,
    Download,
    FileSpreadsheet,
    FileText,
    Maximize2,
    Minimize2,
    Paperclip,
    Presentation,
    QrCode,
    Search,
    X,
} from 'lucide-vue-next';
import QrCodeModal from '@/Components/CtqDocument/QrCodeModal.vue';
import UserProfileBadge from '@/Components/UserProfileBadge.vue';

const props = defineProps({
    document: { type: Object, required: true },
});

// Bawaan langsung masuk ke Point pertama (mode 1 point = 1 layar penuh).
// User tetap bisa klik "All Assessments" untuk melihat semua point sekaligus.
const activeTab = ref(props.document.points[0]?.id ?? 'all');
const search = ref('');
const shellRef = ref(null);
const isPresenting = ref(false);
const isFullscreen = ref(false);
const slideTransition = ref('slide-next');

const isSingleSlideMode = computed(
    () => isPresenting.value || (activeTab.value !== 'all' && search.value.trim() === ''),
);

const activePointIndex = computed(() =>
    props.document.points.findIndex((p) => p.id === activeTab.value),
);

function selectPoint(pointId) {
    const nextIdx = props.document.points.findIndex((p) => p.id === pointId);
    if (activePointIndex.value >= 0 && nextIdx >= 0) {
        slideTransition.value = nextIdx < activePointIndex.value ? 'slide-prev' : 'slide-next';
    }
    search.value = '';
    activeTab.value = pointId;
}

function goPrevPoint() {
    if (props.document.points.length === 0) return;
    if (activeTab.value === 'all') {
        slideTransition.value = 'slide-prev';
        activeTab.value = props.document.points[0].id;
        return;
    }
    const idx = activePointIndex.value;
    if (idx > 0) {
        slideTransition.value = 'slide-prev';
        activeTab.value = props.document.points[idx - 1].id;
    }
}

function goNextPoint() {
    if (props.document.points.length === 0) return;
    if (activeTab.value === 'all') {
        slideTransition.value = 'slide-next';
        activeTab.value = props.document.points[0].id;
        return;
    }
    const idx = activePointIndex.value;
    if (idx >= 0 && idx < props.document.points.length - 1) {
        slideTransition.value = 'slide-next';
        activeTab.value = props.document.points[idx + 1].id;
    }
}

function getFullscreenElement() {
    return (
        document.fullscreenElement ||
        document.webkitFullscreenElement ||
        document.mozFullScreenElement ||
        document.msFullscreenElement ||
        null
    );
}

async function requestBrowserFullscreen() {
    const el = shellRef.value || document.documentElement;
    if (!el || getFullscreenElement()) {
        isFullscreen.value = Boolean(getFullscreenElement());
        return true;
    }

    try {
        if (el.requestFullscreen) {
            try {
                await el.requestFullscreen({ navigationUI: 'hide' });
            } catch {
                await el.requestFullscreen();
            }
            isFullscreen.value = Boolean(getFullscreenElement());
            return true;
        }
        const vendorReq =
            el.webkitRequestFullscreen ||
            el.mozRequestFullScreen ||
            el.msRequestFullscreen;
        if (vendorReq) {
            await vendorReq.call(el);
            isFullscreen.value = Boolean(getFullscreenElement());
            return true;
        }
    } catch {
        // Browser menolak atau tidak mendukung fullscreen API
    }
    isFullscreen.value = Boolean(getFullscreenElement());
    return false;
}

async function exitBrowserFullscreen() {
    if (!getFullscreenElement()) {
        isFullscreen.value = false;
        return;
    }
    try {
        if (document.exitFullscreen) {
            await document.exitFullscreen();
        } else {
            const vendorExit =
                document.webkitExitFullscreen ||
                document.mozCancelFullScreen ||
                document.msExitFullscreen;
            if (vendorExit) {
                await vendorExit.call(document);
            }
        }
    } catch {
        // ignore
    }
    isFullscreen.value = Boolean(getFullscreenElement());
}

function enterPresentation() {
    if (props.document.points.length === 0) return;

    // Panggil requestFullscreen SEBELUM Vue mengubah state & meng-unmount tombol klik,
    // agar user gesture tetap valid di semua browser (Chrome/Safari/Firefox).
    void requestBrowserFullscreen();

    search.value = '';
    if (activeTab.value === 'all') {
        activeTab.value = props.document.points[0].id;
    }
    isPresenting.value = true;
}

async function exitPresentation() {
    isPresenting.value = false;
    await exitBrowserFullscreen();
}

function handleFullscreenChange() {
    isFullscreen.value = Boolean(getFullscreenElement());
    if (!isFullscreen.value && isPresenting.value) {
        if (lightbox.value || qrModal.open) {
            lightbox.value = null;
            qrModal.open = false;
            return;
        }
        isPresenting.value = false;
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

    if (event.key === 'Escape' && isPresenting.value) {
        exitPresentation();
        return;
    }

    if (event.key === 'ArrowRight' || event.key === 'PageDown' || (isPresenting.value && event.key === ' ')) {
        event.preventDefault();
        goNextPoint();
    } else if (event.key === 'ArrowLeft' || event.key === 'PageUp') {
        event.preventDefault();
        goPrevPoint();
    }
}

onMounted(() => {
    window.addEventListener('keydown', handleKeydown);
    document.addEventListener('fullscreenchange', handleFullscreenChange);
    document.addEventListener('webkitfullscreenchange', handleFullscreenChange);
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', handleKeydown);
    document.removeEventListener('fullscreenchange', handleFullscreenChange);
    document.removeEventListener('webkitfullscreenchange', handleFullscreenChange);
    void exitBrowserFullscreen();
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
                anchor: att,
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

function groupTotalCount(group) {
    return group.images.length + group.files.length;
}

function groupDirectUrl(group) {
    if (groupTotalCount(group) === 1) {
        return group.anchor.download_url;
    }
    return group.anchor.label_zip_url;
}

function openGroupQr(group) {
    const total = groupTotalCount(group);
    if (total === 1) {
        openFileQr(group.anchor);
        return;
    }
    qrModal.title = group.label;
    qrModal.subtitle = `${total} file dalam label ini — scan untuk membuka daftar atau unduh semua (.zip)`;
    qrModal.url = group.anchor.label_url;
    qrModal.directDownloadUrl = group.anchor.label_zip_url;
    qrModal.directLabel = `Unduh Semua (.zip)`;
    qrModal.open = true;
}

function groupGridColsClass(count) {
    if (count <= 1) return 'grid-cols-1';
    if (count === 2) return 'grid-cols-1 lg:grid-cols-2';
    return 'grid-cols-1 lg:grid-cols-3';
}

function resultCellClass(result) {
    if (result === 'YES') return 'bg-[#00b050] text-white';
    if (result === 'NO') return 'bg-rose-600 text-white';
    return 'bg-slate-500 text-white';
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
</script>

<template>
    <Head :title="`CTQ Document — ${document.model_name}`" />

    <div
        ref="shellRef"
        class="ctq-doc-shell flex flex-col bg-[#f4f7fb] text-slate-900"
        :class="
            isPresenting
                ? 'fixed inset-0 z-40 h-full w-full overflow-hidden'
                : isSingleSlideMode
                  ? 'relative min-h-screen lg:h-screen lg:overflow-hidden'
                  : 'relative min-h-screen'
        "
    >
        <!-- Top Brand Bar (disembunyikan saat Mode Presentasi) -->
        <header v-if="!isPresenting" class="flex-none border-b border-slate-200 bg-white print:border-b-2">
            <div class="flex w-full flex-wrap items-center justify-between gap-3 px-4 py-2.5 sm:px-6">
                <div class="flex items-center gap-3">
                    <Link
                        href="/ctq-documents"
                        class="flex size-8 items-center justify-center rounded-lg border border-slate-200 text-slate-600 transition hover:bg-slate-50 hover:text-slate-900 print:hidden"
                        title="Kembali ke daftar model"
                    >
                        <ArrowLeft class="size-4" />
                    </Link>
                    <div class="flex size-8 items-center justify-center rounded-lg bg-[#0d1f33] p-1">
                        <img
                            src="/images/ap-logo-white.png"
                            alt="Parkland"
                            class="size-full object-contain"
                        />
                    </div>
                    <div class="text-sm font-extrabold tracking-wide text-[#0d1f33] sm:text-base">
                        PT. PARKLAND WORLD INDONESIA
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 print:hidden">
                    <button
                        v-if="document.points.length > 0"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 shadow-sm transition hover:border-[#164b77]/40 hover:bg-slate-50 hover:text-[#164b77]"
                        @click="enterPresentation"
                    >
                        <Presentation class="size-3.5 text-[#164b77]" />
                        <span>Presentasi</span>
                    </button>

                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-[#0d1f33] px-3 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:bg-[#173657]"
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
            <div class="flex w-full flex-wrap items-center justify-between gap-x-6 gap-y-1.5 px-4 py-2 sm:px-6">
                <div class="flex flex-wrap items-center gap-x-6 gap-y-1">
                    <div class="flex items-center gap-2">
                        <span class="text-[10px] font-semibold uppercase tracking-wider text-sky-300/80">
                            MODEL
                        </span>
                        <span class="text-sm font-bold uppercase tracking-wide text-white">
                            {{ document.model_name }}
                        </span>
                    </div>

                    <div class="hidden h-4 w-px bg-white/20 sm:block" />

                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="text-[10px] font-semibold uppercase tracking-wider text-sky-300/80">
                            ARTICLE
                        </span>
                        <template v-if="document.articles && document.articles.length > 0">
                            <span
                                v-for="(art, idx) in document.articles"
                                :key="`${art}-${idx}`"
                                class="rounded-md bg-sky-400/15 px-2 py-0.5 font-mono text-xs font-semibold text-sky-100 ring-1 ring-sky-300/25"
                            >
                                {{ art }}
                            </span>
                        </template>
                        <span v-else class="font-mono text-xs font-semibold text-white/70">—</span>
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

                <!-- Presentation Mode Compact Controls -->
                <div v-if="isPresenting" class="flex shrink-0 items-center gap-2">
                    <span class="rounded-md bg-white/10 px-2.5 py-1 font-mono text-[11px] font-semibold text-sky-100 tabular-nums">
                        Point {{ activePointIndex + 1 }} / {{ document.points.length }}
                    </span>
                    <button
                        v-if="!isFullscreen"
                        type="button"
                        class="inline-flex items-center gap-1 rounded-md bg-sky-500/20 px-2.5 py-1 text-[11px] font-semibold text-sky-100 ring-1 ring-sky-300/30 transition hover:bg-sky-500/35"
                        title="Aktifkan Layar Penuh Browser"
                        @click="requestBrowserFullscreen"
                    >
                        <Maximize2 class="size-3.5" />
                        <span>Layar Penuh</span>
                    </button>
                    <button
                        type="button"
                        class="inline-flex items-center gap-1 rounded-md bg-white/10 px-2.5 py-1 text-[11px] font-semibold text-white transition hover:bg-white/20"
                        @click="openGlobalQr"
                    >
                        <QrCode class="size-3.5" />
                        <span>QR Global</span>
                    </button>
                    <button
                        type="button"
                        class="inline-flex items-center gap-1 rounded-md bg-rose-500/85 px-2.5 py-1 text-[11px] font-semibold text-white transition hover:bg-rose-500"
                        title="Keluar Mode Presentasi (Esc)"
                        @click="exitPresentation"
                    >
                        <Minimize2 class="size-3.5" />
                        <span>Keluar</span>
                    </button>
                </div>
            </div>
        </section>

        <!-- Filter & Point Navigation Bar (disembunyikan saat Mode Presentasi) -->
        <section v-if="!isPresenting" class="flex-none border-b border-slate-200 bg-white print:hidden">
            <div class="flex w-full flex-col gap-2 px-4 py-2 sm:px-6 lg:flex-row lg:items-center lg:justify-between">
                <div class="flex items-center gap-1.5 overflow-x-auto pb-0.5 lg:pb-0">
                    <button
                        v-for="point in document.points"
                        :key="point.id"
                        type="button"
                        class="max-w-[230px] shrink-0 truncate rounded-lg px-3 py-1.5 text-xs font-semibold transition"
                        :class="
                            activeTab === point.id && !search
                                ? 'bg-[#102a43] text-white shadow-sm'
                                : 'bg-slate-100 text-slate-600 hover:bg-slate-200/80 hover:text-slate-900'
                        "
                        @click="selectPoint(point.id)"
                    >
                        Point {{ point.point_number }}: {{ point.title }}
                    </button>

                    <button
                        type="button"
                        class="shrink-0 rounded-lg px-3 py-1.5 text-xs font-semibold transition"
                        :class="
                            activeTab === 'all' && !search
                                ? 'bg-[#102a43] text-white shadow-sm'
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
            class="relative w-full flex-1"
            :class="
                isPresenting
                    ? 'flex min-h-0 flex-col overflow-hidden px-4 py-3 sm:px-6'
                    : isSingleSlideMode
                      ? 'flex min-h-0 flex-col px-4 py-3 sm:px-6 lg:overflow-hidden'
                      : 'space-y-5 px-4 py-5 sm:px-6'
            "
        >
            <!-- Floating Prev / Next Slide Arrows in Presentation Mode -->
            <button
                v-if="isPresenting && document.points.length > 1 && activePointIndex > 0"
                type="button"
                class="fixed left-3 top-1/2 z-30 flex size-11 -translate-y-1/2 items-center justify-center rounded-full bg-[#0d1f33]/75 text-white opacity-40 shadow-lg backdrop-blur-sm transition hover:scale-105 hover:bg-[#0d1f33] hover:opacity-100"
                title="Slide sebelumnya (←)"
                @click="goPrevPoint"
            >
                <ChevronLeft class="size-6" />
            </button>
            <button
                v-if="isPresenting && document.points.length > 1 && activePointIndex < document.points.length - 1"
                type="button"
                class="fixed right-3 top-1/2 z-30 flex size-11 -translate-y-1/2 items-center justify-center rounded-full bg-[#0d1f33]/75 text-white opacity-40 shadow-lg backdrop-blur-sm transition hover:scale-105 hover:bg-[#0d1f33] hover:opacity-100"
                title="Slide berikutnya (→)"
                @click="goNextPoint"
            >
                <ChevronRight class="size-6" />
            </button>

            <div
                v-if="filteredPoints.length === 0"
                class="flex flex-1 items-center justify-center rounded-2xl border border-dashed border-slate-300 bg-white p-12 text-center text-sm text-slate-500"
            >
                Tidak ada Assessment Point yang cocok dengan filter pencarian.
            </div>

            <Transition v-else-if="isSingleSlideMode" :name="slideTransition" mode="out-in">
                <article
                    v-if="filteredPoints[0]"
                    :key="filteredPoints[0].id"
                    class="ctq-point-card flex min-h-0 flex-1 flex-col overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200/90"
                >
                    <!-- Point Header Table (NO | ASSESSMENT POINT | RESULT — aligned with reference) -->
                    <div class="flex-none border-b border-slate-200">
                        <div
                            class="grid grid-cols-[64px_1fr_132px] divide-x divide-white/25 bg-[#164b77] text-center font-bold uppercase tracking-wider text-white sm:grid-cols-[80px_1fr_160px]"
                            :class="isPresenting ? 'text-sm' : 'text-xs'"
                        >
                            <div class="py-1.5">NO</div>
                            <div class="py-1.5">ASSESSMENT POINT</div>
                            <div class="py-1.5">RESULT</div>
                        </div>

                        <div class="grid grid-cols-[64px_1fr_132px] divide-x divide-white bg-slate-100/90 sm:grid-cols-[80px_1fr_160px]">
                            <div
                                class="flex items-center justify-center bg-slate-200/75 px-2 py-2 font-bold text-[#0f2942] tabular-nums"
                                :class="isPresenting ? 'text-2xl' : 'text-lg'"
                            >
                                {{ filteredPoints[0].point_number }}
                            </div>

                            <div class="px-4 text-left" :class="isPresenting ? 'py-2.5' : 'py-2'">
                                <h2
                                    class="font-bold leading-tight text-[#0f2942]"
                                    :class="isPresenting ? 'text-lg sm:text-xl' : 'text-sm sm:text-base'"
                                >
                                    {{ filteredPoints[0].title }}
                                </h2>
                                <p
                                    v-if="filteredPoints[0].criteria"
                                    class="mt-0.5 whitespace-pre-line leading-snug text-[#1e3a5f]"
                                    :class="isPresenting ? 'text-sm sm:text-base' : 'text-xs sm:text-sm'"
                                >
                                    {{ filteredPoints[0].criteria }}
                                </p>
                            </div>

                            <div
                                class="flex items-center justify-center px-3 py-2 text-center font-extrabold tracking-wide"
                                :class="[
                                    resultCellClass(filteredPoints[0].result),
                                    isPresenting ? 'text-2xl sm:text-3xl' : 'text-lg sm:text-xl',
                                ]"
                            >
                                {{ filteredPoints[0].result }}
                            </div>
                        </div>
                    </div>

                    <!-- Point Body -->
                    <div class="flex min-h-0 flex-1 flex-col gap-3 overflow-y-auto p-4">
                        <div class="flex flex-none flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2 text-[11px] font-bold uppercase tracking-wider text-[#164b77]">
                                <span class="size-2 rounded-full bg-sky-500" />
                                <Paperclip class="size-3.5" />
                                <span>DOCUMENT ATTACHMENTS &amp; VERIFICATION ARTIFACTS</span>
                            </div>
                            <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold text-slate-600 tabular-nums">
                                {{ filteredPoints[0].attachments.length }} Attachment{{ filteredPoints[0].attachments.length === 1 ? '' : 's' }} Recorded
                            </span>
                        </div>

                        <div
                            v-if="filteredPoints[0].attachments.length === 0"
                            class="flex flex-1 items-center justify-center rounded-xl border border-dashed border-slate-200 bg-slate-50/70 p-8 text-center text-xs text-slate-500"
                        >
                            Belum ada dokumen yang diunggah untuk Assessment Point ini.
                        </div>

                        <div
                            v-else
                            class="grid min-h-0 flex-1 gap-4"
                            :class="groupGridColsClass(groupAttachments(filteredPoints[0]).length)"
                        >
                            <div
                                v-for="group in groupAttachments(filteredPoints[0])"
                                :key="group.key"
                                class="flex min-h-0 flex-col overflow-hidden rounded-xl border border-slate-200 bg-slate-50/40"
                            >
                                <div class="flex flex-none flex-wrap items-center justify-between gap-2 border-b border-slate-200 bg-white px-3.5 py-2">
                                    <div class="min-w-0 flex-1">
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
                                            <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-600 tabular-nums">
                                                {{ groupTotalCount(group) }} File
                                            </span>
                                        </div>
                                        <p v-if="group.description" class="mt-0.5 truncate text-[11px] text-slate-500">
                                            {{ group.description }}
                                        </p>
                                    </div>

                                    <div class="flex shrink-0 items-center gap-1.5 print:hidden">
                                        <button
                                            type="button"
                                            class="inline-flex items-center gap-1 rounded-md border border-sky-200 bg-sky-50 px-2.5 py-1 text-[11px] font-semibold text-[#164b77] transition hover:bg-sky-100"
                                            @click="openGroupQr(group)"
                                        >
                                            <QrCode class="size-3.5" />
                                            <span>Scan QR</span>
                                        </button>
                                        <a
                                            :href="groupDirectUrl(group)"
                                            target="_blank"
                                            rel="noopener"
                                            class="inline-flex items-center gap-1 rounded-md bg-[#0d1f33] px-2.5 py-1 text-[11px] font-semibold text-white transition hover:bg-[#193d60]"
                                        >
                                            <Download class="size-3" />
                                            <span>{{ groupTotalCount(group) > 1 ? 'Unduh ZIP' : 'Direct' }}</span>
                                        </a>
                                    </div>
                                </div>

                                <div class="flex min-h-0 flex-1 flex-col gap-2.5 overflow-y-auto p-3">
                                    <div
                                        v-if="group.images.length > 0"
                                        class="grid min-h-[180px] flex-1 auto-rows-fr gap-2.5"
                                        :class="group.images.length > 1 ? 'grid-cols-1 sm:grid-cols-2' : 'grid-cols-1'"
                                    >
                                        <div
                                            v-for="img in group.images"
                                            :key="img.id"
                                            class="group relative flex h-full min-h-[200px] flex-col overflow-hidden rounded-xl border border-slate-200 bg-white transition hover:border-sky-300"
                                        >
                                            <div
                                                class="flex min-h-0 flex-1 cursor-zoom-in items-center justify-center overflow-hidden p-1.5"
                                                :title="`Klik untuk perbesar — ${img.original_name}`"
                                                @click="lightbox = img"
                                            >
                                                <img
                                                    :src="img.preview_url"
                                                    :alt="img.original_name"
                                                    class="h-full w-full object-contain transition duration-300 group-hover:scale-[1.02]"
                                                />
                                            </div>
                                            <div class="flex flex-none items-center justify-between gap-2 border-t border-slate-100 bg-slate-50/70 px-3 py-1.5">
                                                <div class="min-w-0">
                                                    <p class="truncate text-xs font-semibold text-slate-800">
                                                        {{ img.original_name }}
                                                    </p>
                                                    <p class="text-[10px] font-medium text-slate-500">
                                                        {{ img.label }} &middot; {{ img.extension }} &middot; {{ img.human_size }}
                                                    </p>
                                                </div>
                                                <a
                                                    :href="img.download_url"
                                                    target="_blank"
                                                    rel="noopener"
                                                    class="shrink-0 rounded-md p-1 text-slate-400 transition hover:bg-white hover:text-[#164b77]"
                                                    :title="`Unduh ${img.original_name}`"
                                                    @click.stop
                                                >
                                                    <Download class="size-3.5" />
                                                </a>
                                            </div>
                                        </div>
                                    </div>

                                    <div
                                        v-if="group.files.length > 0"
                                        class="grid flex-none gap-2"
                                        :class="group.files.length > 1 ? 'grid-cols-1 sm:grid-cols-2' : 'grid-cols-1'"
                                    >
                                        <a
                                            v-for="docFile in group.files"
                                            :key="docFile.id"
                                            :href="docFile.download_url"
                                            target="_blank"
                                            rel="noopener"
                                            class="group flex items-center justify-between gap-2.5 rounded-xl border bg-white px-3 py-2.5 shadow-sm transition hover:bg-slate-50/70"
                                            :class="extAccentClass(docFile.extension)"
                                            :title="`Unduh ${docFile.original_name}`"
                                        >
                                            <div class="flex min-w-0 items-center gap-2">
                                                <div class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-slate-100">
                                                    <FileSpreadsheet
                                                        v-if="['XLSX', 'XLS', 'CSV'].includes(docFile.extension)"
                                                        class="size-4 text-emerald-600"
                                                    />
                                                    <FileText v-else class="size-4 text-rose-500" />
                                                </div>
                                                <div class="min-w-0">
                                                    <div class="truncate font-mono text-xs font-semibold text-slate-900 group-hover:text-[#164b77]">
                                                        {{ docFile.original_name }}
                                                    </div>
                                                    <div class="text-[10px] font-medium" :class="extPillClass(docFile.extension)">
                                                        {{ docFile.extension }} &middot; {{ docFile.human_size }}
                                                    </div>
                                                </div>
                                            </div>
                                            <Download class="size-3.5 shrink-0 text-slate-400 transition group-hover:text-[#164b77]" />
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </article>
            </Transition>

            <template v-else>
            <article
                v-for="point in filteredPoints"
                :key="point.id"
                class="ctq-point-card flex flex-col overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200/90"
            >
                <!-- Point Header Table (NO | ASSESSMENT POINT | RESULT — aligned with reference) -->
                <div class="flex-none border-b border-slate-200">
                    <!-- Table Header Row -->
                    <div class="grid grid-cols-[64px_1fr_132px] divide-x divide-white/25 bg-[#164b77] text-center text-xs font-bold uppercase tracking-wider text-white sm:grid-cols-[80px_1fr_160px]">
                        <div class="py-1.5">NO</div>
                        <div class="py-1.5">ASSESSMENT POINT</div>
                        <div class="py-1.5">RESULT</div>
                    </div>

                    <!-- Table Body Row -->
                    <div class="grid grid-cols-[64px_1fr_132px] divide-x divide-white bg-slate-100/90 sm:grid-cols-[80px_1fr_160px]">
                        <div class="flex items-center justify-center bg-slate-200/75 px-2 py-2 text-lg font-bold text-[#0f2942] tabular-nums">
                            {{ point.point_number }}
                        </div>

                        <div class="px-4 py-2 text-left">
                            <h2 class="text-sm font-bold leading-tight text-[#0f2942] sm:text-base">
                                {{ point.title }}
                            </h2>
                            <p
                                v-if="point.criteria"
                                class="mt-0 whitespace-pre-line text-xs leading-snug text-[#1e3a5f] sm:text-sm"
                            >
                                {{ point.criteria }}
                            </p>
                        </div>

                        <div
                            class="flex items-center justify-center px-3 py-2 text-center text-lg font-extrabold tracking-wide sm:text-xl"
                            :class="resultCellClass(point.result)"
                        >
                            {{ point.result }}
                        </div>
                    </div>
                </div>

                <!-- Point Body (scales cleanly inside remaining viewport height) -->
                <div
                    class="flex flex-col gap-3 p-4"
                    :class="isSingleSlideMode ? 'min-h-0 flex-1 overflow-y-auto' : 'p-5 sm:p-6'"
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
                            <!-- Label Header with Per-Label QR & Direct Download -->
                            <div class="flex flex-none flex-wrap items-center justify-between gap-2 border-b border-slate-200 bg-white px-3.5 py-2">
                                <div class="min-w-0 flex-1">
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
                                        <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-600 tabular-nums">
                                            {{ groupTotalCount(group) }} File
                                        </span>
                                    </div>
                                    <p v-if="group.description" class="mt-0.5 truncate text-[11px] text-slate-500">
                                        {{ group.description }}
                                    </p>
                                </div>

                                <div class="flex shrink-0 items-center gap-1.5 print:hidden">
                                    <button
                                        type="button"
                                        class="inline-flex items-center gap-1 rounded-md border border-sky-200 bg-sky-50 px-2.5 py-1 text-[11px] font-semibold text-[#164b77] transition hover:bg-sky-100"
                                        @click="openGroupQr(group)"
                                    >
                                        <QrCode class="size-3.5" />
                                        <span>Scan QR</span>
                                    </button>
                                    <a
                                        :href="groupDirectUrl(group)"
                                        target="_blank"
                                        rel="noopener"
                                        class="inline-flex items-center gap-1 rounded-md bg-[#0d1f33] px-2.5 py-1 text-[11px] font-semibold text-white transition hover:bg-[#193d60]"
                                    >
                                        <Download class="size-3" />
                                        <span>{{ groupTotalCount(group) > 1 ? 'Unduh ZIP' : 'Direct' }}</span>
                                    </a>
                                </div>
                            </div>

                            <!-- Group Content -->
                            <div
                                class="flex flex-col gap-2.5 p-3"
                                :class="isSingleSlideMode ? 'min-h-0 flex-1 overflow-y-auto' : ''"
                            >
                                <!-- Images in this Label (full-bleed clean preview, click for Lightbox) -->
                                <div
                                    v-if="group.images.length > 0"
                                    class="grid gap-2.5"
                                    :class="[
                                        group.images.length > 1 ? 'grid-cols-1 sm:grid-cols-2' : 'grid-cols-1',
                                        isSingleSlideMode ? 'min-h-[180px] flex-1 auto-rows-fr' : '',
                                    ]"
                                >
                                    <div
                                        v-for="img in group.images"
                                        :key="img.id"
                                        class="group relative flex flex-col overflow-hidden rounded-xl border border-slate-200 bg-white transition hover:border-sky-300"
                                        :class="isSingleSlideMode ? 'h-full min-h-[200px]' : ''"
                                    >
                                        <div
                                            class="flex cursor-zoom-in items-center justify-center overflow-hidden p-1.5"
                                            :class="isSingleSlideMode ? 'min-h-0 flex-1' : 'aspect-[16/10]'"
                                            :title="`Klik untuk perbesar — ${img.original_name}`"
                                            @click="lightbox = img"
                                        >
                                            <img
                                                :src="img.preview_url"
                                                :alt="img.original_name"
                                                class="h-full w-full object-contain transition duration-300 group-hover:scale-[1.02]"
                                            />
                                        </div>
                                        <div class="flex flex-none items-center justify-between gap-2 border-t border-slate-100 bg-slate-50/70 px-3 py-1.5">
                                            <div class="min-w-0">
                                                <p class="truncate text-xs font-semibold text-slate-800">
                                                    {{ img.original_name }}
                                                </p>
                                                <p class="text-[10px] font-medium text-slate-500">
                                                    {{ img.label }} &middot; {{ img.extension }} &middot; {{ img.human_size }}
                                                </p>
                                            </div>
                                            <a
                                                :href="img.download_url"
                                                target="_blank"
                                                rel="noopener"
                                                class="shrink-0 rounded-md p-1 text-slate-400 transition hover:bg-white hover:text-[#164b77]"
                                                :title="`Unduh ${img.original_name}`"
                                                @click.stop
                                            >
                                                <Download class="size-3.5" />
                                            </a>
                                        </div>
                                    </div>
                                </div>

                                <!-- Document Files in this Label (compact clickable direct-download cards) -->
                                <div
                                    v-if="group.files.length > 0"
                                    class="grid flex-none gap-2"
                                    :class="group.files.length > 1 ? 'grid-cols-1 sm:grid-cols-2' : 'grid-cols-1'"
                                >
                                    <a
                                        v-for="docFile in group.files"
                                        :key="docFile.id"
                                        :href="docFile.download_url"
                                        target="_blank"
                                        rel="noopener"
                                        class="group flex items-center justify-between gap-2.5 rounded-xl border bg-white px-3 py-2.5 shadow-2xs transition hover:bg-slate-50/70"
                                        :class="extAccentClass(docFile.extension)"
                                        :title="`Unduh ${docFile.original_name}`"
                                    >
                                        <div class="flex min-w-0 items-center gap-2">
                                            <div class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-slate-100">
                                                <FileSpreadsheet
                                                    v-if="['XLSX', 'XLS', 'CSV'].includes(docFile.extension)"
                                                    class="size-4 text-emerald-600"
                                                />
                                                <FileText v-else class="size-4 text-rose-500" />
                                            </div>
                                            <div class="min-w-0">
                                                <div class="truncate font-mono text-xs font-semibold text-slate-900 group-hover:text-[#164b77]">
                                                    {{ docFile.original_name }}
                                                </div>
                                                <div class="text-[10px] font-medium" :class="extPillClass(docFile.extension)">
                                                    {{ docFile.extension }} &middot; {{ docFile.human_size }}
                                                </div>
                                            </div>
                                        </div>
                                        <Download class="size-3.5 shrink-0 text-slate-400 transition group-hover:text-[#164b77]" />
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </article>
            </template>
        </main>

        <!-- Footer (Parkland centered dark bar + slide dots in presentation mode) -->
        <footer class="flex-none bg-[#2b2d2f] text-white">
            <div class="relative flex w-full items-center justify-center gap-3 px-4 py-2.5">
                <img
                    src="/images/ap-logo-white.png"
                    alt="Parkland"
                    class="h-5 w-auto object-contain"
                />
                <span class="text-xs font-bold uppercase tracking-[0.45em] text-white">
                    PARKLAND
                </span>

                <div
                    v-if="isPresenting && document.points.length > 1"
                    class="absolute right-4 flex items-center gap-1.5"
                >
                    <button
                        v-for="point in document.points"
                        :key="point.id"
                        type="button"
                        class="h-2 rounded-full transition-all"
                        :class="
                            activeTab === point.id
                                ? 'w-6 bg-sky-400'
                                : 'w-2 bg-white/30 hover:bg-white/60'
                        "
                        :title="`Point ${point.point_number}: ${point.title}`"
                        @click="selectPoint(point.id)"
                    />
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
            :teleport-to="isFullscreen && shellRef ? shellRef : 'body'"
        />

        <!-- Image Lightbox -->
        <Teleport :to="isFullscreen && shellRef ? shellRef : 'body'">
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
.slide-next-enter-active,
.slide-next-leave-active,
.slide-prev-enter-active,
.slide-prev-leave-active {
    transition: all 0.22s ease-out;
}
.slide-next-enter-from {
    opacity: 0;
    transform: translateX(24px);
}
.slide-next-leave-to {
    opacity: 0;
    transform: translateX(-24px);
}
.slide-prev-enter-from {
    opacity: 0;
    transform: translateX(-24px);
}
.slide-prev-leave-to {
    opacity: 0;
    transform: translateX(24px);
}

.ctq-doc-shell:fullscreen,
.ctq-doc-shell:-webkit-full-screen {
    width: 100% !important;
    height: 100% !important;
    max-width: none !important;
    max-height: none !important;
    background-color: #f4f7fb;
}

.ctq-doc-shell::backdrop {
    background-color: #0d1f33;
}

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
