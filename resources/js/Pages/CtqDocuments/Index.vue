<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { FolderOpen, QrCode, Search } from 'lucide-vue-next';
import QRCode from 'qrcode';
import QrCodeModal from '@/Components/CtqDocument/QrCodeModal.vue';
import ModelImage from '@/Components/Dashboard/ModelImage.vue';
import UserProfileBadge from '@/Components/UserProfileBadge.vue';

const props = defineProps({
    documents: { type: Array, required: true },
});

const page = usePage();
const user = computed(() => page.props.auth?.user);
const search = ref('');
const now = ref(new Date());
let clockTimer = null;

const qrMap = reactive({});
const qrModal = reactive({
    open: false,
    title: '',
    subtitle: '',
    url: '',
    directDownloadUrl: '',
});

async function generateQrCodes(docs) {
    for (const doc of docs) {
        if (!doc.public_url || qrMap[doc.id]) continue;
        try {
            qrMap[doc.id] = await QRCode.toDataURL(doc.public_url, {
                width: 144,
                margin: 1,
                color: {
                    dark: '#0d1f33',
                    light: '#ffffff',
                },
            });
        } catch {
            // abaikan gagal render QR
        }
    }
}

watch(
    () => props.documents,
    (docs) => {
        generateQrCodes(docs || []);
    },
    { immediate: true },
);

function openQr(doc) {
    qrModal.title = `QR Dokumen — ${doc.model_name}`;
    qrModal.subtitle = 'Scan untuk lihat seluruh poin assessment & unduh semua file tanpa login';
    qrModal.url = doc.public_url || '';
    qrModal.directDownloadUrl = doc.zip_url || '';
    qrModal.open = true;
}

const clockLabel = computed(() =>
    now.value.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }),
);
const dateLabel = computed(() =>
    now.value.toLocaleDateString('id-ID', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    }),
);

onMounted(() => {
    clockTimer = setInterval(() => {
        now.value = new Date();
    }, 30000);
});

onBeforeUnmount(() => {
    clearInterval(clockTimer);
});

const filteredDocuments = computed(() => {
    const q = search.value.trim().toLowerCase();
    if (!q) return props.documents;
    return props.documents.filter(
        (doc) =>
            doc.model_name.toLowerCase().includes(q) ||
            (doc.development_season || '').toLowerCase().includes(q) ||
            (doc.audit_reference_id || '').toLowerCase().includes(q),
    );
});

function statusBadgeClass(status) {
    if (status === 'PASSED') return 'bg-emerald-50 text-emerald-700 ring-emerald-200';
    if (status === 'FAILED') return 'bg-rose-50 text-rose-700 ring-rose-200';
    return 'bg-amber-50 text-amber-700 ring-amber-200';
}
</script>

<template>
    <Head title="CTQ Audit Document" />

    <div class="flex min-h-screen flex-col bg-gradient-to-br from-slate-50 via-white to-sky-50/40 text-slate-900">
        <!-- Header -->
        <header class="sticky top-0 z-20 border-b border-slate-200/70 bg-white/80 backdrop-blur">
            <div class="flex items-center justify-between gap-4 px-6 py-3">
                <div class="flex items-center gap-3">
                    <div class="flex size-11 items-center justify-center rounded-xl bg-[#2f7ed8] shadow-sm shadow-blue-500/30">
                        <img src="/images/ap-logo-white.png" alt="AP" class="size-7 object-contain" />
                    </div>
                    <div class="leading-tight">
                        <h1 class="text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">
                            CTQ Audit Document
                        </h1>
                        <p class="text-xs text-slate-500 sm:text-sm">
                            Pilih model sepatu untuk membuka checklist assessment &amp; bukti dokumen
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-5">
                    <div class="hidden text-right leading-tight md:block">
                        <div class="text-2xl font-semibold tabular-nums tracking-tight text-slate-900">
                            {{ clockLabel }}
                        </div>
                        <div class="text-xs capitalize text-slate-500">
                            {{ dateLabel }}
                        </div>
                    </div>
                    <div class="hidden h-10 w-px bg-slate-200 md:block" />
                    <img src="/images/adidas-logo.png" alt="adidas" class="h-8 w-auto opacity-90 invert" />
                    <UserProfileBadge />
                </div>
            </div>
        </header>

        <!-- Content -->
        <main class="w-full flex-1 px-5 py-6 sm:px-6">
            <!-- Search bar -->
            <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="relative w-full sm:max-w-sm">
                    <Search class="pointer-events-none absolute left-3 top-2.5 size-4 text-slate-400" />
                    <input
                        v-model="search"
                        type="text"
                        placeholder="Cari model sepatu, season, atau Audit ID..."
                        class="w-full rounded-xl border border-slate-200 bg-white py-2 pl-9 pr-3 text-sm text-slate-900 shadow-xs placeholder:text-slate-400 focus:border-[#164b77] focus:outline-none focus:ring-2 focus:ring-[#164b77]/15"
                    />
                </div>
                <div class="text-xs font-medium text-slate-500">
                    Menampilkan <span class="font-semibold text-slate-800">{{ filteredDocuments.length }}</span> model
                </div>
            </div>

            <!-- Empty state -->
            <div
                v-if="filteredDocuments.length === 0"
                class="flex flex-col items-center justify-center rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-16 text-center"
            >
                <div class="flex size-12 items-center justify-center rounded-full bg-slate-100 text-slate-400">
                    <FolderOpen class="size-6" />
                </div>
                <h2 class="mt-3 text-base font-semibold text-slate-800">Belum ada CTQ Document tersedia</h2>
                <p class="mt-1 max-w-md text-xs text-slate-500">
                    {{
                        user?.can_manage_documents
                            ? 'Tambahkan CTQ Document melalui menu Kelola Dokumen di panel admin.'
                            : 'Hubungi admin atau tim Document untuk menambahkan dokumen model.'
                    }}
                </p>
                <Link
                    v-if="user?.can_manage_documents"
                    href="/admin/ctq-documents"
                    class="mt-4 inline-flex items-center gap-1.5 rounded-lg bg-[#102a43] px-4 py-2 text-xs font-semibold text-white transition hover:bg-[#1a3d5e]"
                >
                    Kelola CTQ Document
                </Link>
            </div>

            <!-- Grid Kartu Sepatu -->
            <div v-else class="grid grid-cols-[repeat(auto-fill,minmax(250px,1fr))] gap-5">
                <Link
                    v-for="doc in filteredDocuments"
                    :key="doc.id"
                    :href="`/ctq-documents/${doc.model_id}`"
                    class="group flex flex-col overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200/80 transition duration-200 hover:-translate-y-1 hover:shadow-xl hover:ring-[#164b77]/40"
                >
                    <!-- Foto Sepatu -->
                    <div class="relative flex aspect-[16/10] items-center justify-center overflow-hidden bg-gradient-to-br from-slate-100 via-sky-50 to-indigo-50 p-5">
                        <ModelImage
                            :image-url="doc.image_url"
                            :name="doc.model_name"
                            image-class="h-full w-full object-contain drop-shadow-[0_12px_16px_rgba(15,23,42,0.16)] transition duration-500 group-hover:scale-105 group-hover:-rotate-2"
                        />
                        <span
                            class="absolute right-3 top-3 rounded-full px-2.5 py-0.5 text-[10px] font-bold tracking-wide ring-1"
                            :class="statusBadgeClass(doc.overall_status)"
                        >
                            {{ doc.overall_status }}
                        </span>
                    </div>

                    <!-- Info Model + QR Code -->
                    <div class="flex flex-1 flex-col justify-between p-4">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0 flex-1">
                                <div class="text-sm font-bold uppercase tracking-tight text-slate-900 group-hover:text-[#164b77]">
                                    {{ doc.model_name }}
                                </div>
                                <div class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-[11px] text-slate-500">
                                    <span v-if="doc.development_season" class="font-medium text-slate-700">
                                        {{ doc.development_season }}
                                    </span>
                                    <span v-if="doc.development_season && doc.audit_reference_id">&middot;</span>
                                    <span v-if="doc.audit_reference_id" class="font-mono text-[10px]">
                                        {{ doc.audit_reference_id }}
                                    </span>
                                </div>
                            </div>

                            <button
                                v-if="doc.public_url"
                                type="button"
                                class="flex size-16 shrink-0 items-center justify-center rounded-lg border border-slate-200 bg-white p-1 shadow-2xs transition hover:scale-105 hover:border-[#164b77]/50 hover:shadow-sm"
                                title="Scan QR atau klik untuk perbesar (akses publik tanpa login)"
                                @click.prevent.stop="openQr(doc)"
                            >
                                <img
                                    v-if="qrMap[doc.id]"
                                    :src="qrMap[doc.id]"
                                    :alt="`QR ${doc.model_name}`"
                                    class="size-full object-contain"
                                />
                                <QrCode v-else class="size-6 text-slate-400" />
                            </button>
                        </div>

                        <div class="mt-4 flex items-center justify-between border-t border-slate-100 pt-3 text-[11px]">
                            <div class="flex items-center gap-2">
                                <span class="rounded-md bg-slate-100 px-2 py-0.5 font-semibold text-slate-700 tabular-nums">
                                    {{ doc.points_count }} Point
                                </span>
                                <span class="rounded-md bg-sky-50 px-2 py-0.5 font-semibold text-[#164b77] tabular-nums">
                                    {{ doc.attachments_count }} File
                                </span>
                            </div>
                            <span class="text-slate-400">{{ doc.updated_at }}</span>
                        </div>
                    </div>
                </Link>
            </div>
        </main>

        <QrCodeModal
            v-model:open="qrModal.open"
            :title="qrModal.title"
            :subtitle="qrModal.subtitle"
            :url="qrModal.url"
            :direct-download-url="qrModal.directDownloadUrl"
            direct-label="Unduh Semua (.zip)"
        />
    </div>
</template>
