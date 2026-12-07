<script setup>
import { Head } from '@inertiajs/vue3';
import { Archive, Download, FileText, Image as ImageIcon } from 'lucide-vue-next';

defineProps({
    document: { type: Object, required: true },
});
</script>

<template>
    <Head :title="`Unduh Dokumen — ${document.model_name}`" />

    <div class="min-h-screen bg-slate-50 text-slate-900">
        <!-- Header -->
        <header class="bg-[#0d1f33] px-4 py-5 text-white">
            <div class="mx-auto max-w-2xl">
                <div class="flex items-center gap-2 text-[11px] font-semibold uppercase tracking-wider text-sky-300">
                    <span>PT. PARKLAND WORLD INDONESIA</span>
                    <span>&middot;</span>
                    <span>CTQ DOCUMENT</span>
                </div>
                <h1 class="mt-1 text-xl font-extrabold uppercase tracking-tight">
                    {{ document.model_name }}
                </h1>
                <div class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-300">
                    <span>Article: <strong class="font-mono text-white">{{ document.article_label }}</strong></span>
                    <span>Season: <strong class="text-white">{{ document.development_season }}</strong></span>
                    <span>Audit ID: <strong class="font-mono text-white">{{ document.audit_reference_id }}</strong></span>
                </div>

                <!-- Download All ZIP CTA -->
                <div class="mt-4">
                    <a
                        :href="document.zip_url"
                        class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-500 px-4 py-3 text-sm font-bold text-white shadow-sm transition hover:bg-emerald-600"
                    >
                        <Archive class="size-4" />
                        <span>Unduh Semua Dokumen (.zip) — {{ document.total_files }} File</span>
                    </a>
                </div>
            </div>
        </header>

        <!-- Daftar file per Point -->
        <main class="mx-auto max-w-2xl space-y-4 px-4 py-5">
            <div
                v-if="document.points.length === 0"
                class="rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-500"
            >
                Belum ada dokumen yang tersedia untuk model ini.
            </div>

            <section
                v-for="point in document.points"
                :key="point.id"
                class="overflow-hidden rounded-xl bg-white shadow-xs ring-1 ring-slate-200"
            >
                <div class="flex items-center justify-between gap-2 bg-[#164b77] px-4 py-3 text-white">
                    <div class="min-w-0">
                        <div class="text-[10px] font-bold uppercase tracking-wider text-sky-200">
                            POINT {{ String(point.point_number).padStart(2, '0') }}
                        </div>
                        <h2 class="truncate text-sm font-bold">{{ point.title }}</h2>
                    </div>
                    <span class="shrink-0 rounded bg-white/15 px-2 py-0.5 text-[10px] font-bold">
                        {{ point.result }}
                    </span>
                </div>

                <div v-if="point.attachments.length === 0" class="p-4 text-xs text-slate-400">
                    Tidak ada file pada point ini.
                </div>

                <ul v-else class="divide-y divide-slate-100">
                    <li
                        v-for="att in point.attachments"
                        :key="att.id"
                        class="flex items-center justify-between gap-3 px-4 py-3"
                    >
                        <div class="flex min-w-0 items-start gap-2.5">
                            <div class="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-600">
                                <ImageIcon v-if="att.is_image" class="size-4 text-sky-600" />
                                <FileText v-else class="size-4 text-emerald-600" />
                            </div>
                            <div class="min-w-0">
                                <div class="truncate text-sm font-semibold text-slate-900">{{ att.label }}</div>
                                <div class="truncate text-[11px] text-slate-500">
                                    {{ att.extension }} &middot; {{ att.human_size }} &middot; {{ att.original_name }}
                                </div>
                            </div>
                        </div>

                        <a
                            :href="att.download_url"
                            class="inline-flex shrink-0 items-center gap-1 rounded-lg bg-[#0d1f33] px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-[#193d60]"
                        >
                            <Download class="size-3.5" />
                            <span>Unduh</span>
                        </a>
                    </li>
                </ul>
            </section>
        </main>
    </div>
</template>
