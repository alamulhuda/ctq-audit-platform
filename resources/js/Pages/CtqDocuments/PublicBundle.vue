<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import {
    Archive,
    Download,
    FileSpreadsheet,
    FileText,
    Paperclip,
    X,
} from 'lucide-vue-next';

const props = defineProps({
    document: { type: Object, required: true },
});

const activePointId = ref('all');
const lightbox = ref(null);

const visiblePoints = computed(() => {
    if (activePointId.value === 'all') {
        return props.document.points;
    }
    return props.document.points.filter((p) => p.id === activePointId.value);
});

function statusBadgeClass(status) {
    if (status === 'PASSED') return 'bg-emerald-500/20 text-emerald-200 ring-emerald-400/40';
    if (status === 'FAILED') return 'bg-rose-500/20 text-rose-200 ring-rose-400/40';
    return 'bg-amber-500/20 text-amber-200 ring-amber-400/40';
}

function resultBadgeClass(result) {
    if (result === 'YES') return 'bg-emerald-500 text-white';
    if (result === 'NO') return 'bg-rose-500 text-white';
    return 'bg-slate-500 text-white';
}

function groupAttachmentsByLabel(attachments) {
    const map = new Map();
    for (const att of attachments || []) {
        const key = (att.label || 'Dokumen').trim().toLowerCase();
        if (!map.has(key)) {
            map.set(key, {
                key,
                label: att.label || 'Dokumen',
                document_code: att.document_code || null,
                description: att.description || null,
                label_zip_url: att.label_zip_url || null,
                images: [],
                files: [],
            });
        }
        const group = map.get(key);
        if (!group.document_code && att.document_code) group.document_code = att.document_code;
        if (!group.description && att.description) group.description = att.description;
        if (!group.label_zip_url && att.label_zip_url) group.label_zip_url = att.label_zip_url;
        if (att.is_image && att.preview_url) {
            group.images.push(att);
        } else {
            group.files.push(att);
        }
    }
    return Array.from(map.values());
}

function groupTotalCount(group) {
    return group.images.length + group.files.length;
}

function groupDownloadUrl(group) {
    if (groupTotalCount(group) > 1 && group.label_zip_url) {
        return group.label_zip_url;
    }
    const single = group.files[0] || group.images[0];
    return single?.download_url || '#';
}

function handleKeydown(event) {
    if (event.key === 'Escape' && lightbox.value) {
        lightbox.value = null;
    }
}

onMounted(() => {
    window.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
    <Head :title="`CTQ Document — ${document.model_name}`" />

    <div class="flex min-h-screen flex-col bg-slate-50 text-slate-900">
        <!-- Header (Responsif Mobile & Desktop) -->
        <header class="bg-[#0d1f33] text-white shadow-sm">
            <div class="mx-auto flex max-w-5xl flex-col gap-4 px-4 py-5 sm:px-6 lg:flex-row lg:items-center lg:justify-between">
                <div class="min-w-0">
                    <div class="flex items-center gap-2 text-[11px] font-semibold uppercase tracking-wider text-sky-300">
                        <img
                            src="/images/ap-logo-white.png"
                            alt="Parkland"
                            class="h-4 w-auto shrink-0 object-contain"
                        />
                        <span class="truncate">PT. PARKLAND WORLD INDONESIA</span>
                        <span class="text-white/40">&middot;</span>
                        <span class="shrink-0">CTQ DOCUMENT</span>
                    </div>

                    <div class="mt-1.5 flex flex-wrap items-center gap-2">
                        <h1 class="break-words text-lg font-extrabold uppercase leading-tight tracking-tight sm:text-2xl">
                            {{ document.model_name }}
                        </h1>
                        <span
                            v-if="document.overall_status"
                            class="shrink-0 rounded-full px-2.5 py-0.5 text-[10px] font-bold tracking-wide ring-1"
                            :class="statusBadgeClass(document.overall_status)"
                        >
                            {{ document.overall_status }}
                        </span>
                    </div>

                    <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-300">
                        <span>
                            Article:
                            <strong class="font-mono text-white">{{ document.article_label }}</strong>
                        </span>
                        <span>
                            Season:
                            <strong class="text-white">{{ document.development_season }}</strong>
                        </span>
                        <span>
                            Audit ID:
                            <strong class="font-mono text-white">{{ document.audit_reference_id }}</strong>
                        </span>
                    </div>
                </div>

                <!-- Download All ZIP CTA -->
                <div class="shrink-0">
                    <a
                        :href="document.zip_url"
                        class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-500 px-4 py-3 text-sm font-bold text-white shadow-sm transition hover:bg-emerald-600 lg:w-auto lg:px-5"
                    >
                        <Archive class="size-4 shrink-0" />
                        <span>Unduh Semua Dokumen (.zip) &mdash; {{ document.total_files }} File</span>
                    </a>
                </div>
            </div>
        </header>

        <!-- Point Filter Pills (tampil jika lebih dari 1 point) -->
        <div
            v-if="document.points.length > 1"
            class="sticky top-0 z-10 border-b border-slate-200 bg-white/95 backdrop-blur"
        >
            <div class="mx-auto flex max-w-5xl items-center gap-2 overflow-x-auto px-4 py-2.5 sm:px-6">
                <button
                    type="button"
                    class="shrink-0 rounded-full px-3.5 py-1.5 text-xs font-semibold transition"
                    :class="
                        activePointId === 'all'
                            ? 'bg-[#0d1f33] text-white shadow-xs'
                            : 'bg-slate-100 text-slate-600 hover:bg-slate-200'
                    "
                    @click="activePointId = 'all'"
                >
                    Semua Poin ({{ document.points.length }})
                </button>
                <button
                    v-for="point in document.points"
                    :key="point.id"
                    type="button"
                    class="max-w-[240px] shrink-0 truncate rounded-full px-3.5 py-1.5 text-xs font-semibold transition sm:max-w-none"
                    :class="
                        activePointId === point.id
                            ? 'bg-[#0d1f33] text-white shadow-xs'
                            : 'bg-slate-100 text-slate-600 hover:bg-slate-200'
                    "
                    @click="activePointId = point.id"
                >
                    Point {{ point.point_number }}: {{ point.title }}
                </button>
            </div>
        </div>

        <!-- Daftar Assessment Point & Dokumen -->
        <main class="mx-auto w-full max-w-5xl flex-1 space-y-5 px-4 py-5 sm:px-6 sm:py-6">
            <div
                v-if="document.points.length === 0"
                class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-500"
            >
                Belum ada poin assessment atau dokumen yang tersedia untuk model ini.
            </div>

            <article
                v-for="point in visiblePoints"
                :key="point.id"
                class="overflow-hidden rounded-2xl bg-white shadow-xs ring-1 ring-slate-200"
            >
                <!-- Header Poin Assessment -->
                <div class="flex items-start justify-between gap-3 bg-[#164b77] px-4 py-3.5 text-white sm:px-5">
                    <div class="min-w-0">
                        <div class="text-[10px] font-bold uppercase tracking-wider text-sky-200">
                            POINT {{ String(point.point_number).padStart(2, '0') }} &middot; ASSESSMENT POINT
                        </div>
                        <h2 class="mt-0.5 break-words text-[15px] font-bold leading-snug sm:text-lg">
                            {{ point.title }}
                        </h2>
                    </div>
                    <span
                        class="shrink-0 rounded-lg px-3 py-1 text-xs font-extrabold uppercase tracking-wide shadow-2xs"
                        :class="resultBadgeClass(point.result)"
                    >
                        {{ point.result }}
                    </span>
                </div>

                <!-- Keterangan Poin & Isi Assessment -->
                <div
                    v-if="point.criteria"
                    class="border-b border-slate-200/80 bg-slate-50/80 px-4 py-3.5 sm:px-5"
                >
                    <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">
                        Keterangan &amp; Isi Assessment
                    </div>
                    <p class="mt-1 whitespace-pre-line text-sm leading-relaxed text-slate-700">
                        {{ point.criteria }}
                    </p>
                </div>

                <!-- Lampiran File -->
                <div class="p-4 sm:p-5">
                    <div class="mb-3 flex items-center justify-between gap-2">
                        <div class="flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                            <Paperclip class="size-3.5 text-sky-600" />
                            <span>Lampiran Dokumen &amp; Bukti</span>
                        </div>
                        <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold text-slate-600 tabular-nums">
                            {{ point.attachments.length }} File
                        </span>
                    </div>

                    <div
                        v-if="point.attachments.length === 0"
                        class="rounded-xl border border-dashed border-slate-200 bg-slate-50/50 p-6 text-center text-xs text-slate-400"
                    >
                        Tidak ada file lampiran pada poin ini.
                    </div>

                    <div v-else class="space-y-4">
                        <div
                            v-for="group in groupAttachmentsByLabel(point.attachments)"
                            :key="group.key"
                            class="overflow-hidden rounded-xl border border-slate-200 bg-white"
                        >
                            <!-- Header Grup Label -->
                            <div class="flex flex-col gap-3 border-b border-slate-100 bg-slate-50/80 px-3.5 py-3 sm:flex-row sm:items-start sm:justify-between">
                                <div class="min-w-0 flex-1 space-y-1.5">
                                    <h3 class="break-words text-sm font-bold leading-snug text-slate-900">
                                        {{ group.label }}
                                    </h3>
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="inline-flex shrink-0 items-center rounded-md bg-slate-200/70 px-2 py-0.5 text-[11px] font-semibold text-slate-600 tabular-nums">
                                            {{ groupTotalCount(group) }} File
                                        </span>
                                    </div>
                                    <p v-if="group.description" class="break-words text-xs leading-relaxed text-slate-500">
                                        {{ group.description }}
                                    </p>
                                </div>

                                <a
                                    :href="groupDownloadUrl(group)"
                                    class="inline-flex w-full shrink-0 items-center justify-center gap-1.5 rounded-lg bg-[#0d1f33] px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-[#193d60] sm:w-auto sm:py-1.5"
                                >
                                    <Download class="size-3.5 shrink-0" />
                                    <span>{{ groupTotalCount(group) > 1 ? 'Unduh ZIP' : 'Unduh' }}</span>
                                </a>
                            </div>

                            <!-- Isi Grup: Gambar + File Dokumen -->
                            <div class="space-y-3 p-3.5">
                                <!-- Grid Gambar (klik untuk perbesar, tombol unduh langsung) -->
                                <div
                                    v-if="group.images.length > 0"
                                    class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3"
                                >
                                    <div
                                        v-for="img in group.images"
                                        :key="img.id"
                                        class="group overflow-hidden rounded-xl border border-slate-200 bg-white transition hover:border-sky-300"
                                    >
                                        <button
                                            type="button"
                                            class="flex aspect-[16/10] w-full cursor-zoom-in items-center justify-center overflow-hidden bg-slate-50 p-1.5"
                                            :title="`Perbesar ${img.original_name}`"
                                            @click="lightbox = img"
                                        >
                                            <img
                                                :src="img.preview_url"
                                                :alt="img.original_name"
                                                loading="lazy"
                                                decoding="async"
                                                class="h-full w-full object-contain transition duration-300 group-hover:scale-[1.02]"
                                            />
                                        </button>
                                        <div class="flex items-center justify-between gap-2.5 border-t border-slate-100 px-3 py-2">
                                            <div class="min-w-0 flex-1">
                                                <div class="line-clamp-2 break-words text-xs font-medium leading-snug text-slate-700">
                                                    {{ img.original_name }}
                                                </div>
                                                <div class="mt-0.5 text-[10px] text-slate-400">
                                                    {{ img.extension }} &middot; {{ img.human_size }}
                                                </div>
                                            </div>
                                            <a
                                                :href="img.download_url"
                                                class="inline-flex shrink-0 items-center gap-1 rounded-md border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-700 transition hover:border-[#164b77] hover:text-[#164b77]"
                                            >
                                                <Download class="size-3" />
                                                <span>Unduh</span>
                                            </a>
                                        </div>
                                    </div>
                                </div>

                                <!-- Daftar File Non-Gambar -->
                                <div
                                    v-if="group.files.length > 0"
                                    class="grid grid-cols-1 gap-2.5 sm:grid-cols-2"
                                >
                                    <div
                                        v-for="docFile in group.files"
                                        :key="docFile.id"
                                        class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50/50 px-3.5 py-2.5"
                                    >
                                        <div class="flex min-w-0 flex-1 items-center gap-2.5">
                                            <div class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-white shadow-2xs ring-1 ring-slate-200/80">
                                                <FileSpreadsheet
                                                    v-if="['XLSX', 'XLS', 'CSV'].includes(docFile.extension)"
                                                    class="size-4 text-emerald-600"
                                                />
                                                <FileText v-else class="size-4 text-rose-500" />
                                            </div>
                                            <div class="min-w-0 flex-1">
                                                <div class="line-clamp-2 break-words font-mono text-xs font-semibold leading-snug text-slate-900">
                                                    {{ docFile.original_name }}
                                                </div>
                                                <div class="mt-0.5 text-[11px] text-slate-500">
                                                    {{ docFile.extension }} &middot; {{ docFile.human_size }}
                                                </div>
                                            </div>
                                        </div>

                                        <a
                                            :href="docFile.download_url"
                                            class="inline-flex shrink-0 items-center gap-1 rounded-lg bg-[#0d1f33] px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-[#193d60]"
                                        >
                                            <Download class="size-3.5" />
                                            <span>Unduh</span>
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </article>
        </main>

        <!-- Footer -->
        <footer class="flex-none bg-[#2b2d2f] text-white">
            <div class="flex w-full items-center justify-center gap-3 px-4 py-3">
                <img
                    src="/images/ap-logo-white.png"
                    alt="Parkland"
                    class="h-5 w-auto object-contain"
                />
                <span class="text-xs font-bold uppercase tracking-[0.45em] text-white">
                    PARKLAND
                </span>
            </div>
        </footer>

        <!-- Lightbox Preview Gambar -->
        <Teleport to="body">
            <div
                v-if="lightbox"
                class="fixed inset-0 z-50 flex flex-col items-center justify-center bg-slate-950/85 p-4 backdrop-blur-xs"
                @click.self="lightbox = null"
            >
                <div class="mb-3 flex w-full max-w-4xl items-center justify-between gap-3 text-white">
                    <div class="min-w-0">
                        <div class="truncate text-sm font-semibold">{{ lightbox.original_name }}</div>
                        <div class="text-xs text-slate-300">
                            {{ lightbox.label }} &middot; {{ lightbox.extension }} &middot; {{ lightbox.human_size }}
                        </div>
                    </div>
                    <div class="flex shrink-0 items-center gap-2">
                        <a
                            :href="lightbox.download_url"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-500 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-emerald-600"
                        >
                            <Download class="size-3.5" />
                            <span>Unduh</span>
                        </a>
                        <button
                            type="button"
                            class="rounded-lg bg-white/10 p-1.5 text-white transition hover:bg-white/20"
                            @click="lightbox = null"
                        >
                            <X class="size-5" />
                        </button>
                    </div>
                </div>

                <div class="flex max-h-[82vh] w-full max-w-4xl items-center justify-center overflow-hidden rounded-2xl bg-white p-2 shadow-2xl">
                    <img
                        :src="lightbox.preview_url"
                        :alt="lightbox.original_name"
                        class="max-h-[78vh] w-auto object-contain"
                    />
                </div>
            </div>
        </Teleport>
    </div>
</template>
