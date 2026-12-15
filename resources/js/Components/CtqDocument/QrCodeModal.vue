<script setup>
import { computed, ref, watch } from 'vue';
import QRCode from 'qrcode';
import { Check, Copy, Download, QrCode, X } from 'lucide-vue-next';

const props = defineProps({
    open: { type: Boolean, default: false },
    title: { type: String, default: 'QR Barcode Download' },
    subtitle: { type: String, default: '' },
    url: { type: String, default: '' },
    directDownloadUrl: { type: String, default: '' },
    directLabel: { type: String, default: 'Unduh Langsung' },
    teleportTo: { type: [String, Object], default: 'body' },
});

const emit = defineEmits(['update:open']);

const qrDataUrl = ref('');
const copied = ref(false);

const resolvedUrl = computed(() => {
    if (!props.url) return '';
    if (typeof window === 'undefined') return props.url;
    try {
        return new URL(props.url, window.location.origin).href;
    } catch {
        return props.url;
    }
});

async function renderQr() {
    if (!resolvedUrl.value) {
        qrDataUrl.value = '';
        return;
    }
    try {
        qrDataUrl.value = await QRCode.toDataURL(resolvedUrl.value, {
            width: 260,
            margin: 2,
            color: {
                dark: '#0f2942',
                light: '#ffffff',
            },
        });
    } catch {
        qrDataUrl.value = '';
    }
}

watch(
    () => [props.open, props.url],
    ([isOpen]) => {
        if (isOpen) {
            copied.value = false;
            renderQr();
        }
    },
    { immediate: true },
);

function close() {
    emit('update:open', false);
}

async function copyLink() {
    if (!resolvedUrl.value) return;
    try {
        await navigator.clipboard.writeText(resolvedUrl.value);
        copied.value = true;
        setTimeout(() => {
            copied.value = false;
        }, 2000);
    } catch {
        // ignore clipboard error
    }
}
</script>

<template>
    <Teleport :to="teleportTo">
        <div
            v-if="open"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-sm"
            @click.self="close"
        >
            <div class="w-full max-w-md overflow-hidden rounded-2xl bg-white shadow-2xl ring-1 ring-slate-200">
                <div class="flex items-start justify-between gap-3 bg-[#102a43] px-5 py-4 text-white">
                    <div class="flex items-start gap-2.5">
                        <div class="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-lg bg-white/10">
                            <QrCode class="size-4" />
                        </div>
                        <div class="min-w-0">
                            <h3 class="text-sm font-semibold leading-snug">{{ title }}</h3>
                            <p v-if="subtitle" class="mt-0.5 text-xs text-slate-300">{{ subtitle }}</p>
                        </div>
                    </div>
                    <button
                        type="button"
                        class="rounded-md p-1 text-slate-300 transition hover:bg-white/10 hover:text-white"
                        @click="close"
                    >
                        <X class="size-4" />
                    </button>
                </div>

                <div class="flex flex-col items-center p-6 text-center">
                    <div class="rounded-2xl border border-slate-200 bg-white p-3 shadow-sm">
                        <img v-if="qrDataUrl" :src="qrDataUrl" :alt="title" class="size-56 object-contain" />
                        <div v-else class="flex size-56 items-center justify-center text-xs text-slate-400">
                            Membuat QR Code...
                        </div>
                    </div>

                    <p class="mt-4 text-xs text-slate-500">
                        Scan QR Code ini menggunakan kamera HP untuk membuka/mengunduh dokumen (wajib login terlebih dahulu).
                    </p>

                    <div class="mt-4 flex w-full items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-left">
                        <span class="min-w-0 flex-1 truncate font-mono text-[11px] text-slate-600">{{ resolvedUrl }}</span>
                        <button
                            type="button"
                            class="inline-flex shrink-0 items-center gap-1 rounded-md bg-white px-2 py-1 text-xs font-medium text-slate-700 shadow-sm ring-1 ring-slate-200 transition hover:bg-slate-100"
                            @click="copyLink"
                        >
                            <Check v-if="copied" class="size-3.5 text-emerald-600" />
                            <Copy v-else class="size-3.5" />
                            <span>{{ copied ? 'Tersalin' : 'Salin' }}</span>
                        </button>
                    </div>

                    <div class="mt-5 flex w-full items-center justify-end gap-2">
                        <button
                            type="button"
                            class="rounded-lg border border-slate-200 px-3.5 py-2 text-xs font-medium text-slate-700 transition hover:bg-slate-50"
                            @click="close"
                        >
                            Tutup
                        </button>
                        <a
                            v-if="directDownloadUrl || resolvedUrl"
                            :href="directDownloadUrl || resolvedUrl"
                            target="_blank"
                            rel="noopener"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-[#102a43] px-4 py-2 text-xs font-semibold text-white transition hover:bg-[#193d60]"
                        >
                            <Download class="size-3.5" />
                            <span>{{ directLabel }}</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </Teleport>
</template>
